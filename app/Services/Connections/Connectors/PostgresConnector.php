<?php

namespace App\Services\Connections\Connectors;

use App\Contracts\Connections\ConnectorInterface;
use App\Enums\Connections\ActionRiskLevel;
use App\Enums\Connections\CredentialStatus;
use App\Models\Connections\Connection;
use App\Models\Connections\ConnectionResource;
use App\Models\Connections\DataSource;
use App\Models\Connections\SyncRunItem;
use App\Services\Connections\ConnectionSettingsService;
use App\Services\Connections\ConnectorRequestException;
use App\Services\Connections\Connectors\Postgres\PdoPostgresClient;
use App\Services\Connections\Connectors\Postgres\PostgresClient;
use App\Services\Connections\DatabaseSafetyService;
use InvalidArgumentException;
use PDOException;
use Throwable;

/**
 * A PostgreSQL database, read-only.
 *
 * - The session is opened with every transaction READ ONLY and the
 *   workspace request timeout as the statement timeout.
 * - Only the schema set on the connection is visible: discovery lists its
 *   tables and views, and sync and lookups refuse any other schema.
 * - Queries are built from validated identifiers; values are always bound.
 * - Sensitive-looking columns (passwords, tokens, card numbers...) are
 *   never read.
 *
 * Needs the pdo_pgsql PHP extension.
 */
class PostgresConnector implements ConnectorInterface
{
    public const LOOKUP_ACTION = 'lookup_records';

    private const MAX_TABLES = 500;

    private const MAX_SYNC_ROWS = 5000;

    private const MAX_LOOKUP_ROWS = 100;

    /** @var (callable(array): PostgresClient)|null */
    private static $clientFactory = null;

    public function __construct(
        private readonly DatabaseSafetyService $safety,
        private readonly ConnectionSettingsService $settings,
    ) {}

    /**
     * Test hook: build the client from the connection settings without a
     * real database. Pass null to restore the PDO client.
     *
     * @param  (callable(array): PostgresClient)|null  $factory
     */
    public static function connectUsing(?callable $factory): void
    {
        self::$clientFactory = $factory;
    }

    public function testConnection(Connection $connection): array
    {
        try {
            $version = (string) ($this->run($connection, 'select version() as version')[0]['version'] ?? 'PostgreSQL');
            $readOnly = $this->run($connection, "select current_setting('transaction_read_only') as read_only")[0]['read_only'] ?? 'off';
        } catch (ConnectorRequestException $exception) {
            return ['ok' => false, 'code' => $exception->errorCode, 'message' => $exception->getMessage()];
        }

        return [
            'ok' => true,
            'code' => 'OK',
            'message' => 'Connected to '.mb_substr(strtok($version, ',') ?: $version, 0, 120).($readOnly === 'on' ? ' (read-only session).' : '.'),
            'read_only' => $readOnly === 'on',
        ];
    }

    public function discoverResources(Connection $connection): array
    {
        $schema = $this->schema($connection);
        $rows = $this->run($connection, <<<'SQL'
            select c.table_name, t.table_type, c.column_name, c.data_type
            from information_schema.columns c
            join information_schema.tables t on t.table_schema = c.table_schema and t.table_name = c.table_name
            where c.table_schema = ?
            order by c.table_name, c.ordinal_position
            limit 20000
            SQL, [$schema]);

        $tables = collect($rows)->groupBy('table_name')->take(self::MAX_TABLES);

        $this->registerLookupAction($connection);

        return $tables->map(function ($columns, string $table) use ($schema) {
            $names = $columns->pluck('column_name')->map(fn ($name) => (string) $name)->all();

            return [
                'external_id' => "{$schema}.{$table}",
                'name' => $table,
                'resource_type' => $columns->first()['table_type'] === 'VIEW' ? 'database_view' : 'database_table',
                'path' => "{$schema}.{$table}",
                'metadata' => [
                    'schema' => $schema,
                    'table' => $table,
                    'columns' => $columns->map(fn ($column) => ['name' => (string) $column['column_name'], 'type' => (string) $column['data_type']])->values()->all(),
                    'sensitive_columns' => $this->safety->sensitiveColumns($names),
                ],
                'capabilities' => ['records.query', 'sync.full'],
            ];
        })->values()->all();
    }

