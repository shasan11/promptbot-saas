<?php

namespace App\Services\Connections\Connectors;

use App\Models\Connections\ApiOperation;
use App\Models\Connections\Connection;
use App\Models\Connections\ConnectionResource;
use App\Models\Connections\DataSource;
use App\Models\Connections\SyncRunItem;
use App\Services\Connections\ConnectorRequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Arr;

/**
 * Any HTTPS JSON API the workspace describes itself: a base URL on the
 * connection, and "API operations" (method + path + schemas) added on the
 * connection's API page. Operations become actions that agents and
 * workflows can run; GET operations without path parameters can also be
 * synced as data sources.
 */
class CustomRestConnector extends AbstractHttpConnector
{
    /** Items read from one sync; also SyncService's per-run item cap. */
    public const MAX_SYNC_ITEMS = 200;

    private const DEFAULT_MAX_RESPONSE_KB = 1024;

    /** Never let an operation override these. */
    private const RESERVED_HEADERS = ['host', 'content-length', 'transfer-encoding', 'connection', 'authorization', 'cookie'];

    public function testConnection(Connection $connection): array
    {
        try {
            $response = $this->request($connection, 'GET', $this->url($connection, $connection->configuration['health_path'] ?? '/'), [
                'max_bytes' => self::DEFAULT_MAX_RESPONSE_KB * 1024,
            ]);
        } catch (ConnectorRequestException $exception) {
            return ['ok' => false, 'code' => $exception->errorCode, 'message' => $exception->getMessage(), 'http_status' => $exception->httpStatus];
        }

        return ['ok' => true, 'code' => 'OK', 'message' => "The API answered with HTTP {$response->status()}.", 'http_status' => $response->status()];
    }

    public function discoverResources(Connection $connection): array
    {
        return $this->operations($connection)
            ->filter(fn (ApiOperation $operation) => $operation->method === 'GET' && $this->pathParameters($operation->path) === [])
            ->map(fn (ApiOperation $operation) => [
                'external_id' => "operation:{$operation->key}",
                'name' => $operation->name,
                'resource_type' => 'api_endpoint',
                'path' => $operation->path,
                'metadata' => ['operation_key' => $operation->key, 'method' => $operation->method],
                'capabilities' => ['resource.read'],
            ])
            ->values()
            ->all();
    }

    /**
     * Reads the data source's endpoint and records each item it returns. An
     * item counts as created or updated by comparing its content hash with
     * the previous sync; nothing is stored beyond the sync records.
     */
    public function sync(Connection $connection, ?int $dataSourceId = null): array
    {
        $dataSource = $dataSourceId ? DataSource::query()->where('connection_id', $connection->id)->find($dataSourceId) : null;
        $endpoint = $this->syncEndpoint($connection, $dataSource);
        $response = $this->request($connection, 'GET', $this->url($connection, $endpoint['path']), [
            'query' => $endpoint['query'],
            'timeout' => $endpoint['timeout'],
            'max_bytes' => $endpoint['max_bytes'],
        ]);

        $records = $this->extractItems($response, $dataSource?->configuration['items_path'] ?? null);
        $idField = (string) ($dataSource?->configuration['id_field'] ?? 'id');
        $previous = $dataSource ? $this->previousHashes($dataSource) : [];
        $counts = ['created' => 0, 'updated' => 0, 'skipped' => 0];
        $items = [];

        foreach (array_slice($records, 0, self::MAX_SYNC_ITEMS) as $index => $record) {
            $externalId = is_array($record) && is_scalar(Arr::get($record, $idField)) ? (string) Arr::get($record, $idField) : 'item-'.$index;
            $hash = hash('sha256', json_encode($record));
            $operation = ! array_key_exists($externalId, $previous) ? 'create' : ($previous[$externalId] === $hash ? 'skip' : 'update');
            $counts[match ($operation) { 'create' => 'created', 'update' => 'updated', default => 'skipped' }]++;

            $items[] = [
                'external_id' => mb_substr($externalId, 0, 255),
                'operation' => $operation,
                'status' => $operation === 'skip' ? 'skipped' : 'processed',
                'content_hash' => $hash,
                'metadata' => is_array($record) ? array_slice($record, 0, 20, true) : ['value' => $record],
            ];
        }

        return [
            'items_discovered' => count($records),
            'items_created' => $counts['created'],
            'items_updated' => $counts['updated'],
            'items_deleted' => 0,
            'items_skipped' => $counts['skipped'] + max(0, count($records) - self::MAX_SYNC_ITEMS),
            'items_failed' => 0,
            'bytes_received' => strlen($response->body()),
            'api_requests' => 1,
            'cursor_after' => null,
            'items' => $items,
        ];
    }

