<?php

namespace App\Console\Commands\Reporting;

use App\Enums\Tenant\UserStatus;
use App\Enums\TenantStatus;
use App\Mail\SavedReportMail;
use App\Models\Reporting\SavedReport;
use App\Models\Tenant;
use App\Services\Reporting\ConversationReportCsv;
use App\Services\Tenant\TenantAuditLogService;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

class SendSavedReportsCommand extends Command
{
    protected $signature = 'reports:send-saved {--tenant=* : Only these workspaces}';

    protected $description = 'Email due daily and weekly CSV reports.';

    public function handle(ConversationReportCsv $csv): int
    {
        $failed = false;
        Tenant::where('status', TenantStatus::Active)
            ->when($this->option('tenant'), fn ($query, $ids) => $query->whereIn('id', $ids))
            ->each(function (Tenant $tenant) use ($csv, &$failed): void {
                try {
                    tenancy()->initialize($tenant);
                    $today = CarbonImmutable::now($csv->timezone());
                    SavedReport::with('creator')->where('report_type', 'conversations')
                        ->whereIn('schedule', ['daily', 'weekly'])->eachById(function (SavedReport $report) use ($csv, $today, &$failed): void {
                            try {
                                $this->sendDue($report, $today, $csv);
                            } catch (Throwable $e) {
                                $failed = true;
                                Log::warning('Could not prepare saved report.', ['report' => $report->public_uuid, 'error' => $e::class]);
                            }
                        });
                } catch (Throwable $e) {
                    $failed = true;
                    report($e);
                } finally {
                    if (tenancy()->initialized) {
                        tenancy()->end();
                    }
                }
            });

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    private function sendDue(SavedReport $report, CarbonImmutable $today, ConversationReportCsv $csv): void
    {
        $owner = $report->creator;
        if ($owner?->status !== UserStatus::Active || ! $owner->can('reports.export') || ! $owner->can('reports.view')) {
            return;
        }
        $period = $report->schedule === 'weekly' ? $today->startOfWeek(CarbonInterface::MONDAY) : $today->startOfDay();
        if ($today->lt($period->setHour(8))) {
            return;
        }

        $body = null;
        $added = 0;
        $filename = (Str::slug($report->name) ?: 'saved-report').'-'.$period->toDateString().'.csv';
        $columns = $report->columns ?: array_keys(ConversationReportCsv::COLUMNS);
        foreach ($report->recipients ?? [] as $recipient) {
            $identity = [
                'saved_report_id' => $report->id, 'period' => $period->toDateString(),
                'recipient_hash' => hash_hmac('sha256', strtolower($recipient), config('app.key')),
            ];
            $table = DB::table('saved_report_deliveries');
            $table->insertOrIgnore($identity + ['created_at' => now(), 'updated_at' => now()]);
            $delivery = $table->where($identity)->whereNull('sent_at')->where('attempts', '<', 4)
                ->where(fn ($query) => $query->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now()));
            if (! (clone $delivery)->exists()) {
                continue;
            }
            $body ??= $csv->generate($report->filters ?? [], $columns, $today);
            if (! $delivery->update(['next_attempt_at' => now()->addMinutes(15), 'attempts' => DB::raw('attempts + 1'), 'updated_at' => now()])) {
                continue;
            }

            try {
                Mail::to($recipient)->send(new SavedReportMail($report->name, $body, $filename));
            } catch (Throwable $e) {
                Log::warning('Saved report email failed.', ['report' => $report->public_uuid, 'error' => $e::class]);

                continue;
            }
            DB::table('saved_report_deliveries')->where($identity)->update(['sent_at' => now(), 'next_attempt_at' => null, 'updated_at' => now()]);
            $added++;
        }

        if ($added) {
            app(TenantAuditLogService::class)->record('saved_report.sent', description: 'Scheduled report emailed.',
                subject: $report, subjectLabel: $report->public_uuid, metadata: ['period' => $period->toDateString(), 'recipients' => $added]);
        }
    }
}
