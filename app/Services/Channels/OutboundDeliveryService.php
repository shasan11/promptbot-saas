<?php

namespace App\Services\Channels;

use App\Enums\Inbox\OutboundDeliveryStatus;
use App\Models\Channel\Channel;
use App\Models\Inbox\Message;
use App\Models\Inbox\OutboundDelivery;
use App\Services\Channels\Data\OutboundMessage;
use App\Services\Channels\Data\SendResult;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The one place that actually calls a channel adapter's `send()`.
 *
 * Every outbound path (human reply, autonomous AI reply, bot/deterministic
 * reply) used to call `ChannelManager::adapter()->send()` directly and update
 * its own message row inline, with nothing durable recording that the attempt
 * happened. This wraps that same call with a tracked `OutboundDelivery` row
 * so a crash mid-send, or a transient provider failure, leaves something
 * `messages:recover-pending` can find and finish — without changing what
 * each caller does with the `SendResult` it gets back, which is still exactly
 * what it was before this existed (update the message, the suggestion, fire
 * the timeline/webhook events).
 */
class OutboundDeliveryService
{
    public function __construct(private readonly ChannelManager $channels) {}

    public function enqueue(string $key, Channel $channel, OutboundMessage $payload, ?Message $message = null): OutboundDelivery
    {
        return OutboundDelivery::query()->firstOrCreate(['idempotency_key' => $key], [
            'message_id' => $message?->id,
            'channel_id' => $channel->id,
            'provider' => $channel->type,
            'status' => OutboundDeliveryStatus::Queued,
            'max_attempts' => 5,
            'payload' => $this->serialize($payload),
        ]);
    }

    /**
     * First attempt for a message that has never been sent before.
     */
    public function send(Message $message, Channel $channel, OutboundMessage $payload): SendResult
    {
        $delivery = DB::transaction(function () use ($message, $channel, $payload): OutboundDelivery {
            $delivery = OutboundDelivery::query()->lockForUpdate()->firstOrCreate(
                ['idempotency_key' => 'message:'.$message->id],
                [
                    'message_id' => $message->id,
                    'channel_id' => $channel->id,
                    'provider' => $channel->type,
                    'status' => OutboundDeliveryStatus::Queued,
                    'max_attempts' => 5,
                    'payload' => $this->serialize($payload),
                ],
            );

            // A second call for the same message — a duplicate job dispatch,
            // a retried request — must never re-arm an already-terminal
            // delivery back into Processing and call the provider again.
            return $delivery->status === OutboundDeliveryStatus::Delivered ? $delivery : $this->markProcessing($delivery);
        });

        if ($delivery->status === OutboundDeliveryStatus::Delivered) {
            return SendResult::sent($delivery->provider_message_id);
        }

        return $this->attempt($delivery, $channel);
    }

    /**
     * Re-attempts a delivery `messages:recover-pending` found stuck or due for
     * retry. Replays the exact payload captured at creation time rather than
     * re-deriving one from the current state of the conversation.
     */
    public function retry(OutboundDelivery $delivery): SendResult
    {
        if ($delivery->status === OutboundDeliveryStatus::Delivered) {
            return SendResult::sent($delivery->provider_message_id);
        }

        $channel = $delivery->channel ?? Channel::find($delivery->channel_id);

        if (! $channel) {
            $this->markFailed($delivery, 'The channel for this delivery no longer exists.', 'channel_missing');

            return SendResult::failed('The channel for this delivery no longer exists.', 'channel_missing', retryable: false);
        }

        $locked = DB::transaction(function () use ($delivery): OutboundDelivery {
            $fresh = OutboundDelivery::query()->lockForUpdate()->findOrFail($delivery->id);

            // Re-checked against the freshly locked row, not the copy the
            // caller queried with: another worker may have delivered it (or
            // it may no longer be due) in between.
            return $fresh->status === OutboundDeliveryStatus::Delivered ? $fresh : $this->markProcessing($fresh);
        });

        if ($locked->status === OutboundDeliveryStatus::Delivered) {
            return SendResult::sent($locked->provider_message_id);
        }

        return $this->attempt($locked, $channel);
    }