    /**
     * Reads the data source's table: its allowed columns (never sensitive
     * ones), its equality filters, rows newer than the last cursor when it
     * has an incremental column, up to its row limit.
     */
    public function sync(Connection $connection, ?int $dataSourceId = null): array
    {
        $dataSource = $dataSourceId ? DataSource::query()->with('databaseConfig')->where('connection_id', $connection->id)->find($dataSourceId) : null;
        $config = $dataSource?->databaseConfig;

        if (! $config) {
            throw new ConnectorRequestException('Choose the table and columns for this data source before syncing.', 'INVALID_CONFIGURATION');
        }

        if (filled($config->raw_sql)) {
            throw new ConnectorRequestException('Sync reads a table; custom SQL is not supported. Remove the SQL and choose a table.', 'INVALID_CONFIGURATION');
        }

        try {
            $normalized = $this->safety->validateDataSourceConfig([...$config->toArray(), 'schema_name' => $config->schema_name ?: $this->schema($connection)]);
        } catch (InvalidArgumentException $exception) {
            throw new ConnectorRequestException($exception->getMessage(), 'INVALID_CONFIGURATION');
        }

        $schema = $this->assertAllowedSchema($connection, $config->schema_name);
        $columns = array_values(array_diff($normalized['allowed_columns'], $normalized['excluded_columns'], $normalized['sensitive_columns']));
        $cursorColumn = $config->incremental_column;
        $orderColumn = $cursorColumn ?: $config->primary_key;
        $selected = array_values(array_unique(array_filter([...$columns, $config->primary_key, $cursorColumn])));
        $limit = min((int) $config->row_limit, self::MAX_SYNC_ROWS);

        [$where, $bindings] = $this->filters((array) $config->filters, $columns);

        if ($cursorColumn && filled($dataSource->last_cursor)) {
            $where[] = $this->quote($cursorColumn).' > ?';
            $bindings[] = $dataSource->last_cursor;
        }

        $sql = 'select '.implode(', ', array_map(fn ($column) => $this->quote($column), $selected))
            .' from '.$this->quote($schema).'.'.$this->quote($config->table_name)
            .($where ? ' where '.implode(' and ', $where) : '')
            .($orderColumn ? ' order by '.$this->quote($orderColumn) : '')
            .' limit '.$limit;

        $rows = $this->run($connection, $sql, $bindings);
        $previous = $this->previousHashes($dataSource);
        $counts = ['created' => 0, 'updated' => 0, 'skipped' => 0];
        $items = [];
        $cursor = $dataSource->last_cursor;

        foreach ($rows as $index => $row) {
            $externalId = $config->primary_key && is_scalar($row[$config->primary_key] ?? null) ? (string) $row[$config->primary_key] : 'row-'.$index;
            $record = array_intersect_key($row, array_flip($columns));
            $hash = hash('sha256', json_encode($record));
            $operation = ! array_key_exists($externalId, $previous) ? 'create' : ($previous[$externalId] === $hash ? 'skip' : 'update');
            $counts[match ($operation) { 'create' => 'created', 'update' => 'updated', default => 'skipped' }]++;

            if ($cursorColumn && isset($row[$cursorColumn])) {
                $cursor = (string) $row[$cursorColumn];
            }

            if (count($items) < CustomRestConnector::MAX_SYNC_ITEMS) {
                $items[] = [
                    'external_id' => mb_substr($externalId, 0, 255),
                    'operation' => $operation,
                    'status' => $operation === 'skip' ? 'skipped' : 'processed',
                    'content_hash' => $hash,
                    'metadata' => array_slice($record, 0, 20, true),
                ];
            }
        }

        return [
            'items_discovered' => count($rows),
            'items_created' => $counts['created'],
            'items_updated' => $counts['updated'],
            'items_deleted' => 0,
            'items_skipped' => $counts['skipped'],
            'items_failed' => 0,
            'bytes_received' => strlen((string) json_encode($rows)),
            'api_requests' => 1,
            'cursor_after' => $cursor,
            'items' => $items,
        ];
    }

