<?php

namespace App\Console\Commands\Connections;

use App\Enums\TenantStatus;
use App\Models\Tenant;
use App\Services\Connections\DataSourceScheduleService;
use Illuminate\Console\Command;
use Throwable;

/**
 * Queues the automatic syncs that are due in every active workspace. Runs
 * every five minutes; see DataSourceScheduleService.
 */
class RunDueSyncsCommand extends Command
{
    protected $signature = 'connections:run-due-syncs {--tenant=*}';

    protected $description = 'Queue scheduled data source syncs that are due.';

    public function handle(): int
    {
        $tenantIds = $this->option('tenant');
        $queued = 0;

        Tenant::query()
            ->where('status', TenantStatus::Active)
            ->when($tenantIds, fn ($query) => $query->whereIn('id', $tenantIds))
            ->each(function (Tenant $tenant) use (&$queued): void {
                try {
                    tenancy()->initialize($tenant);
                    $queued += app(DataSourceScheduleService::class)->dispatchDue();
                } catch (Throwable $exception) {
                    // One broken workspace must not stop the others' syncs.
                    report($exception);
                    $this->error("{$tenant->id}: {$exception->getMessage()}");
                } finally {
                    if (tenancy()->initialized) {
                        tenancy()->end();
                    }
                }
            });

        $this->info("Queued {$queued} scheduled sync(s).");

        return self::SUCCESS;
    }
}
