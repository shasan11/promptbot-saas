<?php

namespace App\Console\Commands;

use App\Enums\AI\ProviderStatus;
use App\Enums\Inbox\OutboundDeliveryStatus;
use App\Enums\Knowledge\ProcessingJobStatus;
use App\Enums\TenantStatus;
use App\Models\AI\ProviderConfig;
use App\Models\Channel\EmailChannelSetting;
use App\Models\Inbox\OutboundDelivery;
use App\Models\Knowledge\KnowledgeProcessingJob;
use App\Models\Tenant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * A single operator-facing answer to "is PromptBot actually working right
 * now" — central infrastructure once, then the checks that only make sense
 * per tenant. `tenant:health`/`tenants:health` already cover provisioning
 * correctness (does this tenant have a database, a domain, a subscription);
 * this covers *operational* health instead — is the machinery this session
 * built and fixed actually running, not just configured to run.
 *
 * Every value here is a count, a status, or a timestamp — never a secret,
 * never a credential, never a stack trace. This is meant to be safe to paste
 * into a support ticket.
 */
class PromptbotHealthCommand extends Command
{
    protected $signature = 'promptbot:health {--tenant=*} {--json}';

    protected $description = 'Report operational health: queue, scheduler, storage, and per-tenant AI/delivery/knowledge processing state.';

    private const STALE_DELIVERY_MINUTES = 15;

    private const STALE_KNOWLEDGE_JOB_MINUTES = 60;

    private const HEARTBEAT_STALE_MINUTES = 5;

    // email:fetch-imap runs every two minutes, so a mailbox not checked for
    // this long means the schedule has stopped or keeps skipping it.
    private const STALE_IMAP_MINUTES = 15;

    public function handle(): int
    {
        $report = [
            'central' => $this->centralChecks(),
            'tenants' => $this->tenantChecks($this->option('tenant')),
        ];

        $healthy = $this->allHealthy($report);

        if ($this->option('json')) {
            $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        } else {
            $this->renderTable($report);
        }

        return $healthy ? self::SUCCESS : self::FAILURE;
    }

    /** @return array<string, array{ok: bool, detail: mixed}> */
    private function centralChecks(): array
    {
        $checks = [];

        // Deliberately the default connection, not a hardcoded 'central':
        // `database.default` resolves to 'central' in production but to the
        // testing connection under PHPUnit, exactly like every other piece
        // of central-scoped code in this app relies on. Hardcoding the
        // literal name here would make this check fail outside of
        // production for reasons that have nothing to do with health.
        try {
            DB::connection()->getPdo();
            $checks['central_database'] = ['ok' => true, 'detail' => 'connected'];
        } catch (Throwable) {
            $checks['central_database'] = ['ok' => false, 'detail' => 'unreachable'];
        }

        try {
            $failed = DB::connection()->table('failed_jobs')->count();
            $pending = DB::connection()->table('jobs')->count();
            // A large pending count is not itself unhealthy — it is exactly
            // what a legitimate traffic spike looks like — so this only
            // fails on the database being unreachable, and reports the
            // numbers for a human to judge.
            $checks['queue'] = ['ok' => true, 'detail' => "failed={$failed} pending={$pending}"];
        } catch (Throwable) {
            $checks['queue'] = ['ok' => false, 'detail' => 'jobs/failed_jobs tables unreachable on the central connection'];
        }

        $heartbeat = Cache::get('promptbot:scheduler:heartbeat');
        $schedulerOk = $heartbeat && now()->diffInMinutes($heartbeat) <= self::HEARTBEAT_STALE_MINUTES;
        $checks['scheduler'] = ['ok' => (bool) $schedulerOk, 'detail' => $heartbeat ? "last heartbeat {$heartbeat}" : 'no heartbeat recorded yet — has schedule:run ever executed?'];

        try {
            $probe = 'promptbot-health-'.bin2hex(random_bytes(6));
            Storage::disk(config('filesystems.default'))->put($probe, 'ok');
            $readBack = Storage::disk(config('filesystems.default'))->get($probe) === 'ok';
            Storage::disk(config('filesystems.default'))->delete($probe);
            $checks['storage'] = ['ok' => $readBack, 'detail' => config('filesystems.default').' disk is writable'];
        } catch (Throwable) {
            $checks['storage'] = ['ok' => false, 'detail' => config('filesystems.default').' disk is not writable'];
        }

        $checks['mail'] = ['ok' => true, 'detail' => 'configured mailer: '.config('mail.default')];

        return $checks;
    }

