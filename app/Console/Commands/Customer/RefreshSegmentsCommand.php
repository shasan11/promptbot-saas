<?php

namespace App\Console\Commands\Customer;

use App\Enums\TenantStatus;
use App\Models\Tenant;
use App\Services\Customer\SegmentEvaluator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class RefreshSegmentsCommand extends Command
{
    protected $signature = 'customers:refresh-segments {--tenant=* : Only these workspaces}';

    protected $description = 'Refresh the cached contact counts for customer segments.';

    public function handle(SegmentEvaluator $segments): int
    {
        $ids = $this->option('tenant');
        $failed = false;
        Tenant::query()->where('status', TenantStatus::Active)
            ->when($ids, fn ($query) => $query->whereIn('id', $ids))
            ->each(function (Tenant $tenant) use ($segments, &$failed): void {
                try {
                    tenancy()->initialize($tenant);
                    DB::table('contact_segments')->select('id')->eachById(function ($segment) use ($segments): void {
                        DB::transaction(function () use ($segment, $segments): void {
                            $record = DB::table('contact_segments')->where('id', $segment->id);
                            $conditions = (clone $record)->lockForUpdate()->value('conditions');
                            if ($conditions !== null) {
                                $record->update(['cached_count' => $segments->query(json_decode($conditions, true) ?? [])->count()]);
                            }
                        });
                    });
                } catch (Throwable $exception) {
                    $failed = true;
                    report($exception);
                    $this->error("Could not refresh segments for {$tenant->id}.");
                } finally {
                    if (tenancy()->initialized) {
                        tenancy()->end();
                    }
                }
            });

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
