<?php

namespace Tests\Feature\Tenant\Connections;

use App\Enums\Connections\ConnectionType;
use App\Models\Connections\Connection;
use App\Models\Connections\ConnectionAction;
use App\Models\Connections\ConnectionIntegration;
use App\Models\Connections\ConnectionResource;
use App\Models\Connections\DatabaseDataSourceConfig;
use App\Models\Connections\DataSource;
use App\Services\Connections\ConnectionActionExecutionService;
use App\Services\Connections\ConnectionHealthService;
use App\Services\Connections\Connectors\Postgres\PostgresClient;
use App\Services\Connections\Connectors\PostgresConnector;
use App\Services\Connections\ResourceDiscoveryService;
use App\Services\Connections\SyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

/**
 * pdo_pgsql is not needed: the connector's client is replaced by one that
 * records each query and answers like PostgreSQL would.
 */
class PostgresConnectorTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    private FakePostgresClient $database;

    /** @var array<int, array<string, mixed>> */
    private array $connectedWith = [];

    protected function setUp(): void
    {
        parent::setUp();

        config(['connections.fake_connector' => 'off']);
        $this->database = new FakePostgresClient;
        PostgresConnector::connectUsing(function (array $config) {
            $this->connectedWith[] = $config;

            return $this->database;
        });
    }

    protected function tearDown(): void
    {
        PostgresConnector::connectUsing(null);
        $this->cleanUpTenants();
        parent::tearDown();
    }

    public function test_postgres_connection_is_read_only_schema_bound_and_never_reads_sensitive_columns(): void
    {
        [$tenant, $domain] = $this->createTenantWithDomain();
        $admin = $this->createTenantUser($tenant, ['name' => 'DB Admin'], 'Tenant Administrator');
        $integrationId = $this->inTenant($tenant, fn () => ConnectionIntegration::query()->where('key', 'postgresql')->value('id'));
        $payload = [
            'connection_integration_id' => $integrationId,
            'name' => 'CRM replica',
            'connection_type' => 'application',
            'auth_type' => 'database_credentials',
            'environment' => 'production',
            'configuration' => ['host' => '93.184.216.34', 'port' => 5432, 'database' => 'crm', 'schema' => 'public', 'sslmode' => 'require'],
            'credential' => ['username' => 'readonly', 'password' => 'db-secret'],
        ];

        $this->actingAs($admin, 'tenant')->post("http://{$domain}/connections", [...$payload, 'configuration' => [...$payload['configuration'], 'host' => '10.0.0.5']])
            ->assertSessionHasErrors('configuration.host');
        $this->actingAs($admin, 'tenant')->post("http://{$domain}/connections", $payload)->assertSessionHasNoErrors();

        $this->inTenant($tenant, function () use ($admin) {
            $connection = Connection::query()->where('name', 'CRM replica')->sole();
            $this->assertSame(ConnectionType::Database, $connection->connection_type);

            // Test: read-only session with the workspace timeout.
            $result = app(ConnectionHealthService::class)->test($connection, $admin);
            $this->assertTrue($result['ok'], $result['message']);
            $this->assertSame('Connected to PostgreSQL 16.2 (read-only session).', $result['message']);
            $this->assertSame(['readonly', 'db-secret', 'crm', 30000], [
                $this->connectedWith[0]['username'], $this->connectedWith[0]['password'], $this->connectedWith[0]['database'], $this->connectedWith[0]['statement_timeout_ms'],
            ]);

            // Discover: tables and views of the connection's schema only.
            $this->assertSame(2, app(ResourceDiscoveryService::class)->discover($connection, $admin));
            $this->assertSame(['public'], $this->database->lastBindings('information_schema'));
            $customers = ConnectionResource::query()->where('connection_id', $connection->id)->where('external_id', 'public.customers')->sole();
            $this->assertSame(['password_hash'], $customers->metadata['sensitive_columns']);
            $this->assertSame('database_view', ConnectionResource::query()->where('external_id', 'public.active_customers')->value('resource_type')?->value);
            $customers->forceFill(['selected_at' => now()])->save();
            $customers->permissions()->create(['tenant_id' => tenant('id'), 'subject_type' => 'workspace', 'subject_id' => null, 'capabilities' => ['resources.view', 'resources.sync']]);

            // Sync: allowed columns, then only rows changed since the cursor.
            $dataSource = DataSource::create([
                'tenant_id' => tenant('id'),
                'connection_id' => $connection->id,
                'connection_resource_id' => $customers->id,
                'name' => 'Customers',
                'usage' => ['knowledge_base'],
                'resource_type' => 'database_table',
                'status' => 'active',
                'sync_mode' => 'manual',
                'sync_schedule' => 'manual',
            ]);
            $config = DatabaseDataSourceConfig::create([
                'tenant_id' => tenant('id'),
                'data_source_id' => $dataSource->id,
                'schema_name' => 'public',
                'table_name' => 'customers',
                'primary_key' => 'id',
                'incremental_column' => 'updated_at',
                'allowed_columns' => ['id', 'email', 'updated_at'],
                'excluded_columns' => ['password_hash'],
                'row_limit' => 100,
                'read_only' => true,
            ]);

            $first = app(SyncService::class)->run($connection->fresh(), $dataSource, $admin);
            $this->assertSame([2, 2, '2026-12-02 10:00:00'], [$first->items_discovered, $first->items_created, $first->cursor_after], (string) $first->error_summary);
            $this->assertSame('select "id", "email", "updated_at" from "public"."customers" order by "updated_at" limit 100', $this->database->lastSql('"customers"'));

            $second = app(SyncService::class)->run($connection->fresh(), $dataSource->fresh(), $admin);
            $this->assertSame([1, 0, 1], [$second->items_discovered, $second->items_created, $second->items_updated], (string) $second->error_summary);
            $this->assertStringContainsString('where "updated_at" > ?', $this->database->lastSql('"customers"'));
            $this->assertSame(['2026-12-02 10:00:00'], $this->database->lastBindings('"customers"'));

            // Lookup action: exact matches on readable columns only.
            $lookup = ConnectionAction::query()->where('connection_id', $connection->id)->where('key', PostgresConnector::LOOKUP_ACTION)->sole();
            $this->assertFalse($lookup->enabled_for_ai);
            $service = app(ConnectionActionExecutionService::class);

            $found = $service->execute($connection->fresh(), $lookup, ['table' => 'customers', 'filters' => ['email' => 'ada@example.test']], $admin, idempotencyKey: 'lookup-1');
            $this->assertSame('completed', $found->status, (string) $found->error_message);
            $this->assertSame(1, $found->output['count']);
            $this->assertSame('select "id", "email", "updated_at" from "public"."customers" where "email" = ? limit 10', $this->database->lastSql('"customers"'));

            $secret = $service->execute($connection->fresh(), $lookup, ['table' => 'customers', 'filters' => ['password_hash' => 'x']], $admin, idempotencyKey: 'lookup-2');
            $this->assertSame(['failed', 'VALIDATION_ERROR'], [$secret->status, $secret->error_code]);

            // No filters: refused by the input check before the database is asked.
            $queries = count($this->database->queries);

            try {
                $service->execute($connection->fresh(), $lookup, ['table' => 'customers', 'filters' => []], $admin, idempotencyKey: 'lookup-3');
                $this->fail('A lookup without filters must be refused.');
            } catch (\InvalidArgumentException) {
                $this->assertSame($queries, count($this->database->queries));
            }

            // Another schema is refused.
            $config->forceFill(['schema_name' => 'billing'])->save();
            $refused = app(SyncService::class)->run($connection->fresh(), $dataSource->fresh(), $admin);
            $this->assertSame('PERMISSION_DENIED', $refused->error_code);
        });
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

class FakePostgresClient implements PostgresClient
{
    /** @var array<int, array{sql: string, bindings: array}> */
    public array $queries = [];

    public function select(string $sql, array $bindings = []): array
    {
        $this->queries[] = ['sql' => $sql, 'bindings' => $bindings];

        return match (true) {
            str_contains($sql, 'version()') => [['version' => 'PostgreSQL 16.2, compiled by gcc']],
            str_contains($sql, 'transaction_read_only') => [['read_only' => 'on']],
            str_contains($sql, 'information_schema') => [
                ['table_name' => 'active_customers', 'table_type' => 'VIEW', 'column_name' => 'id', 'data_type' => 'integer'],
                ['table_name' => 'customers', 'table_type' => 'BASE TABLE', 'column_name' => 'id', 'data_type' => 'integer'],
                ['table_name' => 'customers', 'table_type' => 'BASE TABLE', 'column_name' => 'email', 'data_type' => 'text'],
                ['table_name' => 'customers', 'table_type' => 'BASE TABLE', 'column_name' => 'password_hash', 'data_type' => 'text'],
                ['table_name' => 'customers', 'table_type' => 'BASE TABLE', 'column_name' => 'updated_at', 'data_type' => 'timestamp'],
            ],
            str_contains($sql, '"email" = ?') => [['id' => 1, 'email' => 'ada@example.test', 'updated_at' => '2026-12-01 09:00:00']],
            str_contains($sql, '"updated_at" > ?') => [['id' => 2, 'email' => 'grace@new.example.test', 'updated_at' => '2026-12-03 08:00:00']],
            str_contains($sql, '"customers"') => [
                ['id' => 1, 'email' => 'ada@example.test', 'updated_at' => '2026-12-01 09:00:00'],
                ['id' => 2, 'email' => 'grace@example.test', 'updated_at' => '2026-12-02 10:00:00'],
            ],
            default => [],
        };
    }

    public function lastSql(string $containing): ?string
    {
        return collect($this->queries)->last(fn ($query) => str_contains($query['sql'], $containing))['sql'] ?? null;
    }

    public function lastBindings(string $containing): ?array
    {
        return collect($this->queries)->last(fn ($query) => str_contains($query['sql'], $containing))['bindings'] ?? null;
    }
}
