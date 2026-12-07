<?php

namespace App\Services\Connections;

use App\Enums\Connections\ConnectionHealth;
use App\Enums\Connections\ConnectionStatus;
use App\Enums\Connections\SyncStatus;
use App\Models\Connections\Connection;
use App\Models\Connections\DataSource;
use App\Models\Connections\SyncRun;
use App\Models\Connections\SyncRunItem;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Throwable;

class SyncService
{
    private const MAX_RECORDED_ITEMS = 500;

    public function __construct(
        private readonly ConnectorManager $connectors,
        private readonly ConnectionAuditService $audit,
        private readonly SyncLockService $locks,
        private readonly ProviderRateLimitService $rateLimits,
        private readonly ConnectionResourcePermissionService $resourcePermissions,
        private readonly ConnectionCircuitBreakerService $circuitBreaker,
    ) {}

    public function run(Connection $connection, ?DataSource $dataSource = null, ?User $actor = null, string $trigger = 'manual'): SyncRun
    {
        $lock = $this->locks->acquire($connection, $dataSource);

        try {
            if ($dataSource) {
                try {
                    $this->resourcePermissions->assertDataSourceSyncAllowed($dataSource, $actor);
                } catch (InvalidArgumentException $exception) {
                    return $this->failForResourcePermission($connection, $dataSource, $actor, $trigger, $exception->getMessage());
                }
            }

            if ($this->circuitBreaker->isOpen($connection)) {
                return $this->pauseForCircuitBreaker($connection, $dataSource, $actor, $trigger);
            }

            if ($rateLimit = $this->rateLimits->activeBackoff($connection)) {
                return $this->pauseForRateLimit($connection, $dataSource, $actor, $trigger, $rateLimit);
            }

            return DB::transaction(function () use ($connection, $dataSource, $actor, $trigger): SyncRun {
            $started = now();
            $run = SyncRun::create([
                'tenant_id' => tenant('id'),
                'connection_id' => $connection->id,
                'data_source_id' => $dataSource?->id,
                'sync_type' => $dataSource?->sync_mode?->value ?? 'manual',
                'status' => SyncStatus::Running,
                'started_at' => $started,
                'cursor_before' => $dataSource?->last_cursor,
                'triggered_by' => $actor?->id,
                'trigger_source' => $trigger,
            ]);

            $this->audit->record('sync.started', $connection, $actor, dataSource: $dataSource, syncRun: $run);
            try {
                $result = $this->connectors->for($connection)->sync($connection, $dataSource?->id);
            } catch (Throwable $exception) {
                return $this->failForConnectorException($connection, $dataSource, $actor, $run, $started, $exception);
            }
            $completed = now();
            $rateLimit = $this->recordProviderRateLimit($connection, $result);

            $run->forceFill([
                'status' => SyncStatus::Completed,
                'completed_at' => $completed,
                'duration_ms' => max(1, $completed->diffInMilliseconds($started)),
                'cursor_after' => $result['cursor_after'] ?? null,
                'items_discovered' => $result['items_discovered'] ?? 0,
                'items_created' => $result['items_created'] ?? 0,
                'items_updated' => $result['items_updated'] ?? 0,
                'items_deleted' => $result['items_deleted'] ?? 0,
                'items_skipped' => $result['items_skipped'] ?? 0,
                'items_failed' => $result['items_failed'] ?? 0,
                'bytes_received' => $result['bytes_received'] ?? 0,
                'api_requests' => $result['api_requests'] ?? 0,
            ])->save();

            foreach ($this->sampleItems($result) as $item) {
                SyncRunItem::updateOrCreate(
                    ['sync_run_id' => $run->id, 'external_id' => $item['external_id'], 'operation' => $item['operation']],
                    [
                        'tenant_id' => tenant('id'),
                        'data_source_id' => $dataSource?->id,
                        'status' => $item['status'],
                        'content_hash' => $item['content_hash'] ?? null,
                        'metadata' => $item['metadata'] ?? [],
                    ]
                );
            }

            // Content-bearing connectors (Drive, Notion, GitHub) also return
            // document text, which goes into the data source's knowledge base.
            if ($dataSource && (! empty($result['documents']) || ! empty($result['deleted_external_ids']))) {
                $knowledge = app(ConnectionKnowledgeIngestionService::class)->ingest($dataSource, (array) ($result['documents'] ?? []), (array) ($result['deleted_external_ids'] ?? []));

                if (array_sum($knowledge) > 0) {
                    $this->audit->record('sync.knowledge_updated', $connection, $actor, message: 'Knowledge base updated from sync.', context: $knowledge, dataSource: $dataSource, syncRun: $run);
                }
            }

            if ($dataSource) {
                $dataSource->forceFill([
                    'last_synced_at' => $completed,
                    'last_successful_sync_at' => $completed,
                    'last_cursor' => $result['cursor_after'] ?? $dataSource->last_cursor,
                    'records_synced' => $dataSource->records_synced + ($result['items_created'] ?? 0) + ($result['items_updated'] ?? 0),
                    'bytes_synced' => $dataSource->bytes_synced + ($result['bytes_received'] ?? 0),
                ])->save();
            }

            $connection->forceFill([
                'status' => $rateLimit?->backoff_until?->isFuture() ? ConnectionStatus::RateLimited : ConnectionStatus::Active,
                'health_status' => $rateLimit?->backoff_until?->isFuture() ? ConnectionHealth::RateLimited : ConnectionHealth::Healthy,
                'last_successful_check_at' => $completed,
            ])->save();
            $this->circuitBreaker->recordSuccess($connection);

            $this->audit->record('sync.completed', $connection, $actor, message: 'Sync completed.', context: Arr::except($result, ['items', 'documents', 'deleted_external_ids']), dataSource: $dataSource, syncRun: $run);

            return $run;
            });
        } finally {
            optional($lock)->release();
        }
    }

