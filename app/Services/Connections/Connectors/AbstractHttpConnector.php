<?php

namespace App\Services\Connections\Connectors;

use App\Contracts\Connections\ConnectorInterface;
use App\Contracts\Connections\RefreshesCredentials;
use App\Enums\Connections\ActionRiskLevel;
use App\Enums\Connections\AuthenticationType;
use App\Enums\Connections\ConnectionStatus;
use App\Enums\Connections\CredentialStatus;
use App\Models\Connections\Connection;
use App\Models\Connections\ConnectionCredential;
use App\Models\Connections\ConnectionResource;
use App\Models\Connections\DataSource;
use App\Models\Connections\SyncRunItem;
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
    /** Most items one sync of a provider connector reads; SyncService records as many. */
    protected const MAX_SYNC_DOCUMENTS = 500;

    /** Largest file whose text a content connector downloads. */
    protected const MAX_DOCUMENT_BYTES = 2_000_000;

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

    /**
     * Adds or refreshes the connector's built-in actions on the connection.
     * New actions start switched off for agents and workflows; an action
     * someone already configured keeps its policy and status. High and
     * critical actions always need approval; `approval` sets the starting
     * value for others.
     *
     * @param  array<int, array{key: string, name: string, description: string, risk: ActionRiskLevel, input_schema: array<string, mixed>, approval?: bool}>  $definitions
     */
    protected function registerActions(Connection $connection, array $definitions): void
    {
        foreach ($definitions as $definition) {
            $existing = $connection->actions()->where('key', $definition['key'])->first();
            $highRisk = in_array($definition['risk'], [ActionRiskLevel::High, ActionRiskLevel::Critical], true);
            $approval = $existing ? (bool) $existing->requires_approval : (bool) ($definition['approval'] ?? false);

            $connection->actions()->updateOrCreate(['key' => $definition['key']], [
                'tenant_id' => tenant('id'),
                'connection_integration_id' => $connection->connection_integration_id,
                'name' => $definition['name'],
                'description' => $definition['description'],
                'action_type' => 'connector',
                'risk_level' => $definition['risk'],
                'requires_approval' => $highRisk || $approval,
                'enabled_for_ai' => (bool) $existing?->enabled_for_ai,
                'enabled_for_workflows' => (bool) $existing?->enabled_for_workflows,
                'input_schema' => $definition['input_schema'],
                'capabilities' => [$definition['risk'] === ActionRiskLevel::Low ? 'resource.read' : 'actions.execute'],
                'status' => $existing?->status ?? 'active',
            ]);
        }
    }

    /**
     * Runs a connection test; a connector error becomes a failed result
     * instead of an exception.
     *
     * @param  callable(): string  $check  returns the success message
     */
    protected function testResult(callable $check): array
    {
        try {
            $message = $check();
        } catch (ConnectorRequestException $exception) {
            return ['ok' => false, 'code' => $exception->errorCode, 'message' => $exception->getMessage(), 'http_status' => $exception->httpStatus];
        }

        return ['ok' => true, 'code' => 'OK', 'message' => $message, 'http_status' => 200];
    }

    /**
     * Refuses an action the connector does not have.
     */
    protected function unknownAction(string $actionKey): never
    {
        throw new ConnectorRequestException("This connection has no action named {$actionKey}.", 'INVALID_CONFIGURATION');
    }

    /**
     * Records which provider account the connection reached, shown on the
     * connection page.
     */
    protected function rememberAccount(Connection $connection, ?string $name, ?string $id = null): void
    {
        $connection->forceFill(array_filter([
            'provider_account_name' => $name ? mb_substr($name, 0, 255) : null,
            'provider_account_id' => $id ? mb_substr($id, 0, 255) : null,
        ]))->save();
    }

    /**
     * The discovered resource a data source points at, or null.
     */
    protected function dataSourceResource(Connection $connection, ?int $dataSourceId): ?ConnectionResource
    {
        $dataSource = $dataSourceId ? DataSource::query()->where('connection_id', $connection->id)->find($dataSourceId) : null;

        return $dataSource?->connection_resource_id
            ? ConnectionResource::query()->where('connection_id', $connection->id)->find($dataSource->connection_resource_id)
            : null;
    }

    /**
     * The content hash of each item at the data source's most recent sync.
     *
     * @return array<string, ?string>
     */
    protected function previousHashes(?int $dataSourceId): array
    {
        if (! $dataSourceId) {
            return [];
        }

        $lastRunId = SyncRunItem::query()->where('data_source_id', $dataSourceId)->max('sync_run_id');

        return $lastRunId
            ? SyncRunItem::query()->where('sync_run_id', $lastRunId)->where('data_source_id', $dataSourceId)->pluck('content_hash', 'external_id')->all()
            : [];
    }

    /**
     * Builds the sync result from items that each have an external_id and a
     * content hash, comparing with the previous sync. Items missing since
     * the previous sync are reported as deleted.
     *
     * @param  array<int, array{external_id: string, hash: string, metadata?: array}>  $items
     * @param  array<int, array>  $documents
     * @return array<string, mixed>
     */
    protected function syncResult(?int $dataSourceId, array $items, array $documents = [], ?string $cursor = null, int $requests = 1, int $bytes = 0, bool $complete = true): array
    {
        $previous = $this->previousHashes($dataSourceId);
        $counts = ['create' => 0, 'update' => 0, 'skip' => 0];
        $recorded = [];

        foreach ($items as $item) {
            $operation = ! array_key_exists($item['external_id'], $previous) ? 'create' : ($previous[$item['external_id']] === $item['hash'] ? 'skip' : 'update');
            $counts[$operation]++;
            $recorded[] = [
                'external_id' => mb_substr($item['external_id'], 0, 255),
                'operation' => $operation,
                'status' => $operation === 'skip' ? 'skipped' : 'processed',
                'content_hash' => $item['hash'],
                'metadata' => $item['metadata'] ?? [],
            ];
        }

        // Only a complete listing can tell what was deleted.
        $deleted = $complete ? array_values(array_diff(array_keys($previous), array_column($items, 'external_id'))) : [];

        return [
            'items_discovered' => count($items),
            'items_created' => $counts['create'],
            'items_updated' => $counts['update'],
            'items_deleted' => count($deleted),
            'items_skipped' => $counts['skip'],
            'items_failed' => 0,
            'bytes_received' => $bytes,
            'api_requests' => $requests,
            'cursor_after' => $cursor,
            'items' => $recorded,
            'documents' => $documents,
            'deleted_external_ids' => $deleted,
        ];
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
