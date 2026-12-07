<?php

namespace App\Services\Connections\Connectors;

use App\Contracts\Connections\ConnectorInterface;
use App\Contracts\Connections\RefreshesCredentials;
use App\Enums\Connections\AuthenticationType;
use App\Enums\Connections\ConnectionStatus;
use App\Enums\Connections\CredentialStatus;
use App\Models\Connections\Connection;
use App\Models\Connections\ConnectionCredential;
use App\Services\Connections\ConnectionAuditService;
use App\Services\Connections\ConnectionCircuitBreakerService;
use App\Services\Connections\ConnectionSettingsService;
use App\Services\Connections\ConnectorRequestException;
use App\Services\Connections\CustomApiSafetyService;
use App\Services\Connections\OAuth\OAuthTokenService;
use App\Services\Connections\ProviderRateLimitService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;

/**
 * Base for every connector that talks to a provider over HTTPS. Connectors
 * make all provider calls through request(), which:
 *
 * - refuses the call while the connection's circuit breaker is open or the
 *   provider has asked us to back off (Retry-After, quota used up);
 * - refreshes expiring credentials first (RefreshesCredentials);
 * - checks every URL, including each redirect hop, against the SSRF rules in
 *   CustomApiSafetyService, and never follows a redirect to another host,
 *   since that would hand the credentials to it;
 * - applies the workspace "Request timeout" setting;
 * - records provider rate-limit headers, which can pause later syncs;
 * - turns failures into ConnectorRequestException with an error code that
 *   RetryPolicyService understands.
 *
 * Circuit-breaker failures are recorded by the callers (SyncService,
 * ConnectionActionExecutionService), not here, so each failure counts once.
 */
abstract class AbstractHttpConnector implements ConnectorInterface, RefreshesCredentials
{
    private const MAX_REDIRECTS = 3;

    private const DEFAULT_TIMEOUT_SECONDS = 30;

    public function __construct(
        protected readonly CustomApiSafetyService $safety,
        protected readonly ProviderRateLimitService $rateLimits,
        protected readonly ConnectionCircuitBreakerService $circuitBreaker,
        protected readonly ConnectionAuditService $audit,
        protected readonly ConnectionSettingsService $settings,
    ) {}

    /**
     * Refreshes an OAuth access token that is about to expire. Connectors
     * with other kinds of expiring credentials override this.
     */
    public function refreshCredentials(Connection $connection): void
    {
        if ($connection->auth_type === AuthenticationType::OAuth2) {
            app(OAuthTokenService::class)->refreshIfExpiring($connection);
        }
    }

    /**
     * @param  array<string, mixed>  $options  Guzzle request options (query, json, form_params, headers), plus:
     *                                         timeout   - seconds, instead of the workspace "Request timeout";
     *                                         max_bytes - refuse a larger response body (RESPONSE_TOO_LARGE).
     */
    protected function request(Connection $connection, string $method, string $url, array $options = [], string $bucket = 'default'): Response
    {
        $provider = $this->providerName($connection);
        $this->assertCallAllowed($connection, $bucket, $provider);
        $this->refreshCredentials($connection);

        $method = strtoupper($method);
        $timeout = isset($options['timeout']) ? max(1, min(120, (int) $options['timeout'])) : $this->timeoutSeconds();
        $maxBytes = isset($options['max_bytes']) ? (int) $options['max_bytes'] : null;
        unset($options['timeout'], $options['max_bytes']);
        $started = microtime(true);
        $originalHost = $this->host($url);

        for ($hop = 0; ; $hop++) {
            $this->assertSafeUrl($url, $provider);

            try {
                $response = $this->client($connection, $timeout)->send($method, $url, $options);
            } catch (ConnectionException $exception) {
                throw ConnectorRequestException::network($exception, $provider, $timeout);
            }

            if (! $response->redirect()) {
                break;
            }

            if ($hop >= self::MAX_REDIRECTS) {
                throw new ConnectorRequestException("{$provider} redirected too many times.", 'TOO_MANY_REDIRECTS');
            }

            $url = $this->redirectTarget($url, (string) $response->header('Location'));

            if ($this->host($url) !== $originalHost) {
                throw new ConnectorRequestException("{$provider} redirected to a different host, so the request was stopped to protect the credentials.", 'REDIRECT_BLOCKED');
            }

            // 301/302/303 turn a POST into a GET, as browsers do.
            if (in_array($response->status(), [301, 302, 303], true) && $method !== 'GET') {
                $method = 'GET';
                unset($options['json'], $options['form_params'], $options['body'], $options['multipart']);
            }
        }

        $this->recordRateLimit($connection, $response, $bucket);
        $this->logRequest($connection, $method, $url, $response, $started);

        if ($response->failed()) {
            throw ConnectorRequestException::fromResponse($response, $provider);
        }

        if ($maxBytes !== null && strlen($response->body()) > $maxBytes) {
            throw new ConnectorRequestException(sprintf('%s sent more than %d KB, the limit for this request.', $provider, intdiv($maxBytes, 1024)), 'RESPONSE_TOO_LARGE');
        }

        return $response;
    }