    private function attempt(OutboundDelivery $delivery, Channel $channel): SendResult
    {
        // Already terminal (another worker delivered it between our lock
        // window and now, or a prior run finished it) — never call the
        // provider a second time for the same message.
        if ($delivery->status === OutboundDeliveryStatus::Delivered) {
            return SendResult::sent($delivery->provider_message_id);
        }

        $payload = $this->deserialize($delivery->payload);

        // Deliberately outside any transaction: this is a network call that
        // can take seconds, and holding a database lock across it would
        // block every other query touching this delivery row for as long as
        // the provider takes to respond.
        try {
            $result = $this->channels->adapter($channel->type)->send($channel, $payload);
        } catch (Throwable $exception) {
            report($exception);
            $result = SendResult::failed('The channel adapter raised an unexpected error.', 'adapter_exception');
        }

        if ($result->successful) {
            $this->markDelivered($delivery, $result->providerMessageId);

            return $result;
        }

        if (! $result->retryable || $delivery->attempt_count >= $delivery->max_attempts) {
            $this->markFailed($delivery, $result->error ?? 'Delivery failed.', $result->errorCode);

            return $result;
        }

        $this->markRetryScheduled($delivery, $result->error ?? 'Delivery failed.', $result->errorCode);

        return $result;
    }

    private function markProcessing(OutboundDelivery $delivery): OutboundDelivery
    {
        $delivery->forceFill([
            'status' => OutboundDeliveryStatus::Processing,
            'attempt_count' => $delivery->attempt_count + 1,
            'started_at' => now(),
            'next_attempt_at' => null,
        ])->save();

        return $delivery;
    }

    private function markDelivered(OutboundDelivery $delivery, ?string $providerMessageId): void
    {
        $delivery->forceFill([
            'status' => OutboundDeliveryStatus::Delivered,
            'delivered_at' => now(),
            'provider_message_id' => $providerMessageId,
            'last_error_code' => null,
            'last_error_message_safe' => null,
        ])->save();
    }

    private function markFailed(OutboundDelivery $delivery, string $error, ?string $code): void
    {
        $delivery->forceFill([
            'status' => OutboundDeliveryStatus::Failed,
            'failed_at' => now(),
            'last_error_code' => $code,
            'last_error_message_safe' => str($error)->limit(500)->toString(),
        ])->save();
    }

    private function markRetryScheduled(OutboundDelivery $delivery, string $error, ?string $code): void
    {
        // Exponential backoff with jitter, capped at 30 minutes: attempt 1
        // waits ~1 minute, attempt 4 waits up to ~15 minutes. The cap keeps a
        // channel outage from pushing later attempts out for hours.
        $seconds = min(60 * (2 ** ($delivery->attempt_count - 1)), 1800) + random_int(0, 30);

        $delivery->forceFill([
            'status' => OutboundDeliveryStatus::RetryScheduled,
            'next_attempt_at' => now()->addSeconds($seconds),
            'last_error_code' => $code,
            'last_error_message_safe' => str($error)->limit(500)->toString(),
        ])->save();
    }

    /** @return array<string, mixed> */
    private function serialize(OutboundMessage $payload): array
    {
        return [
            'recipient' => $payload->recipient,
            'subject' => $payload->subject,
            'text' => $payload->text,
            'html' => $payload->html,
            'cc' => $payload->cc,
            'bcc' => $payload->bcc,
            'headers' => $payload->headers,
            'attachments' => $payload->attachments,
        ];
    }

    /** @param  array<string, mixed>  $payload */
    private function deserialize(array $payload): OutboundMessage
    {
        return new OutboundMessage(
            recipient: $payload['recipient'],
            subject: $payload['subject'],
            text: $payload['text'],
            html: $payload['html'] ?? null,
            cc: $payload['cc'] ?? [],
            bcc: $payload['bcc'] ?? [],
            headers: $payload['headers'] ?? [],
            attachments: $payload['attachments'] ?? [],
        );
    }
}
