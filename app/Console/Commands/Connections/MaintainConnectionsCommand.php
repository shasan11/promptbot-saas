<?php

namespace App\Console\Commands\Connections;

use App\Enums\TenantStatus;
use App\Models\Tenant;
use App\Services\Connections\ConnectionRetentionService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Throwable;

class MaintainConnectionsCommand extends Command
{
    protected $signature = 'connections:maintain {--tenant=*}';

    protected $description = 'Apply Connections module retention policies for active tenants.';

    public function handle(): int
    {
        $tenantIds = $this->option('tenant');
        $totals = [];

        Tenant::query()
            ->where('status', TenantStatus::Active)
            ->when($tenantIds, fn ($query) => $query->whereIn('id', $tenantIds))
            ->each(function (Tenant $tenant) use (&$totals): void {
                try {
                    tenancy()->initialize($tenant);
                    $counts = app(ConnectionRetentionService::class)->prune();

                    foreach ($counts as $key => $count) {
                        $totals[$key] = ($totals[$key] ?? 0) + $count;
                    }

                    Cache::forever('connections:maintain:last_ran_at', now()->toIso8601String());
                } catch (Throwable $exception) {
                    report($exception);
                    $this->error("{$tenant->id}: {$exception->getMessage()}");
                } finally {
                    if (tenancy()->initialized) {
                        tenancy()->end();
                    }
                }
            });

        if ($totals === []) {
            $this->info('No active tenant connection data required maintenance.');
        } else {
            $this->info('Connection maintenance: '.collect($totals)->map(fn ($count, $key) => "{$key}={$count}")->implode(', '));
        }

        return self::SUCCESS;
    }
}