    /**
     * Runs one API operation. Input: {path: {param: value}, query: {...}, body: {...}},
     * already checked against the action's input schema by
     * ConnectionActionExecutionService.
     */
    public function executeAction(Connection $connection, string $actionKey, array $input = []): array
    {
        $operation = $this->operations($connection)->firstWhere('key', $actionKey);

        if (! $operation) {
            throw new ConnectorRequestException("There is no active API operation named {$actionKey} on this connection.", 'INVALID_CONFIGURATION');
        }

        $options = [
            'headers' => $this->operationHeaders($operation),
            'timeout' => $operation->timeout_seconds,
            'max_bytes' => ($operation->max_response_kb ?: self::DEFAULT_MAX_RESPONSE_KB) * 1024,
        ];

        if (! empty($input['query']) && is_array($input['query'])) {
            $options['query'] = $input['query'];
        }

        if (in_array($operation->method, ['POST', 'PUT', 'PATCH'], true) && array_key_exists('body', $input)) {
            $options['json'] = $input['body'];
        }

        $response = $this->request($connection, $operation->method, $this->url($connection, $this->fillPath($operation->path, (array) ($input['path'] ?? []))), $options);

        return [
            'ok' => true,
            'http_status' => $response->status(),
            'data' => $response->json() ?? mb_substr($response->body(), 0, 65536),
        ];
    }

    public function capabilities(): array
    {
        return ['connection.test', 'resource.list', 'resource.read', 'sync.full', 'actions.execute'];
    }

    /**
     * The `{name}` placeholders in an operation path.
     *
     * @return array<int, string>
     */
    public static function pathParameters(string $path): array
    {
        preg_match_all('/\{([A-Za-z_][A-Za-z0-9_]{0,63})\}/', $path, $matches);

        return array_values(array_unique($matches[1]));
    }

    /**
     * The action input schema for an operation, used when the operation is
     * saved (see ApiOperationController).
     *
     * @return array<string, mixed>
     */
    public static function inputSchema(ApiOperation $operation): array
    {
        $properties = [];
        $required = [];
        $parameters = self::pathParameters($operation->path);

        if ($parameters !== []) {
            $properties['path'] = [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => $parameters,
                'properties' => collect($parameters)->mapWithKeys(fn ($name) => [$name => ['type' => 'string', 'maxLength' => 200]])->all(),
            ];
            $required[] = 'path';
        }

        $properties['query'] = $operation->query_schema ?: ['type' => 'object'];

        if (in_array($operation->method, ['POST', 'PUT', 'PATCH'], true)) {
            $properties['body'] = $operation->body_schema ?: ['type' => 'object'];
        }

        return array_filter([
            'type' => 'object',
            'additionalProperties' => false,
            'required' => $required,
            'properties' => $properties,
        ], fn ($value) => $value !== []);
    }

    private function url(Connection $connection, string $path): string
    {
        $base = rtrim((string) ($connection->configuration['base_url'] ?? ''), '/');

        if ($base === '') {
            throw new ConnectorRequestException('Set the base URL for this connection.', 'INVALID_CONFIGURATION');
        }

        return $base.'/'.ltrim($path, '/');
    }