    /**
     * @param  array<int, string>  $tenantIds
     * @return array<string, array<string, array{ok: bool, detail: mixed}>>
     */
    private function tenantChecks(array $tenantIds): array
    {
        $report = [];

        Tenant::query()->where('status', TenantStatus::Active)
            ->when($tenantIds, fn ($query) => $query->whereIn('id', $tenantIds))
            ->each(function (Tenant $tenant) use (&$report): void {
                // One tenant whose database no longer matches its central
                // record (dropped by hand, a failed migration, mid-deprovision)
                // must not take down reporting for every tenant after it in
                // the loop — that failure mode is exactly what a health check
                // exists to surface, not to be brought down by.
                //
                // Stancl's own existence pre-check in DatabaseTenancyBootstrapper
                // only runs `if (app()->environment('local'))`, so initialize()
                // itself does not throw for a missing database outside local
                // dev — the failure only actually surfaces once a query runs
                // against it. The whole check sequence is wrapped here, not
                // just initialize(), so that is caught regardless of which
                // individual check trips it first.
                try {
                    tenancy()->initialize($tenant);
                    $report[$tenant->id] = [
                        'database' => $this->tenantDatabaseCheck(),
                        'ai_maintenance' => $this->aiMaintenanceCheck(),
                        'ai_provider_circuits' => $this->providerCircuitCheck(),
                        'outbound_deliveries' => $this->staleDeliveryCheck(),
                        'knowledge_processing' => $this->staleKnowledgeJobCheck(),
                        'imap_mailboxes' => $this->imapCheck(),
                    ];
                } catch (Throwable) {
                    $report[$tenant->id] = ['database' => ['ok' => false, 'detail' => 'unreachable — database missing or misconfigured']];
                } finally {
                    if (tenancy()->initialized) {
                        tenancy()->end();
                    }
                }
            });

        return $report;
    }

    /** @return array{ok: bool, detail: mixed} */
    private function tenantDatabaseCheck(): array
    {
        try {
            DB::connection('tenant')->getPdo();

            return ['ok' => true, 'detail' => 'connected'];
        } catch (Throwable) {
            return ['ok' => false, 'detail' => 'unreachable'];
        }
    }

    /** @return array{ok: bool, detail: mixed} */
    private function aiMaintenanceCheck(): array
    {
        $lastRan = Cache::get('ai:maintain:last_ran_at');

        // A tenant that has never enabled AI has nothing for ai:maintain to
        // clean up, so "never ran" is expected here, not a failure — this
        // check only turns unhealthy once a heartbeat exists and has gone
        // stale, meaning maintenance *was* running and stopped.
        if (! $lastRan) {
            return ['ok' => true, 'detail' => 'no heartbeat yet (expected if AI has never been used on this workspace)'];
        }

        $fresh = now()->diffInHours($lastRan) < 25;

        return ['ok' => $fresh, 'detail' => "last ran {$lastRan}"];
    }

    /** @return array{ok: bool, detail: mixed} */
    private function providerCircuitCheck(): array
    {
        $open = ProviderConfig::query()->where('circuit_open_until', '>', now())->count();
        $unhealthy = ProviderConfig::query()->where('status', ProviderStatus::Unavailable)->orWhere('status', ProviderStatus::AuthenticationFailed)->count();

        return ['ok' => $open === 0, 'detail' => "circuits_open={$open} unhealthy={$unhealthy}"];
    }

