<?php

namespace App\Services\Connections\OAuth;

use App\Enums\Connections\AuthenticationType;
use App\Enums\Connections\ConnectionHealth;
use App\Enums\Connections\ConnectionStatus;
use App\Enums\Connections\CredentialStatus;
use App\Enums\Tenant\UserStatus;
use App\Models\Connections\Connection;
use App\Models\Connections\ConnectionCredential;
use App\Models\Connections\ConnectionIntegration;
use App\Models\Connections\OAuthAuthorizationState;
use App\Models\User;
use App\Notifications\Tenant\ConnectionReconnectRequired;
use App\Services\Connections\ConnectionAuditService;
use App\Services\Connections\ConnectionHealthService;
use App\Services\Connections\ConnectorRequestException;
use App\Services\Connections\CredentialVault;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * The provider side of the OAuth 2 authorization-code flow: builds the
 * authorization URL, exchanges the returned code for tokens, and refreshes
 * access tokens shortly before they expire.
 *
 * Tokens are stored as an OAuth2 credential through CredentialVault, so they
 * are encrypted at rest and never shown again.
 */
class OAuthTokenService
{
    /** Refresh an access token this many seconds before it expires. */
    public const REFRESH_WINDOW_SECONDS = 300;

    public const CALLBACK_PATH = '/connections/oauth/callback';

    public function __construct(
        private readonly OAuthClientResolver $clients,
        private readonly CredentialVault $vault,
        private readonly ConnectionAuditService $audit,
    ) {}

    /**
     * The one redirect URI every workspace uses, on the platform's own
     * domain. It is what the platform admin registers with each provider.
     */
    public static function redirectUri(): string
    {
        return rtrim((string) config('app.url'), '/').self::CALLBACK_PATH;
    }

    public function isConfigured(ConnectionIntegration $integration): bool
    {
        return $this->clients->provider($integration) !== null && $this->clients->resolve($integration) !== null;
    }