    /**
     * The decrypted payload of the connection's active credential, or [].
     *
     * @return array<string, mixed>
     */
    protected function credentials(Connection $connection): array
    {
        return $this->activeCredential($connection)?->encrypted_payload ?? [];
    }

    protected function activeCredential(Connection $connection): ?ConnectionCredential
    {
        return $connection->credentials()
            ->where('status', CredentialStatus::Active->value)
            ->latest('id')
            ->first();
    }

    /**
     * Adds the auth header for the connection's authentication type. Override
     * for providers with their own scheme.
     */
    protected function authenticate(PendingRequest $request, Connection $connection): PendingRequest
    {
        $credentials = $this->credentials($connection);
        $authType = $connection->auth_type instanceof AuthenticationType ? $connection->auth_type : AuthenticationType::tryFrom((string) $connection->auth_type);

        return match ($authType) {
            AuthenticationType::OAuth2 => $request->withToken((string) ($credentials['access_token'] ?? '')),
            AuthenticationType::BearerToken => $request->withToken((string) ($credentials['bearer_token'] ?? '')),
            AuthenticationType::ApiKey => $request->withHeaders([$this->apiKeyHeader($connection) => (string) ($credentials['api_key'] ?? '')]),
            AuthenticationType::Basic, AuthenticationType::UsernamePassword => $request->withBasicAuth((string) ($credentials['username'] ?? ''), (string) ($credentials['password'] ?? '')),
            AuthenticationType::CustomHeaders => $request->withHeaders($this->customHeaders($credentials)),
            default => $request,
        };
    }

    protected function providerName(Connection $connection): string
    {
        return $connection->integration?->name ?? 'The provider';
    }

    protected function timeoutSeconds(): int
    {
        if (! tenancy()->initialized) {
            return self::DEFAULT_TIMEOUT_SECONDS;
        }

        return (int) ($this->settings->value('request_timeout_seconds') ?: self::DEFAULT_TIMEOUT_SECONDS);
    }

    private function client(Connection $connection, int $timeout): PendingRequest
    {
        $request = Http::timeout($timeout)
            ->connectTimeout(min(10, $timeout))
            ->withoutRedirecting()
            ->acceptJson()
            ->withUserAgent('PromptBot-Connections/1.0');

        return $this->authenticate($request, $connection);
    }

    private function assertCallAllowed(Connection $connection, string $bucket, string $provider): void
    {
        // Only signing in again fixes a revoked OAuth authorization; calling
        // without it would just fail at the provider.
        if ($connection->auth_type === AuthenticationType::OAuth2 && $connection->status === ConnectionStatus::AuthenticationRequired) {
            throw new ConnectorRequestException("Reconnect the {$provider} account before PromptBot can use it again.", 'AUTHENTICATION_REQUIRED', 401);
        }

        if ($this->circuitBreaker->isOpen($connection)) {
            $until = $this->circuitBreaker->openUntil($connection)?->toDateTimeString();

            throw new ConnectorRequestException("Calls to {$provider} are paused after repeated failures. They resume after {$until}.", 'CIRCUIT_OPEN');
        }

        if ($backoff = $this->rateLimits->activeBackoff($connection, $bucket)) {
            throw new ConnectorRequestException("{$provider} asked PromptBot to slow down. Calls resume after {$backoff->backoff_until?->toDateTimeString()}.", 'RATE_LIMITED');
        }
    }

