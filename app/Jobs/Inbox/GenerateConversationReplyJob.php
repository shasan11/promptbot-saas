<?php

namespace App\Jobs\Inbox;

use App\Jobs\Concerns\TenantAware;
use App\Models\Inbox\Conversation;
use App\Models\Inbox\Message;
use App\Services\Inbox\ConversationReplyOrchestrator;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;

/**
 * Runs the reply decision off the request thread.
 *
 * Retrieval plus an LLM call previously happened inside the visitor's own
 * POST to /widget/api/{key}/messages, which held a PHP-FPM worker for the
 * full generation time and delayed the visitor seeing their *own* message.
 * The message is durably stored before this is dispatched, so a failure here
 * costs an AI reply, never the customer's question.
 *
 * ## The dropped follow-up bug
 *
 * This job used to implement `ShouldBeUnique` with `uniqueId()` keyed on the
 * conversation. That prevented two concurrent generations for one thread —
 * the intended goal — by *refusing to enqueue* the second job. A customer
 * typing:
 *
 *     "What is PromptBot?"
 *     "How much does it cost?"        (one second later)
 *
 * produced one queued job. The second message was silently discarded at
 * dispatch time: `ShouldBeUnique` is not a delay, it is a drop. The customer
 * watched their second question go unanswered forever, and nothing anywhere
 * recorded that it had happened.
 *
 * The fix separates the two concerns that `ShouldBeUnique` was conflating:
 *
 *   - *Identity* is now per inbound message. Every customer message gets its
 *     own job, so nothing is ever dropped at dispatch.
 *   - *Serialisation* is handled by `WithoutOverlapping` keyed on the
 *     conversation, which makes a job that cannot acquire the lock wait and
 *     retry rather than disappear.
 *
 * Message 101 and 102 both enqueue; 101 takes the conversation lock and runs;
 * 102 is released back to the queue until the lock frees, then runs against
 * the transcript 101 left behind — which is what makes the follow-up answer
 * aware of the first answer.
 *
 * The message id, not the body, is what gets serialised. Loading the row
 * fresh inside `handle()` means the job sees the message as it exists when it
 * runs, and lets it check whether the message still needs a reply at all.
 */
class GenerateConversationReplyJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, TenantAware;

    /**
     * Bounded by time, not by attempt count — and that distinction is load
     * bearing.
     *
     * `WithoutOverlapping` releases a blocked job back onto the queue, and a
     * release *increments the attempt counter*. With `$tries = 2`, a follow-up
     * waiting behind a 40-second generation would be released roughly every
     * ten seconds, exhaust both attempts within a third of that, and be failed
     * and discarded by the worker — silently, because a discarded job never
     * posts anything. That is a second, subtler way for a customer message to
     * receive no reply, and it looks exactly like the `ShouldBeUnique` bug it
     * replaced.
     *
     * `retryUntil()` takes precedence over `$tries` entirely in
     * `Worker::markJobAsFailedIfAlreadyExceedsMaxAttempts()`, so waiting for a
     * lock costs nothing. Ten minutes comfortably covers a queue of several
     * generations on one conversation while still guaranteeing the job cannot
     * loop forever.
     */
    public int $tries = 0;

    public int $timeout = 180;

    public function retryUntil(): \DateTimeInterface
    {
        return now()->addMinutes(10);
    }

    public function __construct(
        private readonly int $conversationId,
        private readonly int $messageId,
    ) {
        $this->captureTenant();
        $this->onQueue(config('ai.queues.high'));
    }

    /**
     * One generation per conversation at a time.
     *
     * `releaseAfter` is what makes this a queue rather than a filter: a job
     * that finds the lock held goes back on the queue and tries again, so the
     * second message in a burst is delayed, never dropped.
     *
     * `expireAfter` exceeds `$timeout` so a worker killed mid-generation
     * cannot leave the conversation locked forever — the lock outlives the
     * longest legitimate run and then releases itself.
     *
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [
            (new WithoutOverlapping($this->lockKey()))
                ->releaseAfter(10)
                ->expireAfter($this->timeout + 60),
        ];
    }

    public function handle(ConversationReplyOrchestrator $orchestrator): void
    {
        $conversation = Conversation::query()
            ->with(['channel.webChatWidget', 'channel.botProfile', 'contact'])
            ->find($this->conversationId);

        if (! $conversation) {
            return;
        }

        $message = Message::query()
            ->where('conversation_id', $conversation->id)
            ->whereKey($this->messageId)
            ->first();

        // The message was deleted, or belongs to another conversation.
        if (! $message || $message->direction !== 'inbound') {
            return;
        }

        // Coalescing. When a customer sends two questions in a row before
        // either is answered, the *later* job is the one that replies, and it
        // replies with both questions visible in the transcript. Answering
        // each separately would produce two replies talking past each other.
        //
        // The earlier message is not discarded: it is still in the transcript
        // the later job answers from, which is the handling it needs.
        $supersededByNewerQuestion = $conversation->messages()
            ->where('id', '>', $message->id)
            ->where('direction', 'inbound')
            ->exists();

        if ($supersededByNewerQuestion) {
            return;
        }

        // Idempotency. Checked against *which message a reply answered*
        // rather than "is there any outbound message after this one", because
        // those differ in exactly the case this job exists to fix: a
        // follow-up sent while the previous answer is still generating gets a
        // lower id than that answer, so a positional check would see the
        // earlier question's reply and wrongly conclude the follow-up had
        // been handled.
        $alreadyAnswered = $conversation->messages()
            ->where('direction', 'outbound')
            ->where('metadata->replying_to_message_id', $message->id)
            ->exists();

        if ($alreadyAnswered) {
            return;
        }

        // A human replying takes the conversation over; the control-state gate
        // in the orchestrator refuses generation for such threads anyway, and
        // this avoids paying for a generation that will be discarded.
        $humanReplied = $conversation->messages()
            ->where('id', '>', $message->id)
            ->where('direction', 'outbound')
            ->where('sender_type', 'user')
            ->exists();

        if ($humanReplied) {
            return;
        }

        $orchestrator->handleInbound($conversation, (string) $message->body, $message->id);
    }

    private function lockKey(): string
    {
        return ($this->tenantId ?? 'central').':reply:'.$this->conversationId;
    }
}
