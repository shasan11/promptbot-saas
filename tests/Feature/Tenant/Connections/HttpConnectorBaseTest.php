<?php

namespace Tests\Feature\Tenant\Connections;

use App\Enums\Connections\AuthenticationType;
use App\Enums\Connections\ConnectionHealth;
use App\Enums\Connections\ConnectionStatus;
use App\Enums\Connections\ConnectionType;
use App\Enums\Connections\CredentialStatus;
use App\Enums\Connections\Environment;
use App\Models\Connections\Connection;
use App\Models\Connections\ConnectionIntegration;
use App\Models\Connections\ConnectionLog;
use App\Models\Connections\ProviderRateLimit;
use App\Services\Connections\ConnectionSettingsService;
use App\Services\Connections\ConnectorRequestException;
use App\Services\Connections\Connectors\AbstractHttpConnector;
use App\Services\Connections\CredentialVault;
use App\Services\Connections\CustomApiSafetyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

/**
 * Every real connector makes its provider calls through AbstractHttpConnector,
 * so its safety rules are tested once here.
 */
class HttpConnectorBaseTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // No real DNS in tests. "internal" names resolve to a private address.
        CustomApiSafetyService::resolveHostsUsing(fn (string $host) => str_starts_with($host, 'internal.') ? ['10.0.0.5'] : ['93.184.216.34']);
    }

    protected function tearDown(): void
    {
        CustomApiSafetyService::resolveHostsUsing(null);
        $this->cleanUpTenants();
        parent::tearDown();
    }

    public function test_provider_calls_are_authenticated_bounded_and_refused_when_unsafe(): void
    {
        [$tenant] = $this->createTenantWithDomain();

        Http::fake(function (Request $request) {
            $path = parse_url($request->url(), PHP_URL_PATH);

            return match ($path) {
                '/items' => Http::response(['items' => [['id' => 1, 'api_key' => 'leaked-value']]], 200),
                '/old-items' => Http::response('', 302, ['Location' => '/items']),
                '/leak' => Http::response('', 302, ['Location' => 'https://169.254.169.254/latest/meta-data']),
                '/slow' => Http::failedConnection('cURL error 28: Operation timed out after 12001 milliseconds')($request),
                '/busy' => Http::response(['error' => 'slow down'], 429, ['Retry-After' => '120']),
                '/missing' => Http::response(['error' => 'nope'], 404),
                default => Http::response('unexpected', 500),
            };
        });

        tenancy()->initialize($tenant);

        try {
            app(ConnectionSettingsService::class)->update(['request_timeout_seconds' => 12, 'logging_level' => 'verbose']);
            $connection = $this->connection();
            app(CredentialVault::class)->store($connection, AuthenticationType::BearerToken, ['bearer_token' => 'secret-token-123']);
            $connector = app(TestHttpConnector::class);

            // Success: bearer token sent, same-host redirect followed.
            $this->assertSame(1, $connector->call($connection, 'GET', 'https://api.example.test/old-items')->json('items.0.id'));
            Http::assertSent(fn (Request $request) => $request->url() === 'https://api.example.test/items' && $request->hasHeader('Authorization', 'Bearer secret-token-123'));

            // Verbose logging keeps a redacted summary, never the token.
            $log = ConnectionLog::query()->where('event', 'provider.request')->latest('id')->firstOrFail();
            $this->assertStringNotContainsString('secret-token-123', json_encode($log->context));
            $this->assertSame('[redacted]', $log->context['response']['items'][0]['api_key']);

            // A redirect to another host (here, cloud metadata) is never followed.
            $this->assertRefused(fn () => $connector->call($connection, 'GET', 'https://api.example.test/leak'), 'REDIRECT_BLOCKED');

            // A private destination is refused before any request is sent.
            $sent = $this->sentCount();
            $this->assertRefused(fn () => $connector->call($connection, 'GET', 'https://internal.example.test/admin'), 'URL_BLOCKED');
            $this->assertRefused(fn () => $connector->call($connection, 'GET', 'http://api.example.test/items'), 'URL_BLOCKED');
            $this->assertSame($sent, $this->sentCount());

            // Timeouts report the workspace timeout.
            $timeout = $this->assertRefused(fn () => $connector->call($connection, 'GET', 'https://api.example.test/slow'), 'TIMEOUT');
            $this->assertStringContainsString('12 seconds', $timeout->getMessage());

            // HTTP errors carry their status.
            $this->assertSame(404, $this->assertRefused(fn () => $connector->call($connection, 'GET', 'https://api.example.test/missing'), 'HTTP_404')->httpStatus);

            // 429 + Retry-After: recorded, and later calls wait without reaching the provider.
            $this->assertRefused(fn () => $connector->call($connection, 'GET', 'https://api.example.test/busy'), 'HTTP_429');
            $this->assertTrue(ProviderRateLimit::query()->where('connection_id', $connection->id)->firstOrFail()->backoff_until->isFuture());
            $sent = $this->sentCount();
            $this->assertRefused(fn () => $connector->call($connection, 'GET', 'https://api.example.test/items'), 'RATE_LIMITED');
            $this->assertSame($sent, $this->sentCount());

            // An open circuit refuses calls without reaching the provider.
            ProviderRateLimit::query()->delete();
            $connection->forceFill(['configuration' => ['circuit_breaker' => ['open_until' => now()->addMinutes(10)->toIso8601String()]]])->save();
            $this->assertRefused(fn () => $connector->call($connection->fresh(), 'GET', 'https://api.example.test/items'), 'CIRCUIT_OPEN');
            $this->assertSame($sent, $this->sentCount());
        } finally {
            tenancy()->end();
        }
    }

    private function assertRefused(callable $call, string $errorCode): ConnectorRequestException
    {
        try {
            $call();
        } catch (ConnectorRequestException $exception) {
            $this->assertSame($errorCode, $exception->errorCode, $exception->getMessage());

            return $exception;
        }

        $this->fail("Expected the call to be refused with {$errorCode}.");
    }

    private function sentCount(): int
    {
        return count(Http::recorded());
    }

    private function connection(): Connection
    {
        return Connection::create([
            'tenant_id' => tenant('id'),
            'connection_integration_id' => ConnectionIntegration::query()->where('key', 'custom-rest')->value('id'),
            'name' => 'HTTP base test',
            'status' => ConnectionStatus::Active,
            'health_status' => ConnectionHealth::Healthy,
            'connection_type' => ConnectionType::Api,
            'auth_type' => AuthenticationType::BearerToken,
            'environment' => Environment::Production,
            'credential_status' => CredentialStatus::Missing,
        ]);
    }
}

class TestHttpConnector extends AbstractHttpConnector
{
    public function call(Connection $connection, string $method, string $url): Response
    {
        return $this->request($connection, $method, $url);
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
