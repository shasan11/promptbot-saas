<?php

namespace App\Services\Connections;

use App\Enums\Connections\ConnectionStatus;
use App\Jobs\Connections\RunConnectionSyncJob;
use App\Models\Connections\DataSource;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Automatic sync schedules for data sources.
 *
 * A new data source with no schedule gets the workspace "Default sync
 * interval" setting. `connections:run-due-syncs` then queues a sync for each
 * data source whose `next_sync_at` has passed, moving `next_sync_at` forward
 * first so a slow queue never starts the same sync twice.
 */
class DataSourceScheduleService
{
    /** Minutes between automatic syncs. Other values (manual, webhook_based) never run on a timer. */
    public const INTERVALS = [
        'hourly' => 60,
        'every_6_hours' => 360,
        'every_12_hours' => 720,
        'daily' => 1440,
        'weekly' => 10080,
    ];

    /** Connections in these states are skipped: a sync could not succeed, or nobody wants one. */
    private const SKIPPED_CONNECTION_STATUSES = [
        ConnectionStatus::Draft,
        ConnectionStatus::Disabled,
        ConnectionStatus::AuthenticationRequired,
        ConnectionStatus::Disconnected,
        ConnectionStatus::Archived,
    ];

    public function __construct(private readonly ConnectionSettingsService $settings) {}

    public function nextRunAt(?string $schedule, ?CarbonInterface $from = null): ?Carbon
    {
        $minutes = self::INTERVALS[$schedule] ?? null;

        return $minutes ? Carbon::instance($from ?? now())->addMinutes($minutes) : null;
    }

    /**
     * Called when a data source is created or its schedule changes.
     */
    public function applyDefaults(DataSource $dataSource): void
    {
        if (blank($dataSource->sync_schedule) && tenancy()->initialized) {
            $dataSource->sync_schedule = (string) $this->settings->value('default_sync_interval');
        }

        if ($dataSource->isDirty('sync_schedule') && ! $dataSource->isDirty('next_sync_at')) {
            $dataSource->next_sync_at = $this->nextRunAt($dataSource->sync_schedule);
        }
    }

    /**
     * Queues a sync for every due data source in the current workspace.
     *
     * @return int The number of syncs queued.
     */
    public function dispatchDue(): int
    {
        $queued = 0;

        DataSource::query()
            ->where('status', 'active')
            ->whereIn('sync_schedule', array_keys(self::INTERVALS))
            ->whereNotNull('next_sync_at')
            ->where('next_sync_at', '<=', now())
            ->with('connection:id,status')
            ->chunkById(100, function ($dataSources) use (&$queued): void {
                foreach ($dataSources as $dataSource) {
                    $status = $dataSource->connection?->status;

                    if (! $status || in_array($status, self::SKIPPED_CONNECTION_STATUSES, true)) {
                        continue;
                    }

                    // Claim the slot before queueing, so an overlapping run cannot queue it again.
                    $claimed = DataSource::query()
                        ->whereKey($dataSource->id)
                        ->where('next_sync_at', $dataSource->next_sync_at)
                        ->update(['next_sync_at' => $this->nextRunAt($dataSource->sync_schedule)]);

                    if ($claimed === 0) {
                        continue;
                    }

                    RunConnectionSyncJob::dispatch($dataSource->connection_id, $dataSource->id, null, 'schedule');
                    $queued++;
                }
            });

        return $queued;
    }
}