    /**
     * Path values are URL-encoded, so one cannot add path segments or a query.
     */
    private function fillPath(string $path, array $values): string
    {
        return preg_replace_callback('/\{([A-Za-z_][A-Za-z0-9_]{0,63})\}/', function (array $match) use ($values) {
            $value = $values[$match[1]] ?? null;

            if (! is_scalar($value) || (string) $value === '') {
                throw new ConnectorRequestException("The path value {$match[1]} is missing.", 'VALIDATION_ERROR');
            }

            return rawurlencode((string) $value);
        }, $path);
    }

    /**
     * @return array<string, string>
     */
    private function operationHeaders(ApiOperation $operation): array
    {
        return collect((array) $operation->headers)
            ->filter(fn ($value, $name) => is_string($name) && is_scalar($value) && ! in_array(strtolower($name), self::RESERVED_HEADERS, true))
            ->map(fn ($value) => (string) $value)
            ->all();
    }

    /**
     * @return \Illuminate\Support\Collection<int, ApiOperation>
     */
    private function operations(Connection $connection)
    {
        return ApiOperation::query()->where('connection_id', $connection->id)->where('status', 'active')->get();
    }

    /**
     * @return array{path: string, query: array, timeout: ?int, max_bytes: int}
     */
    private function syncEndpoint(Connection $connection, ?DataSource $dataSource): array
    {
        $resource = $dataSource?->connection_resource_id ? ConnectionResource::query()->find($dataSource->connection_resource_id) : null;
        $operationKey = $resource?->metadata['operation_key'] ?? null;
        $operation = $operationKey ? $this->operations($connection)->firstWhere('key', $operationKey) : null;
        $path = $operation?->path ?? $dataSource?->configuration['path'] ?? $resource?->path;

        if (! is_string($path) || $path === '' || ! str_starts_with($path, '/') || $this->pathParameters($path) !== []) {
            throw new ConnectorRequestException('Choose a GET endpoint without path parameters for this data source.', 'INVALID_CONFIGURATION');
        }

        return [
            'path' => $path,
            'query' => (array) ($dataSource?->configuration['query'] ?? []),
            'timeout' => $operation?->timeout_seconds,
            'max_bytes' => ($operation?->max_response_kb ?: self::DEFAULT_MAX_RESPONSE_KB) * 1024,
        ];
    }

    /**
     * The list of records in a JSON response: the response itself if it is a
     * list, the value at `items_path`, or the first of data / items /
     * results / records that is a list.
     *
     * @return array<int, mixed>
     */
    private function extractItems(Response $response, ?string $itemsPath): array
    {
        $json = $response->json();

        if (! is_array($json)) {
            throw new ConnectorRequestException('The endpoint did not return JSON.', 'SCHEMA_CHANGED');
        }

        if (filled($itemsPath)) {
            $items = Arr::get($json, $itemsPath);

            if (! is_array($items) || ! array_is_list($items)) {
                throw new ConnectorRequestException("The response has no list at {$itemsPath}.", 'SCHEMA_CHANGED');
            }

            return $items;
        }

        if (array_is_list($json)) {
            return $json;
        }

        foreach (['data', 'items', 'results', 'records'] as $key) {
            if (isset($json[$key]) && is_array($json[$key]) && array_is_list($json[$key])) {
                return $json[$key];
            }
        }

        // A single object: one item.
        return [$json];
    }

    /**
     * The content hash of each item at the data source's most recent sync.
     *
     * @return array<string, ?string>
     */
    private function previousHashes(DataSource $dataSource): array
    {
        $lastRunId = SyncRunItem::query()->where('data_source_id', $dataSource->id)->max('sync_run_id');

        if (! $lastRunId) {
            return [];
        }

        return SyncRunItem::query()
            ->where('sync_run_id', $lastRunId)
            ->where('data_source_id', $dataSource->id)
            ->pluck('content_hash', 'external_id')
            ->all();
    }
}
