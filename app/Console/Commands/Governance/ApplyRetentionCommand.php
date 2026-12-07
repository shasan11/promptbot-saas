<?php

namespace App\Console\Commands\Governance;

use App\Enums\TenantStatus;
use App\Models\Tenant;
use App\Services\Governance\DataRetentionService;
use App\Services\Governance\PrivacyRequestService;
use Illuminate\Console\Command;
use Throwable;

/**
 * Applies each active workspace's data retention policies, and deletes
 * privacy export bundles past their expiry.
 */
class ApplyRetentionCommand extends Command
{
    protected $signature = 'governance:apply-retention {--tenant=* : Only these workspaces} {--dry-run : Count what would change without changing it}';

    protected $description = 'Apply workspace data retention policies.';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $tenantIds = $this->option('tenant');

        Tenant::query()
            ->where('status', TenantStatus::Active)
            ->when($tenantIds, fn ($query) => $query->whereIn('id', $tenantIds))
            ->each(function (Tenant $tenant) use ($dryRun): void {
                try {
                    tenancy()->initialize($tenant);
                    $results = app(DataRetentionService::class)->apply($dryRun);
                    $exports = $dryRun ? 0 : app(PrivacyRequestService::class)->purgeExpiredExports();

                    $summary = collect($results)->map(fn ($result, $resource) => "{$resource} {$result['action']}={$result['affected']}")->implode(', ');
                    $this->line("{$tenant->id}: ".($summary ?: 'no active policies').($exports ? ", {$exports} expired exports removed" : ''));
                } catch (Throwable $exception) {
                    report($exception);
                    $this->error("{$tenant->id}: {$exception->getMessage()}");
                } finally {
                    if (tenancy()->initialized) {
                        tenancy()->end();
                    }
                }
            });

        return self::SUCCESS;
    }
}