    /** @return array{ok: bool, detail: mixed} */
    private function staleDeliveryCheck(): array
    {
        $stuck = OutboundDelivery::query()
            ->where('status', OutboundDeliveryStatus::Processing)
            ->where('started_at', '<=', now()->subMinutes(self::STALE_DELIVERY_MINUTES))
            ->count();

        // Not a hard failure on its own: messages:recover-pending resolves
        // these on its own schedule. Flagged so an operator can tell "the
        // recovery command has stopped running" from "everything is fine".
        return ['ok' => $stuck === 0, 'detail' => "stuck_processing={$stuck} (recoverable via messages:recover-pending)"];
    }

    /** @return array{ok: bool, detail: mixed} */
    private function staleKnowledgeJobCheck(): array
    {
        $stuck = KnowledgeProcessingJob::query()
            ->whereIn('status', [ProcessingJobStatus::Running, ProcessingJobStatus::Retrying])
            ->where('started_at', '<=', now()->subMinutes(self::STALE_KNOWLEDGE_JOB_MINUTES))
            ->count();

        return ['ok' => $stuck === 0, 'detail' => "stuck={$stuck} (recoverable via knowledge:release-stale-jobs)"];
    }

    /**
     * Active IMAP email channels whose last mailbox check failed, or that
     * have not been checked recently. Only counts and channel names are
     * reported: the stored error can name hosts and usernames, so it stays
     * on the channel page, where workspace admins can see it.
     *
     * @return array{ok: bool, detail: mixed}
     */
    private function imapCheck(): array
    {
        $settings = EmailChannelSetting::query()
            ->where('incoming_provider', 'imap')
            ->whereHas('channel', fn ($query) => $query->where('type', 'email')->where('status', 'active'))
            ->with('channel:id,name')
            ->get();

        if ($settings->isEmpty()) {
            return ['ok' => true, 'detail' => 'no active IMAP channels'];
        }

        $failing = $settings->filter(fn (EmailChannelSetting $row) => filled($row->imap_last_error));
        $stale = $settings->filter(fn (EmailChannelSetting $row) => blank($row->imap_last_error)
            && (! $row->imap_last_synced_at || $row->imap_last_synced_at->lte(now()->subMinutes(self::STALE_IMAP_MINUTES))));

        $detail = "channels={$settings->count()} failing={$failing->count()} not_checked_recently={$stale->count()}";

        if ($failing->isNotEmpty()) {
            $detail .= ' (failing: '.$failing->map(fn (EmailChannelSetting $row) => $row->channel?->name)->filter()->implode(', ').'; the error is shown on the channel page)';
        }

        return ['ok' => $failing->isEmpty() && $stale->isEmpty(), 'detail' => $detail];
    }

    /** @param  array<string, mixed>  $report */
    private function allHealthy(array $report): bool
    {
        $flatten = fn (array $checks) => collect($checks)->every(fn ($check) => $check['ok'] ?? true);

        if (! $flatten($report['central'])) {
            return false;
        }

        foreach ($report['tenants'] as $tenantChecks) {
            if (! $flatten($tenantChecks)) {
                return false;
            }
        }

        return true;
    }

    /** @param  array<string, mixed>  $report */
    private function renderTable(array $report): void
    {
        $this->info('Central');
        $this->table(['Check', 'OK', 'Detail'], collect($report['central'])->map(fn ($check, $name) => [$name, $check['ok'] ? 'yes' : 'NO', $check['detail']])->values());

        foreach ($report['tenants'] as $tenantId => $checks) {
            $this->info("Tenant: {$tenantId}");
            $this->table(['Check', 'OK', 'Detail'], collect($checks)->map(fn ($check, $name) => [$name, $check['ok'] ? 'yes' : 'NO', $check['detail']])->values());
        }
    }
}
