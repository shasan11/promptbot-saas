<?php

namespace App\Services\AI;

use App\Enums\AI\AgentStatus;
use App\Enums\AI\DeploymentMode;
use App\Enums\AI\ProviderStatus;
use App\Enums\AI\RunStatus;
use App\Enums\AI\SuggestionStatus;
use App\Models\AI\Agent;
use App\Models\AI\Suggestion;
use App\Models\Inbox\Conversation;
use App\Models\Inbox\Message;
use App\Services\AI\Response\BotBehaviorProfile;
use App\Services\AI\Response\CitationPolicyService;
use App\Services\AI\Response\ResponseQualityService;
use App\Services\AI\Response\ResponseResult;
use App\Services\Automation\AutomationExecutionService;
use App\Services\Channels\Data\OutboundMessage;
use App\Services\Channels\OutboundDeliveryService;
use App\Services\Customer\CustomerTimelineService;
use App\Services\Developer\OutboundWebhookService;
use App\Services\SaaS\TenantFeatureService;
use App\Services\Sla\SlaService;
use App\Services\Tenant\TenantAuditLogService;
use Illuminate\Support\Facades\DB;

class AutonomousReplyService
{
    /**
     * Send gates whose failure means "say nothing", as opposed to "the bot
     * could not answer".
     *
     * A human owning the thread, someone having already replied, or there
     * being no address to deliver to are all cases where posting a fallback
     * would be actively wrong — it would talk over a colleague or fail to
     * send anyway. Every other gate failure is a bot that could not do its
     * job, and leaving the customer in silence for those is the behaviour
     * being fixed.
     */
    private const SUPPRESSION_GATES = ['control_allows_ai', 'latest_is_inbound', 'recipient_available'];

    public function __construct(
        private readonly AISettingsService $settings, private readonly TenantFeatureService $features,
        private readonly AIBudgetService $budget, private readonly AIOutputGuardrailService $guardrail,
        private readonly OutboundDeliveryService $deliveries, private readonly CustomerTimelineService $timeline,
        private readonly SlaService $sla, private readonly AutomationExecutionService $automation,
        private readonly OutboundWebhookService $webhooks, private readonly TenantAuditLogService $audit,
        private readonly CitationPolicyService $citations, private readonly ResponseQualityService $quality,
    ) {}

    public function eligibleAgent(Conversation $conversation): ?Agent
    {
        $settings = $this->settings->current();
        if (! config('ai.safety.autonomous_replies_enabled') || ! $settings['enabled'] || ! $settings['autonomous_replies_enabled'] || $settings['human_review_required'] || ! $this->features->enabled('ai_autonomous_replies')) {
            return null;
        }

        return Agent::query()->where('status', AgentStatus::Active)->where('deployment_mode', DeploymentMode::Autonomous)
            ->where('auto_reply_enabled', true)->whereHas('channels', fn ($query) => $query->where('channels.id', $conversation->channel_id)->where('ai_agent_channels.enabled', true)->where('ai_agent_channels.deployment_mode', DeploymentMode::Autonomous->value))
            ->with('providerConfig')->first();
    }

