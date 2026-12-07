<?php

namespace App\Services\Inbox;

use App\Enums\AI\CustomerIntent;
use App\Enums\AI\ResponseStatus;
use App\Models\Channel\BotProfile;
use App\Models\Inbox\Conversation;
use App\Notifications\Tenant\AiUnableToAnswer;
use App\Services\AI\AutonomousReplyService;
use App\Services\AI\Response\BotBehaviorProfile;
use App\Services\AI\Response\CustomerIntentRouter;
use App\Services\AI\Response\ResponseResult;
use App\Services\Channels\WebChatAutoReplyService;
use Throwable;

/**
 * The single entry point that decides how an inbound customer message gets
 * answered.
 *
 * Before this existed, two independent systems raced for the same message:
 * `WebChatAutoReplyService` ran synchronously inside the visitor's HTTP
 * request, while `AnalyzeConversationJob → AutoReplyConversationJob` ran the
 * Agent path on a queue. Everything now flows through here, in one order.
 *
 * What this revision adds is that the two engines no longer *decide* anything
 * about how to respond — they only execute. Intent routing, the behaviour
 * profile, the knowledge policy and the failure accounting all happen here,
 * once, so an autonomous Agent and the widget's knowledge path answer the same
 * message the same way:
 *
 *   human-ownership gate
 *     → intent routing
 *     → effective behaviour profile
 *     → risk gate
 *     → engine execution (knowledge policy decides retrieval inside)
 *     → structured result
 *     → delivery or escalation
 */
class ConversationReplyOrchestrator
{
    public function __construct(
        private readonly ConversationControlService $control,
        private readonly AutonomousReplyService $autonomous,
        private readonly WebChatAutoReplyService $widgetReply,
        private readonly CustomerIntentRouter $router,
        private readonly ConversationReplyPoster $poster,
    ) {}

    /**
     * @param  string  $message  The inbound customer text that triggered this.
     */
    public function handleInbound(Conversation $conversation, string $message, ?int $inboundMessageId = null): void
    {
        $conversation->loadMissing(['channel.webChatWidget', 'channel.botProfile', 'contact']);

        // Never null — a channel with no profile falls back to documented
        // defaults matching the values these rules used when hardcoded.
        $profile = $conversation->channel?->effectiveBotProfile() ?? BotProfile::defaults();
        $intent = $this->router->classify($message);

        // 1. Explicit request for a person always wins, before any generation
        //    cost is incurred and regardless of how confident the AI is.
        if ($profile->escalate_on_request && $intent === CustomerIntent::HumanHandoffRequest) {
            $this->control->escalate($conversation, 'customer_requested_human', teamId: $profile->escalation_team_id);

            return;
        }

        // 2. Control gate. A conversation a human owns — or one already
        //    queued for a human — must never receive an automated reply.
        if (! $conversation->control_state->allowsAutomatedReply()) {
            return;
        }

        // 3. Risk gate. `ConversationInsight` already computes sentiment and
        //    risk flags on every inbound message; nothing consumed them for
        //    routing until this gate existed.
        if ($this->shouldEscalateOnRisk($conversation, $profile)) {
            return;
        }

        $agent = $this->autonomous->eligibleAgent($conversation);

        // Resolved once and used for everything below — the deterministic
        // reply, the engine, and the settlement. This is what makes the
        // channel's tone, length and language settings apply to autonomous
        // Agent replies; previously the Agent path never read the profile at
        // all and answered in whatever voice its system prompt implied.
        $behavior = BotBehaviorProfile::resolve($profile, $agent);

        // 4. Context-free pleasantries are answered here, before any engine is
        //    chosen. A greeting, a thank-you and a goodbye have no subject to
        //    be contextual about, so a model call buys nothing — and routing
        //    them through an engine made them depend on that engine's send
        //    gates, which is how a strict-knowledge Agent ended up silently
        //    ignoring "hi".
        //
        //    Acknowledgements and clarifications deliberately fall through:
        //    "ok" and "what do you mean?" are mid-conversation and genuinely
        //    need the transcript, so an engine answers them when one exists.
        if (in_array($intent, [CustomerIntent::Greeting, CustomerIntent::Gratitude, CustomerIntent::Farewell], true)
            && ($reply = $this->router->deterministicReply($intent))) {
            $text = $intent === CustomerIntent::Greeting ? $behavior->greetingFor($reply) : $reply;

            $this->poster->post(
                $conversation,
                ResponseResult::answered($text, 0.8, metadata: ['generated_by' => 'intent_router']),
                $intent,
                $behavior->knowledgePolicy,
                $inboundMessageId,
            );

            return;
        }

        // 5. Engine selection. An explicitly deployed autonomous Agent is a
        //    deliberate configuration and outranks the widget's simpler
        //    knowledge-only path; the widget path is the fallback for
        //    workspaces that never set an Agent up.

        if ($agent) {
            $result = $this->autonomous->replyWithAgent($conversation, $agent, $behavior, $inboundMessageId);
        } elseif ($widget = $conversation->channel?->webChatWidget) {
            $result = $this->widgetReply->reply($widget, $conversation, $message, $behavior, $intent);

            // The Agent engine delivers its own successful replies (it needs
            // the Suggestion-aware send gate); the widget engine only decides
            // what to say, so posting happens here. Only genuine answers are
            // posted at this point — fallback wording for the failure statuses
            // is sent by `settle()`, which handles both engines identically.
            if (in_array($result->status, [ResponseStatus::Answered, ResponseStatus::NeedsClarification], true)
                && ! $this->poster->post($conversation, $result, $intent, $behavior->knowledgePolicy, $inboundMessageId)) {
                $result = ResponseResult::failed('', 'delivery_failed', $result->metadata);
            }

            // The widget's own `handoff_on_no_answer` switch applies to
            // exactly that: a question the bot could not answer. An engine
            // that never ran (feature disabled, provider unreachable) is an
            // operational fault, and reopening every conversation because a
            // provider is down would bury the Inbox rather than help it.
            if ($result->needsHandoff
                && in_array($result->status, [ResponseStatus::InsufficientKnowledge, ResponseStatus::Blocked], true)
                && $this->widgetReply->handsOffOnNoAnswer($widget)) {
                $this->widgetReply->flagForHuman($conversation);
            }
        } else {
            // No engine is configured for this channel at all, so there is no
            // AI failure to record — this conversation was always destined
            // for a human, and the Inbox already shows it as unread.
            return;
        }

        $this->settle($conversation, $result, $behavior, $intent, $inboundMessageId);
    }

