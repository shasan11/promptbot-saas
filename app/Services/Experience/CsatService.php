<?php

namespace App\Services\Experience;

use App\Jobs\Experience\SendCsatSurveyJob;
use App\Models\Channel\Channel;
use App\Models\Inbox\Conversation;
use App\Models\Ticket\Ticket;
use App\Services\Channels\Data\OutboundMessage;
use App\Services\Channels\OutboundDeliveryService;
use App\Services\Tenant\TenantAuditLogService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;

class CsatService
{
    public function sendFor(Conversation|Ticket $resource): void
    {
        if (! tenancy()->initialized || ! ($channel = $this->channel($resource))) {
            return;
        }

        $type = $resource instanceof Conversation ? 'conversation' : 'ticket';
        if ($this->invited($type, $resource->public_uuid)) {
            return;
        }

        $survey = DB::table('csat_surveys')->where('active', true)->where('resource_type', $type)
            ->orderBy('id')->get()->first(fn ($survey) => $this->enabled($survey, $channel));
        if ($survey) {
            $scheme = app()->runningInConsole() && ! request()->route()
                ? (parse_url(config('app.url'), PHP_URL_SCHEME) ?: 'https')
                : request()->getScheme();
            SendCsatSurveyJob::dispatch($type, $resource->public_uuid, $survey->public_uuid, $scheme)
                ->delay(now()->addMinutes($survey->delay_minutes))->afterCommit();
        }
    }

    public function deliver(string $type, string $uuid, string $surveyUuid, string $scheme): void
    {
        $deliveries = app(OutboundDeliveryService::class);
        $delivery = DB::transaction(function () use ($type, $uuid, $surveyUuid, $scheme, $deliveries) {
            $resource = $this->resource($type, $uuid, lock: true);
            if (! $resource || $this->invited($type, $uuid)) {
                return null;
            }

            $survey = DB::table('csat_surveys')->where('public_uuid', $surveyUuid)
                ->where('resource_type', $type)->where('active', true)->first();
            $channel = $this->channel($resource);
            if (! $channel || ! $survey || ! $this->enabled($survey, $channel)) {
                return null;
            }

            $conversation = $resource instanceof Conversation ? $resource : $resource->conversation;
            if ($conversation && ($conversation->channel_id !== $channel->id || $conversation->contact_id !== $resource->contact_id)) {
                $conversation = null;
            }
            $recipient = $conversation?->recipientAddress() ?? match ($channel->type) {
                'email' => $resource->contact?->email,
                'sms', 'whatsapp' => $resource->contact?->phone ?: $resource->contact?->external_id,
                'messenger', 'instagram', 'telegram' => $resource->contact?->external_id,
                default => null,
            };
            $domain = tenant()->domains()->where('verification_status', 'verified')
                ->orderByDesc('is_primary')->value('domain');
            if (! $recipient || ! $domain) {
                return null;
            }

            $url = clone URL::getFacadeRoot();
            $url->setRequest(Request::create($scheme.'://'.$domain));
            $link = $url->temporarySignedRoute('tenant.csat.show', now()->addDays(7), [
                'survey' => $survey->public_uuid,
                'resourceType' => $type,
                'resourceId' => $uuid,
            ]);
            $text = $survey->question."\n\n".$link;
            $message = $conversation?->messages()->create([
                'sender_type' => 'system', 'sender_name' => 'Support',
                'direction' => 'outbound', 'message_type' => 'text', 'body' => $text,
                'status' => 'pending', 'sent_at' => now(),
            ]);
            DB::table('csat_invitations')->insert(['resource_type' => $type, 'resource_uuid' => $uuid]);
            app(TenantAuditLogService::class)->record('csat.queued', description: 'Customer satisfaction survey queued.', subject: $resource, subjectLabel: $uuid);

            return $deliveries->enqueue($this->key($type, $resource), $channel, new OutboundMessage(
                $recipient, 'Rate your support experience', $text,
                headers: $conversation ? ['X-PromptBot-Conversation' => $conversation->public_uuid] : [],
            ), $message);
        });

        if ($delivery) {
            $result = $deliveries->retry($delivery);
            $delivery->message?->update(match (true) {
                $result->successful => ['status' => 'delivered', 'delivered_at' => now(), 'channel_message_id' => $result->providerMessageId],
                $result->retryable => ['status' => 'pending', 'failure_reason' => $result->error],
                default => ['status' => 'failed', 'failed_at' => now(), 'failure_reason' => $result->error],
            });
        }
    }

    public function resource(string $type, string $identifier, bool $lock = false): Conversation|Ticket|null
    {
        $query = match ($type) {
            'conversation' => Conversation::query(),
            'ticket' => Ticket::query(),
            default => null,
        };

        return $query?->when($lock, fn ($query) => $query->lockForUpdate())
            ->where(ctype_digit($identifier) ? 'id' : 'public_uuid', $identifier)->first();
    }

    private function channel(Conversation|Ticket $resource): ?Channel
    {
        $channel = $resource->channel()->first() ?? ($resource instanceof Ticket && ! $resource->channel_id
            ? $resource->conversation?->channel
            : null);

        return $channel?->status === 'active' ? $channel : null;
    }

    private function enabled(object $survey, Channel $channel): bool
    {
        return $survey->channel_uuids === null
            || in_array($channel->public_uuid, json_decode($survey->channel_uuids, true) ?? [], true);
    }

    private function key(string $type, Conversation|Ticket $resource): string
    {
        return "csat:{$type}:{$resource->public_uuid}";
    }

    private function invited(string $type, string $uuid): bool
    {
        return DB::table('csat_invitations')->where('resource_type', $type)->where('resource_uuid', $uuid)->exists();
    }
}