    /**
     * Generate and send in one call — the entry point the reply orchestrator
     * uses. This logic previously lived inline in AutoReplyConversationJob,
     * which meant the only way to trigger an agent reply was to dispatch that
     * job; the orchestrator needs to make the same decision synchronously
     * inside its own queued context.
     *
     * Returns a structured result rather than a bool. The caller needs to
     * distinguish "answered", "had nothing verified to say" and "generated
     * something broken" — all three used to arrive as `false` and were counted
     * identically against the escalation budget.
     */
    public function replyWithAgent(Conversation $conversation, Agent $agent, ?BotBehaviorProfile $behavior = null, ?int $inboundMessageId = null): ResponseResult
    {
        $behavior ??= BotBehaviorProfile::resolve($conversation->channel?->effectiveBotProfile(), $agent);
        $generated = app(InboxCopilotService::class)->perform($conversation, 'draft', null, ['behavior' => $behavior], $agent);
        $suggestion = Suggestion::query()->where('public_uuid', $generated['suggestion_uuid'] ?? '')->first();

        if (! $suggestion) {
            return ResponseResult::failed($behavior->noAnswerMessage(), 'no_suggestion_persisted');
        }

        // Strict knowledge mode with nothing retrieved. No model call was made,
        // so there is no text to inspect — the honest answer is that the
        // workspace has no verified material for this question.
        if ($generated['insufficient_knowledge'] ?? false) {
            return ResponseResult::insufficientKnowledge(
                $behavior->noAnswerMessage(),
                needsHandoff: $behavior->escalateOnRequest,
                metadata: ['run_uuid' => $generated['run_uuid'] ?? null, 'retrieval_log_uuid' => $generated['retrieval_log_uuid'] ?? null],
            );
        }

        $citations = (array) ($generated['citations'] ?? []);
        $knowledgeUsed = (bool) ($generated['knowledge_used'] ?? false);
        $observability = [
            'agent_uuid' => $agent->public_uuid,
            'agent_version_id' => $agent->deployed_version_id,
            'run_uuid' => $generated['run_uuid'] ?? null,
            'provider' => $generated['provider'] ?? null,
            'model' => $generated['model'] ?? null,
            'retrieval_log_uuid' => $generated['retrieval_log_uuid'] ?? null,
            'retrieval_top_score' => $generated['retrieval_top_score'] ?? null,
            'latency_ms' => $generated['latency_ms'] ?? null,
        ];

        // Citation policy runs before quality validation, not after: stripping
        // markers can turn "[1]" into an empty string, and an answer that was
        // *only* markers must be caught as empty rather than sent as one.
        $text = $this->citations->apply((string) $suggestion->text, $behavior, $citations);
        $inspection = $this->quality->inspect($text);

        if (! $inspection['ok']) {
            // Not retried here. The generation that produced this already
            // consumed a provider call and the caller's failure counter is
            // what drives handoff; a silent retry inside the send path would
            // double the cost of every bad reply and hide the problem from
            // the quality metrics that exist to surface it.
            $suggestion->forceFill(['evidence' => (array) $suggestion->evidence + [
                'quality' => ['ok' => false, 'reasons' => $inspection['reasons']],
            ]])->save();

            return ResponseResult::blocked($behavior->noAnswerMessage(), $inspection['reasons'], $observability);
        }

        // Persist the customer-facing wording so the stored suggestion, the
        // sent message and the audit record all agree. Without this the
        // Suggestion kept the raw model text while the customer saw the
        // cleaned version, and "what did the bot actually say?" had two
        // different answers.
        if ($text !== (string) $suggestion->text) {
            $suggestion->forceFill(['text' => $text])->save();
        }

        $refused = [];

        if (! $this->send($conversation->fresh(), $agent, $suggestion, $behavior, $inboundMessageId, $refused)) {
            // Two very different things end up here and they must not be
            // treated alike. Some gates mean "deliberately stay quiet" — a
            // human owns the thread, someone already replied, there is nowhere
            // to deliver to — and posting anything would be wrong. The rest
            // mean the bot was unable to answer, and for those, silence is the
            // failure the customer actually feels: they get the profile's
            // fallback wording and the escalation counter ticks.
            $suppressedOnly = array_diff($refused, self::SUPPRESSION_GATES) === [];

            return $suppressedOnly
                ? ResponseResult::failed('', 'suppressed:'.implode(',', $refused), $observability)
                : ResponseResult::insufficientKnowledge(
                    $behavior->noAnswerMessage(),
                    needsHandoff: true,
                    metadata: $observability + ['refused_checks' => $refused],
                );
        }

        return ResponseResult::answered($text, (float) ($generated['retrieval_top_score'] ?? 0.8), $knowledgeUsed, $citations, $observability);
    }