    /**
     * Turns the structured result into the follow-up actions it implies.
     *
     * The old code did `if (! $replied) { recordAiFailure(...) }` — a single
     * boolean covering "the provider errored", "the knowledge base had
     * nothing", "the send gate refused" and "the generated text was broken".
     * They need different handling: a blocked reply must still say *something*
     * to the customer, whereas a refused send gate must not.
     */
    private function settle(Conversation $conversation, ResponseResult $result, BotBehaviorProfile $behavior, CustomerIntent $intent, ?int $inboundMessageId): void
    {
        // A reply the quality layer rejected has already been withheld. The
        // customer is owed a reply nonetheless — silence is what makes a bot
        // look broken — so the profile's fallback wording is sent in its
        // place, and the escalation counter still ticks.
        //
        // `isSendable()` is deliberately not used here: `Blocked` is not a
        // deliverable status — its *rejected* text must never be sent — but
        // the safe replacement wording it carries instead is exactly what
        // should go out, so the text is checked directly.
        if (in_array($result->status, [ResponseStatus::Blocked, ResponseStatus::InsufficientKnowledge], true) && trim($result->text) !== '') {
            $this->poster->post($conversation, $result, $intent, $behavior->knowledgePolicy, $inboundMessageId);
        }

        if ($result->needsHandoff && $behavior->handoffStyle === 'immediate' && $result->status === ResponseStatus::Handoff) {
            $this->control->escalate($conversation, (string) ($result->metadata['handoff_reason'] ?? 'ai_handoff'), teamId: $behavior->escalationTeamId);

            return;
        }

        // 5. A reply that did not happen is a failure the customer can feel.
        //    Counting it is what makes "hand off after N unanswerable
        //    questions" work instead of letting the bot fail indefinitely.
        if ($result->status->countsAsFailure()) {
            $this->control->recordAiFailure($conversation, $behavior->escalateAfterFailures, $behavior->escalationTeamId);
            $this->notifyAssigneeOfFailure($conversation, $result);
        }
    }

    /**
     * Alerts whoever owns this conversation that the bot could not answer.
     *
     * Only the assignee is told, and only when one exists — an unassigned
     * conversation has nobody to page, and its unread count already surfaces
     * it, same reasoning `NotifyConversationReply` uses for a customer reply.
     * A notification failure must never turn a delivered (if unhelpful) reply
     * into a failed one, so this is best-effort.
     */
    private function notifyAssigneeOfFailure(Conversation $conversation, ResponseResult $result): void
    {
        $assignee = $conversation->assignee;

        if (! $assignee) {
            return;
        }

        try {
            $assignee->notify(new AiUnableToAnswer($conversation, $result->status->value));
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /**
     * Escalates when the classifier flagged the conversation as risky or the
     * customer is clearly unhappy. Returns true when it escalated.
     */
    private function shouldEscalateOnRisk(Conversation $conversation, BotProfile $profile): bool
    {
        $insight = $conversation->aiInsight()->first();

        if (! $insight) {
            return false;
        }

        if ($profile->escalate_on_risk_flags && ($insight->risk_flags ?? []) !== []) {
            return $this->control->escalate(
                $conversation,
                'risk_flagged',
                implode(', ', array_slice((array) $insight->risk_flags, 0, 3)),
                $profile->escalation_team_id,
            );
        }

        if ($profile->escalate_on_negative_sentiment && $insight->sentiment === 'negative' && in_array($insight->urgency, ['high', 'urgent'], true)) {
            return $this->control->escalate($conversation, 'negative_sentiment', teamId: $profile->escalation_team_id);
        }

        return false;
    }
}
