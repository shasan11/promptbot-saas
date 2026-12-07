<?php

namespace Tests\Feature\Tenant\Connections;

use App\Enums\Connections\AuthenticationType;
use App\Enums\Connections\ConnectionHealth;
use App\Enums\Connections\ConnectionStatus;
use App\Enums\Connections\ConnectionType;
use App\Enums\Connections\CredentialStatus;
use App\Enums\Connections\Environment;
use App\Models\Connections\Connection;
use App\Models\Connections\ConnectionCredential;
use App\Models\Connections\ConnectionIntegration;
use App\Models\Connections\ConnectionLog;
use App\Models\Connections\OAuthAuthorizationState;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Notifications\Tenant\ConnectionReconnectRequired;
use App\Services\Connections\ConnectorRequestException;
use App\Services\Connections\Connectors\AbstractHttpConnector;
use App\Services\Connections\CredentialVault;
use App\Services\Connections\CustomApiSafetyService;
use App\Services\Connections\OAuth\OAuthClientResolver;
use App\Services\Connections\OAuth\OAuthTokenService;
use App\Services\Platform\PlatformSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

class OAuthFlowTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    private const DRIVE_SCOPE = 'https://www.googleapis.com/auth/drive.readonly';

    protected function setUp(): void
    {
        parent::setUp();

        CustomApiSafetyService::resolveHostsUsing(fn () => ['93.184.216.34']);
        $this->platformClient('google-drive', 'platform-client', 'platform-secret');
    }

    protected function tearDown(): void
    {
        CustomApiSafetyService::resolveHostsUsing(null);
        $this->cleanUpTenants();
        parent::tearDown();
    }

    public function test_start_sends_the_browser_to_the_provider_with_pkce_and_minimum_scopes(): void
    {
        [$tenant, $domain] = $this->createTenantWithDomain();
        $admin = $this->createTenantUser($tenant, ['name' => 'OAuth Admin'], 'Tenant Administrator');
        [$drive, $notion] = $this->inTenant($tenant, fn () => [
            $this->oauthConnection('google-drive', $admin),
            $this->oauthConnection('notion', $admin),
        ]);

        $location = $this->actingAs($admin, 'tenant')
            ->post("http://{$domain}/connections/oauth/start", ['connection_id' => $drive->id])
            ->assertRedirect()
            ->headers->get('Location');

        $this->assertStringStartsWith('https://accounts.google.com/o/oauth2/v2/auth?', $location);
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $this->assertSame('platform-client', $query['client_id']);
        $this->assertSame(OAuthTokenService::redirectUri(), $query['redirect_uri']);
        $this->assertSame('S256', $query['code_challenge_method']);
        $this->assertSame('offline', $query['access_type']);
        $this->assertContains(self::DRIVE_SCOPE, explode(' ', $query['scope']));
        $this->assertStringStartsWith($tenant->id.'.', $query['state']);

        $this->inTenant($tenant, function () use ($query, $drive) {
            $state = OAuthAuthorizationState::query()->where('state_hash', hash('sha256', $query['state']))->firstOrFail();
            $this->assertSame($drive->id, $state->connection_id);
            $this->assertSame(route('tenant.admin.connections.show', $drive, false), $state->redirect_path);
            $this->assertTrue($state->expires_at->isFuture());
            $this->assertSame($query['code_challenge'], $state->code_challenge);
            $this->assertTrue(ConnectionLog::query()->where('event', 'oauth.authorization_started')->exists());
        });

        // Scopes beyond the integration's policy, and off-site return paths, are refused.
        $this->actingAs($admin, 'tenant')->from("http://{$domain}/connections/{$drive->id}")
            ->post("http://{$domain}/connections/oauth/start", ['connection_id' => $drive->id, 'scopes' => ['https://www.googleapis.com/auth/drive']])
            ->assertSessionHasErrors('scopes');
        $this->actingAs($admin, 'tenant')->from("http://{$domain}/connections/{$drive->id}")
            ->post("http://{$domain}/connections/oauth/start", ['connection_id' => $drive->id, 'redirect_path' => 'https://evil.test/callback'])
            ->assertSessionHasErrors('redirect_path');

        // No OAuth app set up for Notion, by the platform or the workspace.
        $this->actingAs($admin, 'tenant')->from("http://{$domain}/connections/{$notion->id}")
            ->post("http://{$domain}/connections/oauth/start", ['connection_id' => $notion->id])
            ->assertSessionHasErrors(['connection_id' => 'No OAuth app is set up for Notion. Ask the platform admin to add one, or enter your own in Connection settings.']);
    }

    public function test_callback_exchanges_the_code_once_and_reports_failures_back_to_the_workspace(): void
    {
        [$tenant, $domain] = $this->createTenantWithDomain();
        $admin = $this->createTenantUser($tenant, ['name' => 'OAuth Callback'], 'Tenant Administrator');
        $drive = $this->inTenant($tenant, function () use ($admin) {
            // The workspace's own app takes precedence over the platform's.
            app(OAuthClientResolver::class)->saveWorkspaceClient('google-drive', 'workspace-client', 'workspace-secret', $admin);

            return $this->oauthConnection('google-drive', $admin);
        });
        $showPath = route('tenant.admin.connections.show', $drive, false);

        $tokenResponse = ['access_token' => 'ya29.first-access', 'refresh_token' => '1//refresh-token', 'expires_in' => 3600, 'scope' => self::DRIVE_SCOPE, 'token_type' => 'Bearer'];
        Http::fake(['oauth2.googleapis.com/token' => function () use (&$tokenResponse) {
            return isset($tokenResponse['error']) ? Http::response($tokenResponse, 400) : Http::response($tokenResponse);
        }]);

        // Success.
        $state = $this->startFlow($admin, $domain, $drive);
        $this->get(OAuthTokenService::redirectUri().'?'.http_build_query(['state' => $state, 'code' => 'auth-code-1']))
            ->assertRedirect("http://{$domain}{$showPath}?oauth=connected");

        Http::assertSent(fn (Request $request) => $request->url() === 'https://oauth2.googleapis.com/token'
            && $request['grant_type'] === 'authorization_code'
            && $request['code'] === 'auth-code-1'
            && $request['client_id'] === 'workspace-client'
            && $request['client_secret'] === 'workspace-secret'
            && $request['redirect_uri'] === OAuthTokenService::redirectUri()
            && strlen((string) $request['code_verifier']) === 96);

        $this->inTenant($tenant, function () use ($drive) {
            $connection = $drive->fresh();
            $this->assertSame(ConnectionStatus::Active, $connection->status);
            $this->assertSame(CredentialStatus::Active, $connection->credential_status);
            $this->assertSame('workspace', $connection->configuration['oauth']['client_source']);
            $this->assertSame([], $connection->configuration['oauth']['missing_scopes']);
            $this->assertNull($connection->last_error_code);

            $credential = ConnectionCredential::query()->where('connection_id', $connection->id)->where('status', CredentialStatus::Active->value)->sole();
            $this->assertSame(AuthenticationType::OAuth2, $credential->type);
            $this->assertSame('ya29.first-access', $credential->encrypted_payload['access_token']);
            $this->assertSame('1//refresh-token', $credential->encrypted_payload['refresh_token']);
            $this->assertEqualsWithDelta(now()->addHour()->timestamp, $credential->expires_at->timestamp, 5);
            $this->assertTrue(ConnectionLog::query()->where('event', 'oauth.authorization_completed')->exists());
        });

        // The same state cannot be used twice.
        $this->get(OAuthTokenService::redirectUri().'?'.http_build_query(['state' => $state, 'code' => 'auth-code-1']))
            ->assertRedirect("http://{$domain}/connections?oauth=failed&reason=expired");

        // The user cancels at the provider.
        $state = $this->startFlow($admin, $domain, $drive);
        $this->get(OAuthTokenService::redirectUri().'?'.http_build_query(['state' => $state, 'error' => 'access_denied', 'error_description' => 'The user denied access']))
            ->assertRedirect("http://{$domain}{$showPath}?oauth=failed&reason=denied");

        // The provider refuses the code.
        $tokenResponse = ['error' => 'invalid_grant', 'error_description' => 'Malformed auth code.'];
        $state = $this->startFlow($admin, $domain, $drive);
        $this->get(OAuthTokenService::redirectUri().'?'.http_build_query(['state' => $state, 'code' => 'stale-code']))
            ->assertRedirect("http://{$domain}{$showPath}?oauth=failed&reason=exchange");

        $this->inTenant($tenant, function () use ($drive) {
            $connection = $drive->fresh();
            $this->assertSame('OAUTH_FAILED', $connection->last_error_code);
            $this->assertStringContainsString('Malformed auth code.', $connection->last_error_message);
            $this->assertSame(2, ConnectionLog::query()->where('event', 'oauth.authorization_failed')->count());
            // The tokens from the first sign-in are kept.
            $this->assertSame(1, ConnectionCredential::query()->where('connection_id', $connection->id)->where('status', CredentialStatus::Active->value)->count());
        });

        // A state that names no workspace never reaches one.
        $this->get(OAuthTokenService::redirectUri().'?state=not-a-real-state&code=x')->assertStatus(400);
        $this->get(OAuthTokenService::redirectUri().'?'.http_build_query(['state' => 'missing-tenant.'.str_repeat('a', 64), 'code' => 'x']))->assertStatus(400);
    }

    public function test_expiring_access_tokens_are_refreshed_and_a_revoked_refresh_token_requires_reconnecting(): void
    {
        Notification::fake();

        [$tenant] = $this->createTenantWithDomain();
        $admin = $this->createTenantUser($tenant, ['name' => 'OAuth Owner'], 'Tenant Administrator');

        $tokenResponse = ['access_token' => 'ya29.refreshed', 'expires_in' => 3599, 'token_type' => 'Bearer'];
        Http::fake([
            'oauth2.googleapis.com/token' => function () use (&$tokenResponse) {
                return isset($tokenResponse['error']) ? Http::response($tokenResponse, 400) : Http::response($tokenResponse);
            },
            'www.googleapis.com/*' => Http::response(['files' => []]),
        ]);

        $this->inTenant($tenant, function () use ($admin, &$tokenResponse) {
            $connection = $this->oauthConnection('google-drive', $admin, ConnectionStatus::Active);
            app(CredentialVault::class)->store($connection, AuthenticationType::OAuth2, [
                'access_token' => 'ya29.old',
                'refresh_token' => '1//refresh-token',
            ], metadata: ['expires_at' => now()->addMinute()]);
            $connector = app(OAuthTestConnector::class);

            // Expires within five minutes: refreshed first, then used.
            $connector->call($connection, 'https://www.googleapis.com/drive/v3/files');
            Http::assertSent(fn (Request $request) => $request->url() === 'https://oauth2.googleapis.com/token'
                && $request['grant_type'] === 'refresh_token'
                && $request['refresh_token'] === '1//refresh-token'
                && $request['client_id'] === 'platform-client');
            Http::assertSent(fn (Request $request) => str_starts_with($request->url(), 'https://www.googleapis.com/') && $request->hasHeader('Authorization', 'Bearer ya29.refreshed'));

            $credential = ConnectionCredential::query()->where('connection_id', $connection->id)->where('status', CredentialStatus::Active->value)->sole();
            $this->assertSame('ya29.refreshed', $credential->encrypted_payload['access_token']);
            // Google does not resend the refresh token; the old one is kept.
            $this->assertSame('1//refresh-token', $credential->encrypted_payload['refresh_token']);
            $this->assertTrue($credential->expires_at->gt(now()->addMinutes(55)));
            $this->assertTrue(ConnectionLog::query()->where('event', 'oauth.token_refreshed')->exists());

            // Still valid: no second refresh.
            $tokenCalls = fn () => collect(Http::recorded())->filter(fn ($pair) => $pair[0]->url() === 'https://oauth2.googleapis.com/token')->count();
            $connector->call($connection, 'https://www.googleapis.com/drive/v3/files');
            $this->assertSame(1, $tokenCalls());

            // The user revoked access at Google: the refresh token is refused.
            $credential->forceFill(['expires_at' => now()->subMinute()])->save();
            $tokenResponse = ['error' => 'invalid_grant', 'error_description' => 'Token has been expired or revoked.'];

            $this->assertAuthenticationRequired(fn () => $connector->call($connection, 'https://www.googleapis.com/drive/v3/files'));

            $connection->refresh();
            $this->assertSame(ConnectionStatus::AuthenticationRequired, $connection->status);
            $this->assertSame(ConnectionHealth::AuthenticationExpired, $connection->health_status);
            $this->assertSame(CredentialStatus::Expired, $connection->credential_status);
            $this->assertSame(CredentialStatus::Expired, $credential->fresh()->status);
            Notification::assertSentToTimes($admin, ConnectionReconnectRequired::class, 1);

            // Later calls stop before the provider, and the owner is not told again.
            $sent = count(Http::recorded());
            $this->assertAuthenticationRequired(fn () => $connector->call($connection, 'https://www.googleapis.com/drive/v3/files'));
            app(OAuthTokenService::class)->markReconnectRequired($connection, 'again');
            $this->assertSame($sent, count(Http::recorded()));
            Notification::assertSentToTimes($admin, ConnectionReconnectRequired::class, 1);
        });
    }

    private function startFlow(User $admin, string $domain, Connection $connection): string
    {
        $location = $this->actingAs($admin, 'tenant')
            ->post("http://{$domain}/connections/oauth/start", ['connection_id' => $connection->id])
            ->assertRedirect()
            ->headers->get('Location');

        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        return $query['state'];
    }

    private function assertAuthenticationRequired(callable $call): void
    {
        try {
            $call();
        } catch (ConnectorRequestException $exception) {
            $this->assertSame('AUTHENTICATION_REQUIRED', $exception->errorCode, $exception->getMessage());

            return;
        }

        $this->fail('Expected AUTHENTICATION_REQUIRED.');
    }

    private function oauthConnection(string $integrationKey, User $owner, ConnectionStatus $status = ConnectionStatus::Draft): Connection
    {
        return Connection::create([
            'tenant_id' => tenant('id'),
            'connection_integration_id' => ConnectionIntegration::query()->where('key', $integrationKey)->value('id'),
            'name' => "OAuth test {$integrationKey}",
            'status' => $status,
            'health_status' => ConnectionHealth::Unknown,
            'connection_type' => ConnectionType::Api,
            'auth_type' => AuthenticationType::OAuth2,
            'environment' => Environment::Production,
            'credential_status' => CredentialStatus::Missing,
            'usage' => ['knowledge_base'],
            'owner_user_id' => $owner->id,
            'created_by' => $owner->id,
        ]);
    }

    private function platformClient(string $integrationKey, string $clientId, string $clientSecret): void
    {
        foreach (['client_id' => $clientId, 'client_secret' => $clientSecret] as $field => $value) {
            PlatformSetting::create([
                'group' => OAuthClientResolver::PLATFORM_GROUP,
                'key' => OAuthClientResolver::platformField($integrationKey, $field),
                'value' => ['value' => $value],
                'encrypted' => $field === 'client_secret',
                'is_sensitive' => $field === 'client_secret',
            ]);
        }

        app(PlatformSettingsService::class)->clear();
    }

    private function inTenant($tenant, callable $callback): mixed
    {
        tenancy()->initialize($tenant);

        try {
            return $callback();
        } finally {
            tenancy()->end();
        }
    }
}

class OAuthTestConnector extends AbstractHttpConnector
{
    public function call(Connection $connection, string $url): Response
    {
        return $this->request($connection, 'GET', $url);
    }

    public function testConnection(Connection $connection): array
    {
        return ['ok' => true];
    }

    public function discoverResources(Connection $connection): array
    {
        return [];
    }

    public function sync(Connection $connection, ?int $dataSourceId = null): array
    {
        return [];
    }

    public function executeAction(Connection $connection, string $actionKey, array $input = []): array
    {
        return [];
    }

    public function capabilities(): array
    {
        return [];
    }
}