    private function assertSafeUrl(string $url, string $provider): void
    {
        try {
            $this->safety->validateRequestUrl($url);
        } catch (InvalidArgumentException $exception) {
            throw new ConnectorRequestException("The request to {$provider} was blocked: {$exception->getMessage()}", 'URL_BLOCKED', previous: $exception);
        }
    }

    private function redirectTarget(string $from, string $location): string
    {
        if ($location === '') {
            throw new ConnectorRequestException('The provider sent a redirect without a location.', 'INVALID_REDIRECT');
        }

        if (preg_match('#^https?://#i', $location)) {
            return $location;
        }

        $parts = parse_url($from);
        $origin = $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');

        if (str_starts_with($location, '//')) {
            throw new ConnectorRequestException('The provider sent a protocol-relative redirect, which is not followed.', 'INVALID_REDIRECT');
        }

        if (str_starts_with($location, '/')) {
            return $origin.$location;
        }

        $directory = rtrim(substr($parts['path'] ?? '/', 0, (int) strrpos($parts['path'] ?? '/', '/') + 1), '/');

        return $origin.$directory.'/'.$location;
    }

    private function host(string $url): string
    {
        return strtolower((string) parse_url($url, PHP_URL_HOST));
    }

    /**
     * Writes a provider_rate_limits row only when the provider sent quota
     * headers or asked us to wait, so ordinary calls add no rows.
     */
    private function recordRateLimit(Connection $connection, Response $response, string $bucket): void
    {
        $headers = $response->headers();
        $names = array_map('strtolower', array_keys($headers));
        $relevant = array_filter($names, fn (string $name) => str_contains($name, 'ratelimit') || str_contains($name, 'rate-limit') || $name === 'retry-after');

        if ($relevant === [] && $response->status() !== 429) {
            return;
        }

        $this->rateLimits->record($connection, $headers, $bucket);
    }

    /**
     * One audit entry per request in "verbose" logging only. The query string
     * is left out because it can carry tokens; the response is redacted and
     * truncated.
     */
    private function logRequest(Connection $connection, string $method, string $url, Response $response, float $started): void
    {
        if (! tenancy()->initialized || ! $this->audit->isVerbose()) {
            return;
        }

        $duration = max(1, (int) round((microtime(true) - $started) * 1000));
        $parts = parse_url($url);
        $target = ($parts['host'] ?? '').($parts['path'] ?? '');

        $this->audit->record(
            'provider.request',
            $connection,
            status: $response->successful() ? 'ok' : 'failed',
            message: "{$method} {$target} returned {$response->status()} in {$duration} ms.",
            context: [
                'method' => $method,
                'host' => $parts['host'] ?? null,
                'path' => $parts['path'] ?? '/',
                'status' => $response->status(),
                'duration_ms' => $duration,
                'response' => $this->audit->summarize($response->json() ?? $response->body()),
            ],
            level: $response->successful() ? 'info' : 'warning',
        );
    }

    private function apiKeyHeader(Connection $connection): string
    {
        $header = (string) ($connection->configuration['api_key_header'] ?? 'X-API-Key');

        return preg_match('/\A[A-Za-z0-9-]{1,64}\z/', $header) ? $header : 'X-API-Key';
    }

    /**
     * @param  array<string, mixed>  $credentials
     * @return array<string, string>
     */
    private function customHeaders(array $credentials): array
    {
        $headers = is_array($credentials['headers'] ?? null) ? $credentials['headers'] : [];

        try {
            $this->safety->validateHeaders($headers);
        } catch (InvalidArgumentException $exception) {
            throw new ConnectorRequestException($exception->getMessage(), 'INVALID_CONFIGURATION', previous: $exception);
        }

        return array_map('strval', $headers);
    }
}
