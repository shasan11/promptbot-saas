<?php

namespace Tests\Feature\Tenant\Inbox;

use App\Enums\AI\AgentStatus;
use App\Enums\AI\DeploymentMode;
use App\Enums\Inbox\ControlState;
use App\Models\AI\Agent;
use App\Models\AI\ConversationInsight;
use App\Models\AI\Suggestion;
use App\Models\Channel\Channel;
use App\Models\Channel\WebChatWidget;
use App\Models\Customer\Contact;
use App\Models\Inbox\Conversation;
use App\Services\AI\AutonomousReplyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

/**
 * The send gates that decide whether a generated agent reply actually reaches
 * the customer.
 *
 * Every one of these gates fails *closed* and silently — a refused send posts
 * nothing and looks, from the customer's side, exactly like the bot ignoring
 * them. Two of them were refusing replies that should have been sent, which is
 * why an autonomous agent "sometimes" did not answer:
 *
 *  - `risk_clear` required a `ConversationInsight` to exist. Classification
 *    runs on a different queue than the reply, so on the first message of a
 *    conversation it usually does not exist yet.
 *  - `grounded` demanded citations from every reply when the agent required
 *    them, including conversational replies that correctly performed no
 *    retrieval and therefore had none.
 */
class AutonomousSendGateTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    protected function tearDown(): void
    {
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

        $conversation = Conversation::create([
            'contact_id' => $contact->id, 'channel_id' => $channel->id, 'status' => 'open',
            'first_message_at' => now(), 'last_message_at' => now(),
        ]);

        $conversation->messages()->create([
            'sender_type' => 'contact', 'sender_id' => $contact->id, 'sender_name' => 'Test Visitor',
            'direction' => 'inbound', 'message_type' => 'text', 'body' => 'What is your refund policy?',
            'status' => 'delivered', 'sent_at' => now(),
        ]);

        return $conversation;
    }

    /**
     * Runs the gates and returns the names of those that failed.
     *
     * The suggestion is deliberately not attached to a completed Run, so
     * unrelated gates (`run_successful`, `approvals_clear`, `provider_healthy`)
     * fail too — this asserts on the *presence or absence of a specific gate*
     * in the refusal list rather than on the send succeeding outright, which
     * would require standing up a healthy provider and a real generation.
     *
     * @return array<int, string>
     */
    private function refusedChecks(Conversation $conversation, Agent $agent, array $evidence = [], array $citations = []): array
    {
        $suggestion = Suggestion::create([
            'agent_id' => $agent->id, 'type' => 'answer', 'text' => 'Refunds are available for thirty days.',
            'citations' => $citations, 'evidence' => $evidence,
            'decision_confidence' => $citations === [] ? 'insufficient' : 'supported', 'status' => 'generated',
        ]);

        $refused = [];
        app(AutonomousReplyService::class)->send($conversation, $agent, $suggestion, null, null, $refused);

        return $refused;
    }

    private function makeAgent(bool $requireCitations): Agent
    {
        return Agent::create([
            'agent_key' => 'support_'.Str::random(6), 'name' => 'Support Agent',
            'status' => AgentStatus::Active, 'deployment_mode' => DeploymentMode::Autonomous,
            'auto_reply_enabled' => true, 'require_citations' => $requireCitations,
            'system_instructions' => 'Help the customer.',
        ]);
    }

    /**
     * The opening message of a conversation has no insight yet. That is not a
     * risk signal, and treating it as one silenced the bot on the single most
     * important message in the thread.
     */
    public function test_a_conversation_with_no_insight_yet_is_not_treated_as_risky(): void
    {
        [$tenant] = $this->createTenantWithDomain();
        tenancy()->initialize($tenant);

        $conversation = $this->makeConversation();
        $this->assertNull($conversation->aiInsight()->first(), 'Precondition: the first message has no classification yet.');

        $refused = $this->refusedChecks($conversation, $this->makeAgent(requireCitations: false));

        $this->assertNotContains(
            'risk_clear',
            $refused,
            'A conversation with no classification yet was refused as risky, silencing the first message.',
        );

        tenancy()->end();
    }

    /** A real risk flag must still stop the send. */
    public function test_a_flagged_conversation_still_fails_the_risk_gate(): void
    {
        [$tenant] = $this->createTenantWithDomain();
        tenancy()->initialize($tenant);

        $conversation = $this->makeConversation();
        ConversationInsight::create([
            'conversation_id' => $conversation->id, 'sentiment' => 'negative', 'urgency' => 'urgent',
            'risk_flags' => ['chargeback_threat'], 'classified_at' => now(),
        ]);

        $refused = $this->refusedChecks($conversation->fresh(), $this->makeAgent(requireCitations: false));

        $this->assertContains('risk_clear', $refused, 'A chargeback-flagged conversation was allowed through the risk gate.');

        tenancy()->end();
    }

    /**
     * A reply that performed no retrieval makes no business-fact claim, so it
     * has nothing to cite. Demanding citations anyway is what made a
     * strict-knowledge agent go silent on "hi" and "thanks".
     */
    public function test_a_reply_that_did_not_use_knowledge_is_not_refused_for_missing_citations(): void
    {
        [$tenant] = $this->createTenantWithDomain();
        tenancy()->initialize($tenant);

        $conversation = $this->makeConversation();
        $agent = $this->makeAgent(requireCitations: true);

        // No retrieval_log_uuid — the runtime never ran a lookup for this turn.
        $refused = $this->refusedChecks($conversation, $agent, evidence: ['retrieval_log_uuid' => null]);

        $this->assertNotContains(
            'grounded',
            $refused,
            'A conversational reply was refused for having no citations it never needed.',
        );

        tenancy()->end();
    }

    /**
     * The gate must keep doing its actual job: a reply that *did* consult
     * knowledge and came back with nothing to cite is exactly what
     * `require_citations` exists to stop.
     */
    public function test_a_knowledge_backed_reply_with_no_citations_is_still_refused(): void
    {
        [$tenant] = $this->createTenantWithDomain();
        tenancy()->initialize($tenant);

        $conversation = $this->makeConversation();
        $agent = $this->makeAgent(requireCitations: true);

        $refused = $this->refusedChecks($conversation, $agent, evidence: ['retrieval_log_uuid' => (string) Str::uuid()]);

        $this->assertContains(
            'grounded',
            $refused,
            'A grounded reply with no citations passed the citation requirement.',
        );

        // With citations present it passes again.
        $withCitations = $this->refusedChecks(
            $conversation,
            $agent,
            evidence: ['retrieval_log_uuid' => (string) Str::uuid()],
            citations: [['document_title' => 'Refund policy']],
        );

        $this->assertNotContains('grounded', $withCitations);

        tenancy()->end();
    }

    /**
     * The caller needs to distinguish "stay quiet on purpose" from "the bot
     * could not answer" — the first must post nothing, the second owes the
     * customer the fallback message rather than silence.
     */
    public function test_refused_checks_are_reported_so_silence_can_be_distinguished_from_failure(): void
    {
        [$tenant] = $this->createTenantWithDomain();
        tenancy()->initialize($tenant);

        $conversation = $this->makeConversation();

        // A human owning the thread is a deliberate suppression.
        $conversation->forceFill(['control_state' => ControlState::Human])->save();

        $refused = $this->refusedChecks($conversation->fresh(), $this->makeAgent(requireCitations: false));

        $this->assertContains('control_allows_ai', $refused);
        $this->assertNotEmpty($refused, 'A refused send reported no reason, leaving the caller unable to react.');

        tenancy()->end();
    }
}
