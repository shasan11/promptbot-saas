<?php

namespace App\Services\Inbox;

use App\Enums\AI\CustomerIntent;
use App\Enums\AI\KnowledgePolicy;
use App\Models\Inbox\Conversation;
use App\Models\Inbox\Message;
use App\Services\AI\Response\ResponseResult;
use App\Services\Channels\Data\OutboundMessage;
use App\Services\Channels\OutboundDeliveryService;
use Illuminate\Support\Facades\DB;

/**
 * Delivers a bot reply that is not backed by an AI `Suggestion`.
 *
 * Three kinds of reply are: a deterministic smalltalk answer, a knowledge
 * answer from the widget engine, and a fallback when generation produced
 * nothing usable. None of them has a Suggestion row, so none of them can go
 * through `AutonomousReplyService::send()`, which is built around one.
 *
 * Before this existed the widget engine inserted messages directly and never
 * touched the channel adapter, so a knowledge answer on a channel that needs
 * outbound transport (email, WhatsApp, SMS) was written to the database and
 * never actually sent. Web chat happened to work only because its adapter is
 * a no-op — the visitor polls for messages rather than being pushed them.
 *
 * Routing every reply through the adapter fixes that without special-casing:
 * `WebChatChannelAdapter::send()` returns success without doing anything,
 * which is exactly right for a polled channel.
 */
class ConversationReplyPoster
{
    public function __construct(private readonly OutboundDeliveryService $deliveries) {}

    /**
     * Posts the result's customer-facing text and returns the stored message.
     *
     * Returns null when there was nothing to send, or when the channel refused
     * delivery — the caller treats both as an unanswered message.
     *
     * @param  int|null  $replyingToMessageId  The inbound message this answers.
     *                                         Stored on the outbound message so
     *                                         `GenerateConversationReplyJob` can
     *                                         tell "this question was already
     *                                         answered" from "some later reply
     *                                         exists" — the distinction that
     *                                         keeps a fast follow-up from being
     *                                         mistaken for one already handled.
     */
    public function post(
        Conversation $conversation,
        ResponseResult $result,
        ?CustomerIntent $intent = null,
        ?KnowledgePolicy $policy = null,
        ?int $replyingToMessageId = null,
    ): ?Message {
        $body = trim($result->text);

        if ($body === '') {
            return null;
        }

        $conversation->loadMissing(['channel']);
        $channel = $conversation->channel;

        if (! $channel) {
            return null;
        }

        $message = DB::transaction(function () use ($conversation, $body, $result, $intent, $policy, $replyingToMessageId): ?Message {
            // Locked and re-checked for the same reason the Agent path locks:
            // two workers answering the same conversation must not both post.
            // The guard is that a human (or another bot reply) may have spoken
            // since this generation started, in which case this answer is
            // stale and posting it would talk over them.
            $locked = Conversation::query()->lockForUpdate()->find($conversation->id);

            if (! $locked || $locked->messages()->latest('id')->value('direction') !== 'inbound') {
                return null;
            }

            $message = $locked->messages()->create([
                'sender_type' => 'ai',
                'sender_id' => null,
                'sender_name' => 'AI Assistant',
                'direction' => 'outbound',
                'message_type' => $locked->channel?->type === 'email' ? 'email' : 'text',
                'body' => $body,
                'status' => 'pending',
                'sent_at' => now(),
                'metadata' => $result->toMetadata($intent, $policy)
                    + array_filter(['replying_to_message_id' => $replyingToMessageId]),
            ]);

            $locked->update([
                'last_message_at' => now(),
                'message_count' => DB::raw('message_count + 1'),
                'first_response_at' => $locked->first_response_at ?? now(),
            ]);

            return $message;
        });

        if (! $message) {
            return null;
        }

        return $this->deliver($conversation, $message);
    }

    /**
     * Hands the stored message to the channel adapter.
     *
     * A delivery failure marks the message failed rather than deleting it: the
     * workspace needs to see that the bot tried and the transport broke, which
     * is a different problem from the bot having nothing to say.
     */
    private function deliver(Conversation $conversation, Message $message): ?Message
    {
        $channel = $conversation->channel;
        $recipient = (string) $conversation->recipientAddress();

        // Web chat has no address — the visitor polls. Any channel that does
        // need one and lacks it cannot be delivered to at all.
        if ($channel->type !== 'web_chat' && $recipient === '') {
            $message->update(['status' => 'failed', 'failed_at' => now(), 'failure_reason' => 'No recipient address for this conversation.']);

            return null;
        }

        // OutboundDeliveryService, not the adapter directly: this is the same
        // send it always was, now recorded as an OutboundDelivery so a crash
        // mid-send or a transient failure is recoverable by
        // `messages:recover-pending` instead of silently stuck.
        $result = $this->deliveries->send($message, $channel, new OutboundMessage(
            $recipient,
            $conversation->subject ?: 'Support conversation',
            $message->body,
            headers: ['X-PromptBot-Conversation' => $conversation->public_uuid],
        ));

        if (! $result->successful) {
            // A retryable failure keeps the message visibly pending rather
            // than failed — recovery will resolve it without a human having
            // to notice and manually resend.
            $message->update($result->retryable
                ? ['status' => 'pending', 'failure_reason' => $result->error]
                : ['status' => 'failed', 'failed_at' => now(), 'failure_reason' => $result->error]);

            return null;
        }

        $message->update([
            'status' => 'delivered',
            'delivered_at' => now(),
            'channel_message_id' => $result->providerMessageId,
        ]);

        return $message;
    }
}