    /**
     * lookup_records: rows of one discovered table matching equality
     * filters, e.g. {"table": "customers", "filters": {"email": "a@b.c"}}.
     */
    public function executeAction(Connection $connection, string $actionKey, array $input = []): array
    {
        if ($actionKey !== self::LOOKUP_ACTION) {
            throw new ConnectorRequestException("PostgreSQL connections have no action named {$actionKey}.", 'NOT_SUPPORTED');
        }

        $schema = $this->schema($connection);
        $table = (string) ($input['table'] ?? '');
        $resource = ConnectionResource::query()
            ->where('connection_id', $connection->id)
            ->where('external_id', "{$schema}.{$table}")
            ->first();

        if (! $resource) {
            throw new ConnectorRequestException("Discover the database first; {$table} is not a known table in {$schema}.", 'VALIDATION_ERROR');
        }

        $sensitive = (array) ($resource->metadata['sensitive_columns'] ?? []);
        $columns = array_values(array_diff(array_column((array) ($resource->metadata['columns'] ?? []), 'name'), $sensitive));
        [$where, $bindings] = $this->filters((array) ($input['filters'] ?? []), $columns);

        if ($where === []) {
            throw new ConnectorRequestException('Give at least one filter, so a lookup never reads a whole table.', 'VALIDATION_ERROR');
        }

        $limit = max(1, min((int) ($input['limit'] ?? 10), self::MAX_LOOKUP_ROWS));
        $rows = $this->run($connection, 'select '.implode(', ', array_map(fn ($column) => $this->quote($column), $columns))
            .' from '.$this->quote($schema).'.'.$this->quote($table)
            .' where '.implode(' and ', $where)
            .' limit '.$limit, $bindings);

        return ['ok' => true, 'count' => count($rows), 'rows' => $rows];
    }

    public function capabilities(): array
    {
        return ['connection.test', 'resource.list', 'records.query', 'sync.full', 'sync.incremental'];
    }