    /**
     * The per-item records a connector reported, capped so a large sync does
     * not write thousands of rows. Nothing is invented when it reports none.
     */
    private function sampleItems(array $result): array
    {
        return collect($result['items'] ?? [])
            ->filter(fn ($item) => is_array($item) && filled($item['external_id'] ?? null))
            ->take(self::MAX_RECORDED_ITEMS)
            ->map(fn (array $item) => [
                'external_id' => (string) $item['external_id'],
                'operation' => (string) ($item['operation'] ?? 'update'),
                'status' => (string) ($item['status'] ?? 'processed'),
                'content_hash' => $item['content_hash'] ?? null,
                'metadata' => app(SecretRedactor::class)->redact((array) ($item['metadata'] ?? [])),
            ])
            ->values()
            ->all();
    }

    private function pauseForRateLimit(Connection $connection, ?DataSource $dataSource, ?User $actor, string $trigger, $rateLimit): SyncRun
    {
        $existing = $connection->syncRuns()
            ->where('status', SyncStatus::RateLimited->value)
            ->where('error_code', 'RATE_LIMITED')
            ->when($dataSource, fn ($query) => $query->where('data_source_id', $dataSource->id), fn ($query) => $query->whereNull('data_source_id'))
            ->when($rateLimit->observed_at, fn ($query) => $query->where('started_at', '>=', $rateLimit->observed_at->copy()->subSecond()))
            ->latest('started_at')
            ->first();

        if ($existing) {
            return $existing;
        }

        return DB::transaction(function () use ($connection, $dataSource, $actor, $trigger, $rateLimit): SyncRun {
            $now = now();
            $seconds = $this->rateLimits->backoffSeconds($rateLimit);
            $message = 'Sync paused because the provider is rate limited. Retry after '.$rateLimit->backoff_until?->toDateTimeString().'.';

            $run = SyncRun::create([
                'tenant_id' => tenant('id'),
                'connection_id' => $connection->id,
                'data_source_id' => $dataSource?->id,
                'sync_type' => $dataSource?->sync_mode?->value ?? 'manual',
                'status' => SyncStatus::RateLimited,
                'started_at' => $now,
                'completed_at' => $now,
                'duration_ms' => 1,
                'cursor_before' => $dataSource?->last_cursor,
                'retry_count' => 0,
                'error_code' => 'RATE_LIMITED',
                'error_summary' => $message,
                'triggered_by' => $actor?->id,
                'trigger_source' => $trigger,
            ]);

            $connection->forceFill([
                'status' => ConnectionStatus::RateLimited,
                'health_status' => ConnectionHealth::RateLimited,
                'last_error_at' => $now,
                'last_error_code' => 'RATE_LIMITED',
                'last_error_message' => $message,
            ])->save();

            $this->audit->record('sync.rate_limited', $connection, $actor, 'rate_limited', $message, [
                'provider' => $rateLimit->provider,
                'bucket' => $rateLimit->bucket,
                'remaining' => $rateLimit->remaining,
                'limit' => $rateLimit->limit,
                'resets_at' => $rateLimit->resets_at?->toIso8601String(),
                'backoff_until' => $rateLimit->backoff_until?->toIso8601String(),
                'backoff_seconds' => $seconds,
            ], $dataSource, $run, 'warning');

            return $run;
        });
    }

