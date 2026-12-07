<?php

namespace App\Console\Commands\Inbox;

use App\Enums\AI\SuggestionStatus;
use App\Enums\Inbox\OutboundDeliveryStatus;
use App\Enums\TenantStatus;
use App\Models\AI\Suggestion;
use App\Models\Inbox\OutboundDelivery;
use App\Models\Tenant;
use App\Services\Channels\OutboundDeliveryService;
use Illuminate\Console\Command;

/**
 * Finishes what a crash interrupted and retries what a transient failure
 * scheduled.
 *
 * Two situations land here: a delivery stuck in `processing` because the
 * worker died between calling the provider and recording the result (its
 * message may or may not actually have gone out — the adapter is asked
 * again, and `OutboundDeliveryService` treats an already-`delivered` row as
 * done rather than sending twice), and a `retry_scheduled` delivery whose
 * `next_attempt_at` has arrived.
 */
class RecoverPendingDeliveriesCommand extends Command
{
    protected $signature = 'messages:recover-pending {--tenant=*} {--stuck-after=15 : Minutes a "processing" delivery must be stale before it is considered crashed, not merely slow.}';

    protected $description = 'Retry outbound deliveries left in-flight by a crash, and those due for a scheduled retry.';

    public function handle(OutboundDeliveryService $deliveries): int
    {
        $ids = $this->option('tenant');
        $stuckAfter = (int) $this->option('stuck-after');
        $recovered = 0;
        $stillFailed = 0;

        Tenant::query()->where('status', TenantStatus::Active)->when($ids, fn ($query) => $query->whereIn('id', $ids))
            ->each(function (Tenant $tenant) use ($deliveries, $stuckAfter, &$recovered, &$stillFailed): void {
                tenancy()->initialize($tenant);
                try {
                    $due = OutboundDelivery::query()
                        ->where(function ($query) use ($stuckAfter) {
                            $query->where('status', OutboundDeliveryStatus::Queued)->where('created_at', '<=', now()->subMinutes($stuckAfter));
                        })
                        ->orWhere(function ($query) use ($stuckAfter) {
                            $query->where('status', OutboundDeliveryStatus::Processing)->where('started_at', '<=', now()->subMinutes($stuckAfter));
                        })
                        ->orWhere(function ($query) {
                            $query->where('status', OutboundDeliveryStatus::RetryScheduled)->where('next_attempt_at', '<=', now());
                        })
                        ->get();

                    foreach ($due as $delivery) {
                        $result = $deliveries->retry($delivery);
                        $message = $delivery->message()->first();

                        if ($message) {
                            $message->update(match (true) {
                                $result->successful => ['status' => 'sent', 'delivered_at' => now(), 'channel_message_id' => $result->providerMessageId],
                                $result->retryable => ['status' => 'pending', 'failure_reason' => $result->error],
                                default => ['status' => 'failed', 'failed_at' => now(), 'failure_reason' => $result->error],
                            });

                            // AI-authored messages carry the suggestion that
                            // produced them; bring its status in line with
                            // where the message actually ended up, matching
                            // what AutonomousReplyService does on first send.
                            $suggestionUuid = $message->metadata['ai_suggestion_uuid'] ?? null;
                            if ($suggestionUuid && ($suggestion = Suggestion::query()->where('public_uuid', $suggestionUuid)->first())) {
                                if ($result->successful) {
                                    $suggestion->forceFill(['status' => SuggestionStatus::Sent, 'sent_at' => now()])->save();
                                } elseif (! $result->retryable) {
                                    $suggestion->forceFill(['status' => SuggestionStatus::Failed])->save();
                                }
                            }
                        }

                        $result->successful ? $recovered++ : ($result->retryable ? null : $stillFailed++);
                    }
                } finally {
                    tenancy()->end();
                }
            });

        $this->info("Recovered {$recovered} delivery(ies); {$stillFailed} permanently failed.");

        return self::SUCCESS;
    }
}