    /**
     * Equality filters on known columns, as SQL conditions with bindings.
     *
     * @param  array<int, string>  $columns
     * @return array{0: array<int, string>, 1: array<int, mixed>}
     */
    private function filters(array $filters, array $columns): array
    {
        $where = [];
        $bindings = [];

        foreach ($filters as $column => $value) {
            if (! is_string($column) || ! in_array($column, $columns, true)) {
                throw new ConnectorRequestException('Filters can only use the readable columns of the table.', 'VALIDATION_ERROR');
            }

            if ($value === null) {
                $where[] = $this->quote($column).' is null';

                continue;
            }

            if (! is_scalar($value)) {
                throw new ConnectorRequestException('Filter values must be plain values (equality only).', 'VALIDATION_ERROR');
            }

            $where[] = $this->quote($column).' = ?';
            $bindings[] = is_bool($value) ? ($value ? 'true' : 'false') : $value;
        }

        return [$where, $bindings];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function run(Connection $connection, string $sql, array $bindings = []): array
    {
        try {
            return $this->client($connection)->select($sql, $bindings);
        } catch (ConnectorRequestException $exception) {
            throw $exception;
        } catch (PDOException $exception) {
            throw $this->databaseError($exception);
        }
    }

    private function client(Connection $connection): PostgresClient
    {
        $configuration = (array) $connection->configuration;
        $credential = $connection->credentials()->where('status', CredentialStatus::Active->value)->latest('id')->first()?->encrypted_payload ?? [];
        $host = (string) ($configuration['host'] ?? '');
        $database = (string) ($configuration['database'] ?? '');
        $sslmode = (string) ($configuration['sslmode'] ?? 'require');

        if (! preg_match('/^[A-Za-z0-9.-]{1,253}$/', $host) || ! preg_match('/^[A-Za-z0-9_$-]{1,63}$/', $database) || ! in_array($sslmode, ['require', 'verify-full', 'prefer'], true)) {
            throw new ConnectorRequestException('The database host, name or SSL setting is not valid.', 'INVALID_CONFIGURATION');
        }

        if (blank($credential['username'] ?? null)) {
            throw new ConnectorRequestException('Add the database username and password.', 'AUTHENTICATION_REQUIRED');
        }

        try {
            // Checked on every connection, so a DNS change cannot reach a private address.
            $this->safety->validateDestination($host);
        } catch (InvalidArgumentException $exception) {
            throw new ConnectorRequestException($exception->getMessage(), 'URL_BLOCKED');
        }

        $config = [
            'host' => $host,
            'port' => (int) ($configuration['port'] ?? 5432),
            'database' => $database,
            'sslmode' => $sslmode,
            'username' => (string) $credential['username'],
            'password' => (string) ($credential['password'] ?? ''),
            'statement_timeout_ms' => max(1, (int) $this->settings->value('request_timeout_seconds')) * 1000,
        ];

        if (self::$clientFactory) {
            return (self::$clientFactory)($config);
        }

        if (! extension_loaded('pdo_pgsql')) {
            throw new ConnectorRequestException('This server cannot connect to PostgreSQL: the pdo_pgsql PHP extension is not installed.', 'INVALID_CONFIGURATION');
        }

        try {
            return new PdoPostgresClient($config);
        } catch (PDOException $exception) {
            throw $this->databaseError($exception);
        }
    }

    /**
     * PostgreSQL errors without the SQL or connection string they may echo.
     */
    private function databaseError(Throwable $exception): ConnectorRequestException
    {
        $message = $exception->getMessage();
        $state = $exception instanceof PDOException ? (string) ($exception->errorInfo[0] ?? $exception->getCode()) : '';

        return match (true) {
            str_contains($message, 'password authentication failed') || $state === '28P01' || $state === '28000' => new ConnectorRequestException('PostgreSQL refused the username or password.', 'AUTHENTICATION_REQUIRED', 401),
            str_contains($message, 'statement timeout') || $state === '57014' => new ConnectorRequestException('The query took longer than the workspace request timeout.', 'TIMEOUT'),
            str_contains($message, 'timeout expired') || str_contains($message, 'could not connect') || str_contains($message, 'Connection refused') || str_starts_with($state, '08') => new ConnectorRequestException('PromptBot could not reach the database server.', 'NETWORK_ERROR'),
            $state === '42P01' || $state === '42703' => new ConnectorRequestException('A table or column no longer exists in the database.', 'SCHEMA_CHANGED'),
            $state === '42501' => new ConnectorRequestException('The database user is not allowed to read this table.', 'PERMISSION_DENIED'),
            default => new ConnectorRequestException('The database returned an error'.($state !== '' ? " (SQLSTATE {$state})" : '').'.', 'DATABASE_ERROR'),
        };
    }

    private function schema(Connection $connection): string
    {
        $schema = (string) ($connection->configuration['schema'] ?? 'public');

        if (! preg_match('/^[A-Za-z_][A-Za-z0-9_$]{0,62}$/', $schema)) {
            throw new ConnectorRequestException('The schema name is not valid.', 'INVALID_CONFIGURATION');
        }

        return $schema;
    }

    private function assertAllowedSchema(Connection $connection, ?string $schema): string
    {
        $allowed = $this->schema($connection);

        if ($schema && $schema !== $allowed) {
            throw new ConnectorRequestException("This connection may only read the {$allowed} schema.", 'PERMISSION_DENIED');
        }

        return $allowed;
    }

    private function quote(string $identifier): string
    {
        if (! preg_match('/^[A-Za-z_][A-Za-z0-9_$]{0,62}$/', $identifier)) {
            throw new ConnectorRequestException("{$identifier} is not a valid column or table name.", 'VALIDATION_ERROR');
        }

        return '"'.$identifier.'"';
    }

    /**
     * @return array<string, ?string>
     */
    private function previousHashes(DataSource $dataSource): array
    {
        $lastRunId = SyncRunItem::query()->where('data_source_id', $dataSource->id)->max('sync_run_id');

        return $lastRunId
            ? SyncRunItem::query()->where('sync_run_id', $lastRunId)->where('data_source_id', $dataSource->id)->pluck('content_hash', 'external_id')->all()
            : [];
    }

    private function registerLookupAction(Connection $connection): void
    {
        $existing = $connection->actions()->where('key', self::LOOKUP_ACTION)->first();

        $connection->actions()->updateOrCreate(['key' => self::LOOKUP_ACTION], [
            'tenant_id' => tenant('id'),
            'connection_integration_id' => $connection->connection_integration_id,
            'name' => 'Look up records',
            'description' => 'Find up to 100 rows of one table by exact column values. Sensitive columns are never returned.',
            'action_type' => 'database_lookup',
            'risk_level' => ActionRiskLevel::Low,
            'requires_approval' => (bool) $existing?->requires_approval,
            // Off until someone enables it for agents or workflows.
            'enabled_for_ai' => (bool) $existing?->enabled_for_ai,
            'enabled_for_workflows' => (bool) $existing?->enabled_for_workflows,
            'input_schema' => [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => ['table', 'filters'],
                'properties' => [
                    'table' => ['type' => 'string', 'maxLength' => 63],
                    'filters' => ['type' => 'object'],
                    'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => self::MAX_LOOKUP_ROWS],
                ],
            ],
            'capabilities' => ['records.query'],
            'status' => $existing?->status ?? 'active',
        ]);
    }
}
