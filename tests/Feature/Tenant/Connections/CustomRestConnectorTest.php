<?php

namespace Tests\Feature\Tenant\Connections;

use App\Enums\Connections\AuthenticationType;
use App\Enums\Connections\ConnectionHealth;
use App\Enums\Connections\ConnectionStatus;
use App\Enums\Connections\ConnectionType;
use App\Models\Connections\Connection;
use App\Models\Connections\ConnectionAction;
use App\Models\Connections\ConnectionIntegration;
use App\Models\Connections\ConnectionResource;
use App\Models\Connections\DataSource;
use App\Services\Connections\ConnectionActionExecutionService;
use App\Services\Connections\ConnectionHealthService;
use App\Services\Connections\CustomApiSafetyService;
use App\Services\Connections\ResourceDiscoveryService;
use App\Services\Connections\SyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

class CustomRestConnectorTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // The real connector, not the simulated one the test suite defaults to.
        config(['connections.fake_connector' => 'off']);
        CustomApiSafetyService::resolveHostsUsing(fn (string $host) => str_starts_with($host, 'internal.') ? ['10.0.0.5'] : ['93.184.216.34']);
    }

    protected function tearDown(): void
    {
        CustomApiSafetyService::resolveHostsUsing(null);
        $this->cleanUpTenants();
        parent::tearDown();
    }

    public function test_custom_rest_connection_is_set_up_tested_synced_and_runs_actions(): void
    {
        [$tenant, $domain] = $this->createTenantWithDomain();
        $admin = $this->createTenantUser($tenant, ['name' => 'API Admin'], 'Tenant Administrator');
        $integrationId = $this->inTenant($tenant, fn () => ConnectionIntegration::query()->where('key', 'custom-rest')->value('id'));

        $orders = [['id' => 1, 'status' => 'open'], ['id' => 2, 'status' => 'open']];
        Http::fake(function (Request $request) use (&$orders) {
            return match (parse_url($request->url(), PHP_URL_PATH)) {
                '/v1/health' => Http::response(['ok' => true]),
                '/v1/orders' => $request->method() === 'POST'
                    ? Http::response(['id' => 3, 'created' => true], 201)
                    : Http::response(['data' => $orders, 'next' => null]),
                '/v1/orders/A%2FB' => Http::response(['id' => 'A/B', 'status' => 'shipped']),
                default => Http::response(['error' => 'not found'], 404),
            };
        });

        $payload = [
            'connection_integration_id' => $integrationId,
            'name' => 'Orders API',
            'connection_type' => 'application',
            'auth_type' => 'api_key',
            'environment' => 'production',
            'usage' => ['workflow_automation'],
        ];

        // The setup fields are checked before anything is saved.
        $this->actingAs($admin, 'tenant')->post("http://{$domain}/connections", $payload)
            ->assertSessionHasErrors(['configuration.base_url', 'credential.api_key']);
        $this->actingAs($admin, 'tenant')->post("http://{$domain}/connections", [...$payload, 'configuration' => ['base_url' => 'http://api.example.test/v1'], 'credential' => ['api_key' => 'k']])
            ->assertSessionHasErrors(['configuration.base_url' => 'Custom API base URLs must use HTTPS.']);
        $this->actingAs($admin, 'tenant')->post("http://{$domain}/connections", [...$payload, 'auth_type' => 'oauth2'])
            ->assertSessionHasErrors('auth_type');

        $this->actingAs($admin, 'tenant')->post("http://{$domain}/connections", [
            ...$payload,
            'configuration' => ['base_url' => 'https://api.example.test/v1', 'health_path' => '/health', 'read_only' => true],
            'credential' => ['api_key' => 'live-key-123', 'api_key_header' => 'X-Orders-Key'],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $connection = $this->inTenant($tenant, fn () => Connection::query()->where('name', 'Orders API')->sole());
        $this->assertSame(ConnectionType::Api, $connection->connection_type);
        $this->assertSame(ConnectionStatus::Active, $connection->status);
        $this->assertSame('https://api.example.test/v1', $connection->configuration['base_url']);
        $this->assertSame('X-Orders-Key', $connection->configuration['api_key_header']);

        foreach ([
            ['key' => 'list_orders', 'name' => 'List orders', 'method' => 'GET', 'path' => '/orders', 'risk_level' => 'low'],
            ['key' => 'get_order', 'name' => 'Get order', 'method' => 'GET', 'path' => '/orders/{order_id}', 'risk_level' => 'low'],
            ['key' => 'create_order', 'name' => 'Create order', 'method' => 'POST', 'path' => '/orders', 'risk_level' => 'medium', 'body_schema' => ['type' => 'object', 'required' => ['sku'], 'properties' => ['sku' => ['type' => 'string']]]],
        ] as $operation) {
            $this->actingAs($admin, 'tenant')->post("http://{$domain}/connections/{$connection->id}/api-operations", [...$operation, 'timeout_seconds' => 10, 'max_response_kb' => 256])
                ->assertRedirect()->assertSessionHasNoErrors();
        }

        $this->inTenant($tenant, function () use ($connection, $admin, &$orders) {
            // Test: the API key goes in the chosen header.
            $this->assertTrue(app(ConnectionHealthService::class)->test($connection, $admin)['ok']);
            Http::assertSent(fn (Request $request) => $request->url() === 'https://api.example.test/v1/health' && $request->hasHeader('X-Orders-Key', 'live-key-123'));
            $this->assertSame(ConnectionHealth::Healthy, $connection->fresh()->health_status);

            // Discover: GET operations without path parameters become endpoints.
            $this->assertSame(1, app(ResourceDiscoveryService::class)->discover($connection, $admin));
            $resource = ConnectionResource::query()->where('connection_id', $connection->id)->sole();
            $this->assertSame('/orders', $resource->path);
            $resource->forceFill(['selected_at' => now()])->save();
            $resource->permissions()->create(['tenant_id' => tenant('id'), 'subject_type' => 'workspace', 'subject_id' => null, 'capabilities' => ['resources.view', 'resources.sync']]);

            // Sync: items are counted against the previous sync.
            $dataSource = DataSource::create([
                'tenant_id' => tenant('id'),
                'connection_id' => $connection->id,
                'connection_resource_id' => $resource->id,
                'name' => 'Orders',
                'resource_type' => 'api_endpoint',
                'usage' => ['workflow_automation'],
                'status' => 'active',
                'sync_mode' => 'manual',
                'sync_schedule' => 'manual',
            ]);

            $first = app(SyncService::class)->run($connection->fresh(), $dataSource, $admin);
            $this->assertSame([2, 2, 0, 0], [$first->items_discovered, $first->items_created, $first->items_updated, $first->items_skipped], (string) $first->error_summary);

            $orders[1]['status'] = 'shipped';
            $second = app(SyncService::class)->run($connection->fresh(), $dataSource->fresh(), $admin);
            $this->assertSame([2, 0, 1, 1], [$second->items_discovered, $second->items_created, $second->items_updated, $second->items_skipped]);

            // Actions: path values are encoded, inputs are checked first.
            $service = app(ConnectionActionExecutionService::class);
            $getOrder = ConnectionAction::query()->where('connection_id', $connection->id)->where('key', 'get_order')->sole();
            $this->assertSame(['order_id'], $getOrder->input_schema['properties']['path']['required']);

            $execution = $service->execute($connection->fresh(), $getOrder, ['path' => ['order_id' => 'A/B']], $admin, idempotencyKey: 'get-1');
            $this->assertSame('completed', $execution->status, (string) $execution->error_message);
            $this->assertSame('shipped', $execution->output['data']['status']);

            $this->expectInvalidInput(fn () => $service->execute($connection->fresh(), $getOrder, ['path' => ['order_id' => '1'], 'extra' => true], $admin, idempotencyKey: 'get-2'));

            $create = ConnectionAction::query()->where('connection_id', $connection->id)->where('key', 'create_order')->sole();
            $this->expectInvalidInput(fn () => $service->execute($connection->fresh(), $create, ['body' => []], $admin, idempotencyKey: 'create-1'));
            $created = $service->execute($connection->fresh(), $create, ['body' => ['sku' => 'ABC']], $admin, idempotencyKey: 'create-2');
            $this->assertSame(201, $created->output['http_status']);
            Http::assertSent(fn (Request $request) => $request->method() === 'POST' && $request->url() === 'https://api.example.test/v1/orders' && $request['sku'] === 'ABC');
        });
    }

    public function test_private_destinations_are_refused_when_saving_a_connection(): void
    {
        [$tenant, $domain] = $this->createTenantWithDomain();
        $admin = $this->createTenantUser($tenant, ['name' => 'API Guard'], 'Tenant Administrator');
        $integrationId = $this->inTenant($tenant, fn () => ConnectionIntegration::query()->where('key', 'custom-rest')->value('id'));

        $this->actingAs($admin, 'tenant')->post("http://{$domain}/connections", [
            'connection_integration_id' => $integrationId,
            'name' => 'Internal API',
            'connection_type' => 'api',
            'auth_type' => 'bearer_token',
            'environment' => 'production',
            'configuration' => ['base_url' => 'https://internal.example.test'],
            'credential' => ['bearer_token' => 'token'],
        ])->assertSessionHasErrors('configuration.base_url');

        $this->inTenant($tenant, fn () => $this->assertSame(0, Connection::query()->where('name', 'Internal API')->count()));
    }

    private function expectInvalidInput(callable $call): void
    {
        try {
            $call();
        } catch (InvalidArgumentException) {
            $this->addToAssertionCount(1);

            return;
        }

        $this->fail('Expected the action input to be refused.');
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