    private function failForResourcePermission(Connection $connection, DataSource $dataSource, ?User $actor, string $trigger, string $message): SyncRun
    {
        return DB::transaction(function () use ($connection, $dataSource, $actor, $trigger, $message): SyncRun {
            $now = now();

            $run = SyncRun::create([
                'tenant_id' => tenant('id'),
                'connection_id' => $connection->id,
                'data_source_id' => $dataSource->id,
                'sync_type' => $dataSource->sync_mode?->value ?? 'manual',
                'status' => SyncStatus::Failed,
                'started_at' => $now,
                'completed_at' => $now,
                'duration_ms' => 1,
                'cursor_before' => $dataSource->last_cursor,
                'error_code' => 'RESOURCE_PERMISSION_DENIED',
                'error_summary' => $message,
                'triggered_by' => $actor?->id,
                'trigger_source' => $trigger,
            ]);

            $connection->forceFill([
                'status' => ConnectionStatus::NeedsAttention,
                'health_status' => ConnectionHealth::NeedsAttention,
                'last_error_at' => $now,
                'last_error_code' => 'RESOURCE_PERMISSION_DENIED',
                'last_error_message' => $message,
            ])->save();

            $this->audit->record('sync.resource_permission_denied', $connection, $actor, 'denied', $message, [
                'resource_id' => $dataSource->connection_resource_id,
                'data_source_id' => $dataSource->id,
            ], $dataSource, $run, 'warning');

            return $run;
        });
    }

    private function pauseForCircuitBreaker(Connection $connection, ?DataSource $dataSource, ?User $actor, string $trigger): SyncRun
    {
        return DB::transaction(function () use ($connection, $dataSource, $actor, $trigger): SyncRun {
            $now = now();
            $openUntil = $this->circuitBreaker->openUntil($connection);
            $message = 'Sync paused because this provider circuit is temporarily open after repeated failures. Retry after '.$openUntil?->toDateTimeString().'.';

            $run = SyncRun::create([
                'tenant_id' => tenant('id'),
                'connection_id' => $connection->id,
                'data_source_id' => $dataSource?->id,
                'sync_type' => $dataSource?->sync_mode?->value ?? 'manual',
                'status' => SyncStatus::Paused,
                'started_at' => $now,
                'completed_at' => $now,
                'duration_ms' => 1,
                'cursor_before' => $dataSource?->last_cursor,
                'error_code' => 'CIRCUIT_OPEN',
                'error_summary' => $message,
                'triggered_by' => $actor?->id,
                'trigger_source' => $trigger,
            ]);

            $connection->forceFill([
                'status' => ConnectionStatus::Degraded,
                'health_status' => ConnectionHealth::Degraded,
                'last_error_at' => $now,
                'last_error_code' => 'CIRCUIT_OPEN',
                'last_error_message' => $message,
            ])->save();

            $this->audit->record('sync.circuit_open', $connection, $actor, 'paused', $message, [
                'open_until' => $openUntil?->toIso8601String(),
            ], $dataSource, $run, 'warning');

            return $run;
        });
    }

    private function failForConnectorException(Connection $connection, ?DataSource $dataSource, ?User $actor, SyncRun $run, $started, Throwable $exception): SyncRun
    {
        $completed = now();
        $errorCode = $this->errorCodeFromException($exception);
        $unavailable = $errorCode === ConnectorUnavailableException::CODE;
        $message = $exception->getMessage() ?: 'Provider sync failed.';

        $run->forceFill([
            'status' => SyncStatus::Failed,
            'completed_at' => $completed,
            'duration_ms' => max(1, $completed->diffInMilliseconds($started)),
            'items_failed' => 1,
            'error_code' => $errorCode,
            'error_summary' => $message,
        ])->save();

        $connection->forceFill([
            'status' => $unavailable ? ConnectionStatus::NeedsAttention : ConnectionStatus::Error,
            'health_status' => $unavailable ? ConnectionHealth::NeedsAttention : ConnectionHealth::Error,
            'last_error_at' => $completed,
            'last_error_code' => $errorCode,
            'last_error_message' => $message,
        ])->save();

        if (! $unavailable) {
            $this->circuitBreaker->recordFailure($connection, $errorCode);
        }
        $this->audit->record('sync.failed', $connection, $actor, 'failed', $message, [
            'error_code' => $errorCode,
            'exception' => $exception::class,
        ], $dataSource, $run, 'error');

        return $run;
    }

    private function errorCodeFromException(Throwable $exception): string
    {
        if ($exception instanceof ConnectorRequestException) {
            return $exception->errorCode;
        }

        $code = $exception->getCode();

        if (is_int($code) && $code >= 400 && $code <= 599) {
            return 'HTTP_'.$code;
        }

        return 'PROVIDER_UNAVAILABLE';
    }

    private function recordProviderRateLimit(Connection $connection, array $result)
    {
        $headers = $result['rate_limit_headers'] ?? $result['provider_headers'] ?? $result['headers'] ?? [];

        if (! is_array($headers) || $headers === []) {
            return null;
        }

        return $this->rateLimits->record($connection, $headers, (string) ($result['rate_limit_bucket'] ?? 'default'));
    }
}
