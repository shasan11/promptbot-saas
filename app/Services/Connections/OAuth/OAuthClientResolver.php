<?php

namespace App\Services\Connections\OAuth;

use App\Models\Connections\ConnectionIntegration;
use App\Models\User;
use App\Services\Platform\PlatformSettingsService;
use App\Services\Tenant\TenantSettingsService;
use Illuminate\Support\Facades\Crypt;
use Throwable;

/**
 * Finds the OAuth app (client ID and secret) to use for an integration.
 *
 * 1. The workspace's own app, saved in Connection settings, if it has one.
 * 2. Otherwise the platform's app, saved by the platform admin in
 *    Admin > Settings > Connection OAuth apps.
 *
 * Workspace secrets are encrypted with the app key before they are stored in
 * the workspace settings table; platform secrets use the platform settings'
 * own encryption.
 */
class OAuthClientResolver
{
    public const PLATFORM_GROUP = 'connections_oauth';

    public const WORKSPACE_KEY = 'connections.oauth_clients';

    public function __construct(
        private readonly PlatformSettingsService $platform,
        private readonly TenantSettingsService $workspace,
    ) {}

    /**
     * @return array{client_id: string, client_secret: string, source: 'workspace'|'platform'}|null
     */
    public function resolve(ConnectionIntegration $integration): ?array
    {
        return $this->workspaceClient($integration->key) ?? $this->platformClient($integration->key);
    }

    public function provider(ConnectionIntegration $integration): ?array
    {
        $provider = config("connections.oauth_providers.{$integration->key}");

        return is_array($provider) ? $provider : null;
    }

    /**
     * Saves or clears the workspace's own OAuth app for one integration. An
     * empty secret keeps the stored one, so the form never has to show it.
     */
    public function saveWorkspaceClient(string $integrationKey, ?string $clientId, ?string $clientSecret, ?User $actor = null): void
    {
        $clients = (array) $this->workspace->get(self::WORKSPACE_KEY, []);

        if (blank($clientId)) {
            unset($clients[$integrationKey]);
        } else {
            $existing = $clients[$integrationKey]['client_secret_encrypted'] ?? null;
            $clients[$integrationKey] = [
                'client_id' => trim($clientId),
                'client_secret_encrypted' => filled($clientSecret) ? Crypt::encryptString(trim($clientSecret)) : $existing,
            ];
        }

        $this->workspace->set(self::WORKSPACE_KEY, $clients, $actor);
    }

    /**
     * What the Connection settings page may show: client IDs and whether a
     * secret is stored, never the secret.
     *
     * @return array<string, array{client_id: string, has_secret: bool, platform_configured: bool}>
     */
    public function summary(): array
    {
        $clients = (array) $this->workspace->get(self::WORKSPACE_KEY, []);

        return collect(array_keys((array) config('connections.oauth_providers', [])))
            ->mapWithKeys(fn (string $key) => [$key => [
                'client_id' => (string) ($clients[$key]['client_id'] ?? ''),
                'has_secret' => filled($clients[$key]['client_secret_encrypted'] ?? null),
                'platform_configured' => $this->platformClient($key) !== null,
            ]])
            ->all();
    }

    public static function platformField(string $integrationKey, string $field): string
    {
        return str_replace('-', '_', $integrationKey).'_'.$field;
    }

    private function workspaceClient(string $key): ?array
    {
        if (! tenancy()->initialized) {
            return null;
        }

        $client = ((array) $this->workspace->get(self::WORKSPACE_KEY, []))[$key] ?? null;

        if (! is_array($client) || blank($client['client_id'] ?? null) || blank($client['client_secret_encrypted'] ?? null)) {
            return null;
        }

        try {
            $secret = Crypt::decryptString($client['client_secret_encrypted']);
        } catch (Throwable) {
            // Stored with a different APP_KEY: treat as not configured.
            return null;
        }

        return ['client_id' => $client['client_id'], 'client_secret' => $secret, 'source' => 'workspace'];
    }

    private function platformClient(string $key): ?array
    {
        $id = $this->platform->get(self::PLATFORM_GROUP, self::platformField($key, 'client_id'));
        $secret = $this->platform->get(self::PLATFORM_GROUP, self::platformField($key, 'client_secret'));

        if (blank($id) || blank($secret)) {
            return null;
        }

        return ['client_id' => (string) $id, 'client_secret' => (string) $secret, 'source' => 'platform'];
    }
}
