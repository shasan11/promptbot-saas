<?php

namespace Tests\Feature\Tenant\Inbox;

use App\Events\Inbox\ConversationReceived;
use App\Jobs\Inbox\GenerateConversationReplyJob;
use App\Listeners\AI\QueueConversationAnalysis;
use App\Models\Channel\Channel;
use App\Models\Channel\WebChatWidget;
use App\Models\Customer\Contact;
use App\Models\Inbox\Conversation;
use App\Models\Inbox\Message;
use App\Services\Inbox\ConversationReplyOrchestrator;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Mockery;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

/**
 * CASE 10 — a follow-up sent while the previous answer is still generating.
 *
 * The job used to implement `ShouldBeUnique` keyed on the conversation. That
 * prevented concurrent generations by *refusing to enqueue* the second job, so
 * a customer sending two questions a second apart had the second one silently
 * discarded at dispatch time and never answered.
 *
 * These tests pin the replacement: identity is per message so nothing is
 * dropped, serialisation is a queue lock so nothing overlaps, and the
 * "already answered?" check is keyed on which message a reply answered rather
 * than on message ordering — the two differ in exactly the case that was
 * broken.
 */
class ConversationReplyQueueTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    protected function tearDown(): void
    {
        Mockery::close();
        $this->cleanUpTenants();
        parent::tearDown();
    }

    private function makeConversation(): Conversation
    {
        $contact = Contact::create([
            'first_name' => 'Test', 'last_name' => 'Visitor', 'display_name' => 'Test Visitor',
            'email' => 'visitor+'.Str::random(6).'@example.test', 'status' => 'active', 'source' => 'web_chat',
        ]);

        $channel = Channel::create(['type' => 'web_chat', 'name' => 'Web Chat', 'status' => 'active', 'auto_reply_enabled' => true]);
        WebChatWidget::create(['channel_id' => $channel->id, 'public_key' => Str::random(48), 'widget_name' => 'Support']);

        return Conversation::create([
            'contact_id' => $contact->id, 'channel_id' => $channel->id, 'status' => 'open',
            'first_message_at' => now(), 'last_message_at' => now(),
        ]);
    }

    private function inbound(Conversation $conversation, string $body): Message
    {
        return $conversation->messages()->create([
            'sender_type' => 'contact', 'sender_id' => $conversation->contact_id, 'sender_name' => 'Test Visitor',
            'direction' => 'inbound', 'message_type' => 'text', 'body' => $body,
            'status' => 'delivered', 'sent_at' => now(),
        ]);
    }

    /** @param array<string, mixed> $metadata */
    private function outbound(Conversation $conversation, string $body, array $metadata = []): Message
    {
        return $conversation->messages()->create([
            'sender_type' => 'ai', 'sender_name' => 'AI Assistant',
            'direction' => 'outbound', 'message_type' => 'text', 'body' => $body,
            'status' => 'delivered', 'sent_at' => now(), 'metadata' => $metadata,
        ]);
    }

    /**
     * Both messages in a burst must produce a job. Nothing is dropped at
     * dispatch, which is what `ShouldBeUnique` used to do.
     */
    public function test_every_inbound_message_enqueues_its_own_job(): void
    {
        [$tenant] = $this->createTenantWithDomain();
        tenancy()->initialize($tenant);

        Queue::fake();

        $conversation = $this->makeConversation();
        $first = $this->inbound($conversation, 'What is PromptBot?');
        $second = $this->inbound($conversation, 'How much does it cost?');

        $listener = app(QueueConversationAnalysis::class);
        $listener->handle(new ConversationReceived($conversation, $first));
        $listener->handle(new ConversationReceived($conversation, $second));

        Queue::assertPushed(GenerateConversationReplyJob::class, 2);

        // An outbound message must never cause the bot to answer itself.
        $listener->handle(new ConversationReceived($conversation, $this->outbound($conversation, 'Hi!')));
        Queue::assertPushed(GenerateConversationReplyJob::class, 2);

        tenancy()->end();
    }

    /**
     * The job no longer implements ShouldBeUnique, and instead serialises with
     * a conversation-scoped lock that *releases* rather than drops.
     */
    public function test_the_job_serialises_per_conversation_without_dropping_work(): void
    {
        [$tenant] = $this->createTenantWithDomain();
        tenancy()->initialize($tenant);

        $conversation = $this->makeConversation();
        $message = $this->inbound($conversation, 'Hello');

        $job = new GenerateConversationReplyJob($conversation->id, $message->id);

        $this->assertNotInstanceOf(
            ShouldBeUnique::class,
            $job,
            'ShouldBeUnique drops the second message in a burst instead of queueing it.',
        );

        $middleware = $job->middleware();
        $this->assertCount(1, $middleware);
        $this->assertInstanceOf(WithoutOverlapping::class, $middleware[0]);

        // A blocked job must be released back to the queue, not discarded.
        $this->assertNotNull($middleware[0]->releaseAfter, 'The overlap lock drops blocked jobs instead of releasing them.');
        // And the lock must outlive the longest legitimate run, or a killed
        // worker would leave the conversation locked forever.
        $this->assertGreaterThan($job->timeout, $middleware[0]->expiresAfter);

        tenancy()->end();
    }

    /**
     * The scenario the old check got wrong.
     *
     * Message 2 arrives while message 1 is still generating, so the reply to
     * message 1 is written *after* message 2 and carries a higher id. A
     * positional "is there an outbound message after me?" check sees that
     * reply and wrongly concludes message 2 was handled. Keying on which
     * message a reply answered is what distinguishes the two.
     */
    public function test_a_follow_up_sent_during_generation_is_still_answered(): void
    {
        [$tenant] = $this->createTenantWithDomain();
        tenancy()->initialize($tenant);

        $conversation = $this->makeConversation();
        $first = $this->inbound($conversation, 'What is PromptBot?');
        $second = $this->inbound($conversation, 'How much does it cost?');

        // The first job finishes and posts its answer — after the follow-up
        // was already stored, so the reply has the highest id in the thread.
        $this->outbound($conversation, 'PromptBot is an AI support platform.', [
            'ai_generated' => true, 'replying_to_message_id' => $first->id,
        ]);

        $orchestrator = Mockery::mock(ConversationReplyOrchestrator::class);
        $orchestrator->shouldReceive('handleInbound')
            ->once()
            ->withArgs(fn (Conversation $c, string $body, ?int $id) => $body === 'How much does it cost?' && $id === $second->id);

        (new GenerateConversationReplyJob($conversation->id, $second->id))->handle($orchestrator);

        tenancy()->end();
    }

    /**
     * A job waiting behind another generation must not be able to exhaust its
     * attempts and be discarded.
     *
     * `WithoutOverlapping` releases a blocked job back onto the queue, and a
     * release increments the attempt counter. With a small `$tries`, a
     * follow-up waiting behind a 40-second generation would burn through its
     * attempts in seconds and be failed by the worker — dropped silently,
     * which is the same customer-visible symptom as the `ShouldBeUnique` bug
     * this job was rewritten to fix.
     *
     * `Worker::markJobAsFailedIfAlreadyExceedsMaxAttempts()` short-circuits on
     * `retryUntil()`, so bounding by time rather than by attempts is what
     * makes waiting for the lock free.
     */
    public function test_waiting_for_the_conversation_lock_cannot_exhaust_the_jobs_attempts(): void
    {
        [$tenant] = $this->createTenantWithDomain();
        tenancy()->initialize($tenant);

        $conversation = $this->makeConversation();
        $job = new GenerateConversationReplyJob($conversation->id, $this->inbound($conversation, 'Hello')->id);

        $retryUntil = $job->retryUntil();

        $this->assertNotNull($retryUntil, 'Without retryUntil, each lock release burns an attempt and the job is dropped.');
        // Must comfortably exceed a full generation, or a follow-up behind one
        // slow answer is still discarded.
        $this->assertGreaterThan(now()->addMinutes(5)->getTimestamp(), $retryUntil->getTimestamp());

        tenancy()->end();
    }

    /**
     * The same message must not be answered twice, however many times its job
     * is retried or redelivered.
     */
    public function test_a_message_that_was_already_answered_is_not_answered_again(): void
    {
        [$tenant] = $this->createTenantWithDomain();
        tenancy()->initialize($tenant);

        $conversation = $this->makeConversation();
        $message = $this->inbound($conversation, 'What is your refund policy?');
        $this->outbound($conversation, 'Thirty days.', ['ai_generated' => true, 'replying_to_message_id' => $message->id]);

        $orchestrator = Mockery::mock(ConversationReplyOrchestrator::class);
        $orchestrator->shouldNotReceive('handleInbound');

        $before = $conversation->messages()->count();
        (new GenerateConversationReplyJob($conversation->id, $message->id))->handle($orchestrator);
        $this->assertSame($before, $conversation->messages()->count(), 'A skipped job still wrote a message.');

        tenancy()->end();
    }

    /**
     * Two questions asked before either is answered are coalesced into one
     * reply, generated from the later job with both visible in the transcript.
     * The earlier question is not dropped — it is in the transcript that reply
     * is written from.
     */
    public function test_two_unanswered_questions_are_coalesced_into_the_later_job(): void
    {
        [$tenant] = $this->createTenantWithDomain();
        tenancy()->initialize($tenant);

        $conversation = $this->makeConversation();
        $first = $this->inbound($conversation, 'What is PromptBot?');
        $second = $this->inbound($conversation, 'How much does it cost?');

        $superseded = Mockery::mock(ConversationReplyOrchestrator::class);
        $superseded->shouldNotReceive('handleInbound');
        (new GenerateConversationReplyJob($conversation->id, $first->id))->handle($superseded);
        $this->assertSame(2, $conversation->messages()->count(), 'The superseded job wrote a reply.');

        $answering = Mockery::mock(ConversationReplyOrchestrator::class);
        $answering->shouldReceive('handleInbound')->once();
        (new GenerateConversationReplyJob($conversation->id, $second->id))->handle($answering);

        tenancy()->end();
    }

    /**
     * A teammate replying takes the conversation over. Generating anyway would
     * be discarded by the control gate, so the provider call is skipped.
     */
    public function test_a_human_reply_stops_the_pending_generation(): void
    {
        [$tenant] = $this->createTenantWithDomain();
        $agent = $this->createTenantUser($tenant, ['name' => 'Dana Agent']);
        tenancy()->initialize($tenant);

        $conversation = $this->makeConversation();
        $message = $this->inbound($conversation, 'Can you check my order?');

        $conversation->messages()->create([
            'sender_type' => 'user', 'sender_id' => $agent->id, 'sender_name' => 'Dana Agent',
            'direction' => 'outbound', 'message_type' => 'text', 'body' => 'On it — one moment.',
            'status' => 'delivered', 'sent_at' => now(),
        ]);

        $orchestrator = Mockery::mock(ConversationReplyOrchestrator::class);
        $orchestrator->shouldNotReceive('handleInbound');

        $before = $conversation->messages()->count();
        (new GenerateConversationReplyJob($conversation->id, $message->id))->handle($orchestrator);
        $this->assertSame($before, $conversation->messages()->count(), 'A skipped job still wrote a message.');

        tenancy()->end();
    }

    /** A deleted message, or one belonging to another thread, is a no-op. */
    public function test_the_job_reloads_the_message_and_tolerates_it_being_gone(): void
    {
        [$tenant] = $this->createTenantWithDomain();
        tenancy()->initialize($tenant);

        $conversation = $this->makeConversation();
        $message = $this->inbound($conversation, 'Hello');
        $messageId = $message->id;
        $message->delete();

        $orchestrator = Mockery::mock(ConversationReplyOrchestrator::class);
        $orchestrator->shouldNotReceive('handleInbound');

        (new GenerateConversationReplyJob($conversation->id, $messageId))->handle($orchestrator);
        (new GenerateConversationReplyJob($conversation->id + 9999, $messageId))->handle($orchestrator);
        $this->assertSame(0, $conversation->messages()->count());

        tenancy()->end();
    }
}