    /**
     * @param  array<int, string>|null  $refusedChecks  Filled with the names of
     *                                                  the gates that failed, so
     *                                                  the caller can tell a
     *                                                  deliberate suppression
     *                                                  from an inability to
     *                                                  answer.
     */
    public function send(Conversation $conversation, Agent $agent, Suggestion $suggestion, ?BotBehaviorProfile $behavior = null, ?int $inboundMessageId = null, ?array &$refusedChecks = null): bool
    {
        $behavior ??= BotBehaviorProfile::resolve($conversation->channel?->effectiveBotProfile(), $agent);
        $conversation->loadMissing(['channel.emailSettings', 'channel.credential', 'contact', 'aiInsight', 'latestMessage']);
        $run = $suggestion->run;
        $insight = $conversation->aiInsight;
        $channel = $conversation->channel;
        $guardrail = $this->guardrail->inspectForAutonomousSend((string) $suggestion->text);
        $checks = [
            'platform_enabled' => (bool) config('ai.safety.autonomous_replies_enabled'),
            'workspace_enabled' => (bool) ($this->settings->current()['autonomous_replies_enabled'] ?? false),
            'plan_enabled' => $this->features->enabled('ai_autonomous_replies'),
            'agent_autonomous' => $agent->status === AgentStatus::Active && $agent->deployment_mode === DeploymentMode::Autonomous && $agent->auto_reply_enabled,
            'channel_autonomous' => $channel?->status === 'active' && $channel?->auto_reply_enabled && $agent->channels()->where('channels.id', $channel->id)->wherePivot('enabled', true)->wherePivot('deployment_mode', DeploymentMode::Autonomous->value)->exists(),
            // A conversation with no insight yet is not a risky conversation —
            // it is a new one. Classification runs on the `ai-analysis` queue
            // while the reply runs on `ai-high`, so on the FIRST message of
            // every conversation the insight almost always does not exist yet.
            // Requiring one here (`$insight && ...`) meant this gate failed,
            // the send was refused, and the customer's opening message got no
            // reply at all — the single largest cause of "sometimes the bot
            // just doesn't answer". Absence of a risk flag is not a risk.
            'risk_clear' => ! $insight || (($insight->risk_flags ?? []) === [] && ! in_array($insight->urgency, ['urgent'], true)),
            'approvals_clear' => $run && ! $run->approvals()->where('status', 'pending')->exists(),
            // Citations are required only for replies that actually consulted
            // knowledge. A greeting, a thank-you or a "can you explain that?"
            // correctly performs no retrieval and so has no citations to show;
            // demanding them regardless made a strict-knowledge agent go
            // completely silent on ordinary conversation. `retrieval_log_uuid`
            // is written by the runtime whenever retrieval ran, so its absence
            // is the precise signal that no business fact was claimed.
            'grounded' => ! $agent->require_citations
                || blank(($suggestion->evidence ?? [])['retrieval_log_uuid'] ?? null)
                || ($suggestion->decision_confidence === 'supported' && ($suggestion->citations ?? []) !== []),
            'guardrails_clear' => $guardrail['safe'],
            'provider_healthy' => $agent->providerConfig?->status === ProviderStatus::Healthy,
            'run_successful' => $run?->status === RunStatus::Completed,
            'latest_is_inbound' => $conversation->latestMessage?->direction === 'inbound',
            // Defence in depth. The orchestrator already refuses to generate
            // for a conversation a human owns, but this is the last gate
            // before a message actually reaches a customer, and an agent
            // replying over a human is the failure that damages trust most.
            'control_allows_ai' => $conversation->control_state->allowsAutomatedReply(),
            'recipient_available' => filled($conversation->recipientAddress()),
        ];
        try {
            $this->budget->ensureAvailable();
            $checks['budget_available'] = true;
        } catch (\Throwable) {
            $checks['budget_available'] = false;
        }

        $evidence = (array) $suggestion->evidence;
        $evidence['send_decision'] = ['allowed' => ! in_array(false, $checks, true), 'checks' => $checks,
            'guardrail_reasons' => $guardrail['reasons'], 'agent_version_id' => $agent->deployed_version_id, 'decided_at' => now()->toIso8601String()];
        $suggestion->forceFill(['evidence' => $evidence])->save();
        $refusedChecks = array_keys(array_filter($checks, static fn (bool $passed) => ! $passed));
        if ($refusedChecks !== []) {
            return false;
        }

        $message = DB::transaction(function () use ($conversation, $agent, $suggestion, $behavior, $inboundMessageId): ?Message {
            $locked = Conversation::query()->lockForUpdate()->findOrFail($conversation->id);
            if ($locked->messages()->latest()->value('direction') !== 'inbound' || $locked->messages()->where('metadata->ai_suggestion_uuid', $suggestion->public_uuid)->exists()) {
                return null;
            }
            $message = $locked->messages()->create(['sender_type' => 'ai_agent', 'sender_id' => $agent->id, 'sender_name' => $agent->name,
                'direction' => 'outbound', 'message_type' => $locked->channel->type === 'email' ? 'email' : 'text',
                'body' => trim((string) $suggestion->text), 'status' => 'pending', 'sent_at' => now(),
                'metadata' => ['ai_generated' => true, 'generated_by' => 'agent',
                    'ai_suggestion_uuid' => $suggestion->public_uuid, 'ai_run_uuid' => $suggestion->run?->public_uuid,
                    'agent_uuid' => $agent->public_uuid, 'agent_version_id' => $agent->deployed_version_id,
                    // What the customer surface needs to render a "Sources"
                    // affordance, already reduced to the safe fields. The full
                    // structured citations stay on the Suggestion for
                    // analytics; this is only what may be displayed.
                    'sources_used' => $this->citations->forDisplay((array) $suggestion->citations, $behavior),
                    // Behaviour actually in force, so a reply that reads wrong
                    // can be traced to the profile that produced it without
                    // reconstructing configuration as it was at send time.
                    'behavior' => $behavior->toMetadata(),
                    // Which question this answers. `GenerateConversationReplyJob`
                    // reads it to tell an already-answered message from one
                    // whose reply merely happens to have a lower id.
                    'replying_to_message_id' => $inboundMessageId]], );
            $locked->update(['last_message_at' => now(), 'message_count' => DB::raw('message_count + 1'),
                'first_response_at' => $locked->first_response_at ?? now(), 'unread_count' => 0]);

            return $message;
        });
        if (! $message) {
            return false;
        }

        $recipient = (string) $conversation->recipientAddress();
        // OutboundDeliveryService records the attempt durably before calling
        // the adapter, so a crash mid-send or a transient failure is
        // recoverable by `messages:recover-pending` instead of the customer
        // simply never receiving an answer the system believes it sent.
        $result = $this->deliveries->send($message, $channel, new OutboundMessage($recipient,
            $conversation->subject ?: 'Support conversation', $message->body,
            headers: ['X-PromptBot-Conversation' => $conversation->public_uuid, 'X-PromptBot-AI-Run' => $suggestion->run?->public_uuid]));
        if (! $result->successful) {
            // Retryable: leave the suggestion in its current status rather
            // than Failed — recovery may still complete this send, and
            // marking it Failed now would be a lie the moment that happens.
            $message->update($result->retryable
                ? ['status' => 'pending', 'failure_reason' => $result->error]
                : ['status' => 'failed', 'failed_at' => now(), 'failure_reason' => $result->error]);

            if (! $result->retryable) {
                $suggestion->forceFill(['status' => SuggestionStatus::Failed])->save();
            }

            return false;
        }

        $message->update(['status' => 'sent', 'delivered_at' => now(), 'channel_message_id' => $result->providerMessageId]);
        $suggestion->forceFill(['status' => SuggestionStatus::Sent, 'sent_at' => now()])->save();
        $this->timeline->record('message.outgoing', "Autonomous reply sent by AI agent {$agent->name}.", $conversation->contact, related: $conversation, metadata: ['message_id' => $message->public_uuid, 'ai_run_uuid' => $suggestion->run?->public_uuid]);
        $this->sla->fulfillFirstResponse($conversation);
        $this->automation->dispatch('message.sent', $conversation->fresh());
        $this->webhooks->record('message.sent', $conversation, ['message_id' => $message->public_uuid, 'sent_by_ai' => true]);
        $this->audit->record('ai.autonomous_reply_sent', description: 'Safety-gated autonomous customer reply sent.', subject: $message,
            newValues: ['agent_uuid' => $agent->public_uuid, 'run_uuid' => $suggestion->run?->public_uuid, 'checks' => $checks], subjectLabel: $conversation->subject ?: $conversation->public_uuid);

        return true;
    }
}