    /**
     * @param  array{state: string, code_challenge: string, code_challenge_method: string, scopes: array<int, string>}  $authorization  From OAuthStateService::create().
     */
    public function authorizationUrl(ConnectionIntegration $integration, array $authorization): string
    {
        [$provider, $client] = $this->providerAndClient($integration);

        $params = [
            'response_type' => 'code',
            'client_id' => $client['client_id'],
            'redirect_uri' => self::redirectUri(),
            'state' => $authorization['state'],
            ...($provider['authorize_params'] ?? []),
        ];

        if ($authorization['scopes'] !== []) {
            $params['scope'] = implode($provider['scope_separator'] ?? ' ', $authorization['scopes']);
        }

        if ($provider['pkce'] ?? false) {
            $params['code_challenge'] = $authorization['code_challenge'];
            $params['code_challenge_method'] = $authorization['code_challenge_method'];
        }

        return $provider['authorize_url'].'?'.http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Exchanges the authorization code for tokens and stores them on the
     * connection the flow was started from.
     *
     * @throws OAuthTokenException
     */
    public function complete(OAuthAuthorizationState $state, string $code): Connection
    {
        $integration = $state->integration;
        $connection = $state->connection;

        if (! $integration || ! $connection) {
            throw new OAuthTokenException('invalid_state', 'The connection this authorization was started for no longer exists.');
        }

        [$provider, $client] = $this->providerAndClient($integration);

        $params = [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => self::redirectUri(),
        ];

        if ($provider['pkce'] ?? false) {
            $params['code_verifier'] = $state->code_verifier;
        }

        $tokens = $this->tokenRequest($provider, $client, $params);
        $actor = $state->actor;
        $metadata = $this->tokenMetadata($tokens);
        $payload = $this->tokenPayload($tokens);

        $current = $this->activeCredential($connection);

        if ($current) {
            $this->vault->rotate($current, $payload, $actor, AuthenticationType::OAuth2, 'oauth_reauthorized', $metadata);
        } else {
            $this->vault->store($connection, AuthenticationType::OAuth2, $payload, $actor, $metadata);
        }

        $requested = array_values($state->scopes ?? []);
        $granted = $this->parseScopes($tokens['scope'] ?? null);
        // A provider that does not echo scopes granted what was asked.
        $missing = $granted === [] ? [] : array_values(array_diff($requested, $granted));
        $account = $this->providerAccount($tokens);

        $connection->forceFill([
            'auth_type' => AuthenticationType::OAuth2,
            'status' => ConnectionStatus::Active,
            'health_status' => $missing === [] ? ConnectionHealth::Unknown : ConnectionHealth::NeedsAttention,
            'credential_status' => CredentialStatus::Active,
            'connected_at' => $connection->connected_at ?? now(),
            'provider_account_name' => $account['name'] ?? $connection->provider_account_name,
            'provider_account_id' => $account['id'] ?? $connection->provider_account_id,
            'last_error_at' => $missing === [] ? null : now(),
            'last_error_code' => $missing === [] ? null : 'OAUTH_SCOPES_MISSING',
            'last_error_message' => $missing === [] ? null : 'The account did not grant every requested permission: '.implode(', ', $missing).'. Reconnect and approve them all.',
            'configuration' => [
                ...($connection->configuration ?? []),
                'oauth' => [
                    'requested_scopes' => $requested,
                    'granted_scopes' => $granted === [] ? $requested : $granted,
                    'missing_scopes' => $missing,
                    'client_source' => $this->clients->resolve($integration)['source'] ?? null,
                    'authorized_at' => now()->toIso8601String(),
                ],
            ],
            'updated_by' => $actor?->id,
        ])->save();

        $this->audit->record('oauth.authorization_completed', $connection, $actor, message: 'Account connected.', context: [
            'integration_key' => $integration->key,
            'requested_scopes' => $requested,
            'missing_scopes' => $missing,
            'expires_at' => $metadata['expires_at']?->toIso8601String(),
            'has_refresh_token' => filled($payload['refresh_token'] ?? null),
        ]);

        if ($missing === []) {
            try {
                app(ConnectionHealthService::class)->test($connection->refresh(), $actor);
            } catch (Throwable $exception) {
                // The tokens are saved; the health check result is on the connection.
                report($exception);
            }
        }

        return $connection->refresh();
    }

    /**
     * Refreshes the connection's access token if it expires within
     * REFRESH_WINDOW_SECONDS. A per-connection lock stops two workers from
     * refreshing at once, which would make providers that rotate refresh
     * tokens (Slack, HubSpot) revoke the first new token.
     *
     * @throws ConnectorRequestException AUTHENTICATION_REQUIRED when the provider no longer accepts the refresh token.
     */
    public function refreshIfExpiring(Connection $connection): void
    {
        if (! $this->needsRefresh($this->activeCredential($connection))) {
            return;
        }

        $lock = Cache::lock('connections:oauth-refresh:'.tenant('id').':'.$connection->id, 30);

        try {
            $lock->block(15, fn () => $this->refresh($connection));
        } catch (LockTimeoutException) {
            throw new ConnectorRequestException('Another request is refreshing the access token. Try again shortly.', 'TOKEN_REFRESH_IN_PROGRESS');
        }
    }

    /**
     * Marks the connection as needing the user to reconnect, and tells its
     * owner once (not on every failed sync).
     */
    public function markReconnectRequired(Connection $connection, string $reason): void
    {
        $alreadyMarked = $connection->status === ConnectionStatus::AuthenticationRequired;

        $connection->credentials()
            ->where('status', CredentialStatus::Active->value)
            ->update(['status' => CredentialStatus::Expired->value]);

        $connection->forceFill([
            'status' => ConnectionStatus::AuthenticationRequired,
            'health_status' => ConnectionHealth::AuthenticationExpired,
            'credential_status' => CredentialStatus::Expired,
            'last_error_at' => now(),
            'last_error_code' => 'AUTHENTICATION_REQUIRED',
            'last_error_message' => 'The provider no longer accepts the saved authorization. Reconnect the account.',
        ])->save();

        $this->audit->record('oauth.reconnect_required', $connection, status: 'failed', message: $reason, level: 'warning');

        if (! $alreadyMarked) {
            $this->notifyOwner($connection);
        }
    }

    private function refresh(Connection $connection): void
    {
        // Another worker may have refreshed while this one waited for the lock.
        $credential = $this->activeCredential($connection);

        if (! $this->needsRefresh($credential)) {
            return;
        }

        $payload = (array) $credential->encrypted_payload;
        $refreshToken = $payload['refresh_token'] ?? null;
        $integration = $connection->integration;

        if (blank($refreshToken) || ! $integration) {
            if ($credential->expires_at?->isPast()) {
                $this->markReconnectRequired($connection, 'The access token expired and the provider gave no refresh token.');

                throw new ConnectorRequestException('The access token expired. Reconnect the account.', 'AUTHENTICATION_REQUIRED', 401);
            }

            return;
        }

        try {
            [$provider, $client] = $this->providerAndClient($integration);
            $tokens = $this->tokenRequest($provider, $client, [
                'grant_type' => 'refresh_token',
                'refresh_token' => $refreshToken,
            ]);
        } catch (OAuthTokenException $exception) {
            if ($exception->needsReconnect()) {
                $this->markReconnectRequired($connection, $exception->getMessage());

                throw new ConnectorRequestException('The provider no longer accepts the saved authorization. Reconnect the account.', 'AUTHENTICATION_REQUIRED', 401, $exception);
            }

            $this->audit->record('oauth.refresh_failed', $connection, status: 'failed', message: $exception->getMessage(), context: [
                'provider_error' => $exception->providerError,
            ], level: 'warning');

            $code = match (true) {
                $exception->providerError === 'network_error' => 'NETWORK_ERROR',
                str_starts_with($exception->providerError, 'HTTP_5') => 'PROVIDER_UNAVAILABLE',
                // invalid_client and similar: the OAuth app settings are wrong.
                default => 'TOKEN_REFRESH_FAILED',
            };

            throw new ConnectorRequestException('Could not refresh the access token: '.$exception->getMessage(), $code, null, $exception);
        }

        $metadata = $this->tokenMetadata($tokens);
        // Google and others keep the same refresh token and do not send it again.
        $newPayload = $this->tokenPayload($tokens, $refreshToken);

        $credential->forceFill([
            'encrypted_payload' => $newPayload,
            'masked_secret' => $this->vault->mask($newPayload['access_token']),
            'expires_at' => $metadata['expires_at'],
            'refresh_expires_at' => $metadata['refresh_expires_at'] ?? $credential->refresh_expires_at,
            'metadata' => [...($credential->metadata ?? []), 'refreshed_at' => now()->toIso8601String()],
        ])->save();

        $this->audit->record('oauth.token_refreshed', $connection, message: 'Access token refreshed.', context: [
            'expires_at' => $metadata['expires_at']?->toIso8601String(),
            'refresh_token_rotated' => isset($tokens['refresh_token']),
        ]);
    }

    private function needsRefresh(?ConnectionCredential $credential): bool
    {
        return $credential !== null
            && $credential->type === AuthenticationType::OAuth2
            && $credential->expires_at !== null
            && $credential->expires_at->lte(now()->addSeconds(self::REFRESH_WINDOW_SECONDS));
    }

    private function activeCredential(Connection $connection): ?ConnectionCredential
    {
        return $connection->credentials()
            ->where('status', CredentialStatus::Active->value)
            ->latest('id')
            ->first();
    }

    /**
     * @return array{0: array<string, mixed>, 1: array{client_id: string, client_secret: string, source: string}}
     */
    private function providerAndClient(ConnectionIntegration $integration): array
    {
        $provider = $this->clients->provider($integration);

        if (! $provider) {
            throw new OAuthTokenException('unsupported_provider', "{$integration->name} does not support OAuth sign-in.");
        }

        $client = $this->clients->resolve($integration);

        if (! $client) {
            throw new OAuthTokenException('not_configured', "No OAuth app is set up for {$integration->name}. Ask the platform admin to add one, or enter your own in Connection settings.");
        }

        return [$provider, $client];
    }

    /**
     * @param  array<string, mixed>  $provider
     * @param  array{client_id: string, client_secret: string}  $client
     * @param  array<string, string>  $params
     * @return array<string, mixed>
     *
     * @throws OAuthTokenException
     */
    private function tokenRequest(array $provider, array $client, array $params): array
    {
        $request = Http::acceptJson()->timeout(20)->connectTimeout(10)->withUserAgent('PromptBot-Connections/1.0');
        $request = ($provider['token_format'] ?? 'form') === 'json' ? $request->asJson() : $request->asForm();

        if (($provider['token_auth'] ?? 'body') === 'basic') {
            $request = $request->withBasicAuth($client['client_id'], $client['client_secret']);
        } else {
            $params['client_id'] = $client['client_id'];
            $params['client_secret'] = $client['client_secret'];
        }

        try {
            $response = $request->post($provider['token_url'], $params);
        } catch (ConnectionException) {
            throw new OAuthTokenException('network_error', 'Could not reach the provider to exchange the authorization.');
        }

        $body = $response->json();

        if (! is_array($body)) {
            parse_str($response->body(), $body);
        }

        // GitHub answers 200 with an "error" field; Slack answers 200 with "ok": false.
        $failed = $response->failed()
            || isset($body['error'])
            || (array_key_exists('ok', $body) && $body['ok'] === false)
            || blank($body['access_token'] ?? null);

        if ($failed) {
            $error = is_string($body['error'] ?? null) ? $body['error'] : 'HTTP_'.$response->status();
            $description = $body['error_description'] ?? $body['message'] ?? null;

            throw new OAuthTokenException($error, is_string($description) && $description !== ''
                ? mb_substr($description, 0, 300)
                : "The provider refused the request ({$error}).");
        }

        return $body;
    }

    /**
     * @param  array<string, mixed>  $tokens
     * @return array<string, string>
     */
    private function tokenPayload(array $tokens, ?string $previousRefreshToken = null): array
    {
        return array_filter([
            'access_token' => (string) $tokens['access_token'],
            'refresh_token' => $tokens['refresh_token'] ?? $previousRefreshToken,
            'token_type' => $tokens['token_type'] ?? 'Bearer',
        ], fn ($value) => filled($value));
    }

    /**
     * @param  array<string, mixed>  $tokens
     * @return array{expires_at: ?\Illuminate\Support\Carbon, refresh_expires_at: ?\Illuminate\Support\Carbon}
     */
    private function tokenMetadata(array $tokens): array
    {
        return [
            'expires_at' => is_numeric($tokens['expires_in'] ?? null) ? now()->addSeconds((int) $tokens['expires_in']) : null,
            'refresh_expires_at' => is_numeric($tokens['refresh_token_expires_in'] ?? null) ? now()->addSeconds((int) $tokens['refresh_token_expires_in']) : null,
        ];
    }

    /**
     * GitHub separates granted scopes with commas, others with spaces.
     *
     * @return array<int, string>
     */
    private function parseScopes(mixed $scope): array
    {
        if (! is_string($scope) || trim($scope) === '') {
            return [];
        }

        return array_values(array_unique(array_filter(preg_split('/[\s,]+/', trim($scope)))));
    }

    /**
     * The account name the provider reports, where it reports one
     * (Notion: workspace, Slack: team).
     *
     * @param  array<string, mixed>  $tokens
     * @return array{name?: string, id?: string}
     */
    private function providerAccount(array $tokens): array
    {
        $name = $tokens['workspace_name'] ?? $tokens['team']['name'] ?? null;
        $id = $tokens['workspace_id'] ?? $tokens['team']['id'] ?? null;

        return array_filter([
            'name' => is_string($name) ? mb_substr($name, 0, 255) : null,
            'id' => is_scalar($id) ? (string) $id : null,
        ]);
    }

    private function notifyOwner(Connection $connection): void
    {
        $notification = new ConnectionReconnectRequired($connection);
        $owner = $connection->owner()->where('status', UserStatus::Active)->first();

        if ($owner) {
            $owner->notify($notification);

            return;
        }

        User::query()->where('status', UserStatus::Active)->permission('connections.settings.manage')
            ->each(fn (User $user) => $user->notify($notification));
    }
}
