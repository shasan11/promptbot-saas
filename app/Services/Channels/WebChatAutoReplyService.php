<?php

namespace App\Services\Channels;

use App\Enums\AI\CustomerIntent;
use App\Enums\AI\KnowledgePolicy;
use App\Enums\AI\RunStatus;
use App\Enums\Knowledge\RetrievalMode;
use App\Models\AI\Run;
use App\Models\Channel\WebChatWidget;
use App\Models\Inbox\Conversation;
use App\Models\Knowledge\KnowledgeBase;
use App\Models\Knowledge\KnowledgeRetrievalLog;
use App\Services\AI\AIFeatureManager;
use App\Services\AI\Response\BotBehaviorProfile;
use App\Services\AI\Response\CitationPolicyService;
use App\Services\AI\Response\CustomerIntentRouter;
use App\Services\AI\Response\KnowledgeDecisionService;
use App\Services\AI\Response\ResponseQualityService;
use App\Services\AI\Response\ResponseResult;
use App\Services\Knowledge\Data\RetrievalQuery;
use App\Services\Knowledge\KnowledgeAnswerService;
use App\Services\Knowledge\KnowledgeRetrievalService;
use App\Services\Knowledge\QueryRewriteService;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The knowledge-only reply engine, used when a channel has no autonomous
 * Agent deployed.
 *
 * A failure here must never break message delivery: the visitor's message is
 * already stored by the time this runs, so any error (AI not configured,
 * provider down, no knowledge base assigned) is swallowed and reported — the
 * visitor waits for a human agent instead.
 *
 * What changed: this class used to own its own smalltalk patterns, its own
 * citation stripping, its own no-answer wording and its own decision about
 * when to retrieve. All four now come from the shared response layer, which is
 * what makes this engine and the Agent engine behave the same way. What
 * remains here is genuinely engine-specific: the widget's knowledge base
 * configuration, its per-widget no-answer/handoff switches, and posting the
 * message.
 */
class WebChatAutoReplyService
{
    private const FEATURE_KEY = 'knowledge_answers';

    public function __construct(
        private readonly AIFeatureManager $features,
        private readonly KnowledgeRetrievalService $retrieval,
        private readonly KnowledgeAnswerService $answers,
        private readonly QueryRewriteService $rewriter,
        private readonly KnowledgeDecisionService $knowledge,
        private readonly CitationPolicyService $citations,
        private readonly ResponseQualityService $quality,
        private readonly CustomerIntentRouter $router,
    ) {}

    /**
     * Answer using the knowledge-only path.
     *
     * Control-state, human-request and risk gating live in
     * `ConversationReplyOrchestrator`; the checks kept here are this engine's
     * own preconditions — is this widget configured to answer at all, and is
     * the platform feature enabled.
     */
    public function reply(
        WebChatWidget $widget,
        Conversation $conversation,
        string $question,
        BotBehaviorProfile $behavior,
        CustomerIntent $intent,
    ): ResponseResult {
        if (! $widget->ai_auto_reply_enabled) {
            return ResponseResult::failed('', 'widget_auto_reply_disabled');
        }

        if (! $this->features->isEnabled(self::FEATURE_KEY)) {
            return ResponseResult::failed('', 'knowledge_answers_feature_disabled');
        }

        try {
            return $this->generate($widget, $conversation, $question, $behavior, $intent);
        } catch (Throwable $exception) {
            report($exception);

            return ResponseResult::failed($behavior->noAnswerMessage(), 'generation_exception');
        }
    }

    private function generate(
        WebChatWidget $widget,
        Conversation $conversation,
        string $question,
        BotBehaviorProfile $behavior,
        CustomerIntent $intent,
    ): ResponseResult {
        // A widget with no knowledge base can still hold a conversation, it
        // just has nothing to ground in. Previously this returned false and
        // the visitor got silence even for "hello" — the base was required
        // before the message was even looked at.
        $base = $widget->knowledge_base_id ? $widget->knowledgeBase : null;
        $policy = $base ? $behavior->knowledgePolicy : KnowledgePolicy::Off;

        if (! $this->knowledge->shouldRetrieve($policy, $intent)) {
            return $this->conversationalReply($conversation, $behavior, $intent, $policy);
        }

        // Retrieval searches for the rewritten text; generation still answers
        // the customer's actual words. A follow-up like "how much does it
        // cost?" carries no subject on its own and would retrieve nothing.
        $searchText = $this->rewriter->rewrite($question, $conversation);
        $outcome = $this->retrieval->retrieve($this->queryFor($base, $searchText), $base);
        $strong = $this->knowledge->isEvidenceStrong($outcome->topScore(), $policy);

        if ($outcome->isEmpty() || ! $strong) {
            // Strict mode refuses; optional mode is allowed to keep talking,
            // because a customer asking something the knowledge base does not
            // cover still deserves an answer to the part of their message that
            // is conversational.
            if ($this->knowledge->mustRefuseWithoutEvidence($policy, $intent)) {
                return ResponseResult::insufficientKnowledge(
                    $this->noAnswerMessage($widget, $behavior),
                    needsHandoff: (bool) $widget->handoff_on_no_answer,
                    metadata: ['retrieval_log_uuid' => $outcome->logUuid, 'retrieval_top_score' => $outcome->topScore()],
                );
            }

            if ($outcome->isEmpty()) {
                return $this->conversationalReply($conversation, $behavior, $intent, $policy, $outcome->logUuid);
            }
        }

        $answer = $this->answers->answer(
            $outcome,
            $question,
            $behavior->styleInstruction(),
            // Only ask for markers when the profile actually renders them.
            // Otherwise they would be generated and then stripped, and
            // stripping is lossy in a way not generating them is not.
            inlineCitations: ! $behavior->hidesInlineCitations(),
            history: $this->history($conversation),
        );
        $text = trim((string) ($answer['answer'] ?? ''));

        if ($text === '') {
            return ResponseResult::insufficientKnowledge(
                $this->noAnswerMessage($widget, $behavior),
                needsHandoff: (bool) $widget->handoff_on_no_answer,
                metadata: ['retrieval_log_uuid' => $outcome->logUuid],
            );
        }

        $citations = (array) ($answer['sources_used'] ?? []);
        $text = $this->citations->apply($text, $behavior, $citations);
        $inspection = $this->quality->inspect($text);

        if (! $inspection['ok']) {
            return ResponseResult::blocked(
                $this->noAnswerMessage($widget, $behavior),
                $inspection['reasons'],
                ['retrieval_log_uuid' => $outcome->logUuid, 'generated_by' => $answer['generated_by'] ?? null],
            );
        }

        $this->recordRun($conversation, $answer);

        return ResponseResult::answered(
            $text,
            $this->knowledge->confidenceFor($outcome->topScore(), true),
            knowledgeUsed: true,
            citations: $citations,
            metadata: [
                'generated_by' => $answer['generated_by'] ?? null,
                'model' => $answer['model'] ?? null,
                'retrieval_log_uuid' => $outcome->logUuid,
                'retrieval_top_score' => $outcome->topScore(),
                'sources_used' => $this->citations->forDisplay($citations, $behavior),
            ],
        );
    }

    /**
     * The reply for a message that needs no lookup.
     *
     * For pure smalltalk this is deterministic and free — no retrieval, no
     * model call. For anything else the widget engine has no generator that
     * can hold a conversation without a knowledge base, so it declines rather
     * than pretending: the honest outcome is that this engine cannot answer,
     * and the orchestrator's failure counter is what escalates it. Workspaces
     * that want conversational replies without a knowledge base deploy an
     * Agent, which can.
     */
    private function conversationalReply(
        Conversation $conversation,
        BotBehaviorProfile $behavior,
        CustomerIntent $intent,
        KnowledgePolicy $policy,
        ?string $retrievalLogUuid = null,
    ): ResponseResult {
        $metadata = array_filter([
            'generated_by' => 'intent_router',
            'retrieval_log_uuid' => $retrievalLogUuid,
        ]);

        if ($reply = $this->router->deterministicReply($intent)) {
            $text = $intent === CustomerIntent::Greeting ? $behavior->greetingFor($reply) : $reply;

            return ResponseResult::answered($text, $this->knowledge->confidenceFor(null, false), metadata: $metadata);
        }

        return ResponseResult::insufficientKnowledge(
            $behavior->noAnswerMessage(),
            needsHandoff: true,
            metadata: $metadata + ['reason' => $policy === KnowledgePolicy::Off ? 'no_knowledge_base' : 'no_generator_for_intent'],
        );
    }

    /**
     * The last few turns before the message currently being answered, oldest
     * first — so the model can resolve "it"/"that"/"the second one" instead
     * of only ever seeing the latest message in isolation. The message being
     * answered is excluded; the caller passes it separately as the question.
     *
     * @return array<int, array{role: string, content: string}>
     */
    private function history(Conversation $conversation): array
    {
        return $conversation->messages()
            ->latest('id')
            ->skip(1)
            ->limit(8)
            ->get(['direction', 'body'])
            ->reverse()
            ->map(fn ($message) => [
                'role' => $message->direction === 'outbound' ? 'assistant' : 'user',
                'content' => \Illuminate\Support\Str::limit(strip_tags((string) $message->body), 2000),
            ])
            ->values()
            ->all();
    }

    private function queryFor(KnowledgeBase $base, string $searchText): RetrievalQuery
    {
        return new RetrievalQuery(
            query: $searchText,
            knowledgeBaseIds: [$base->id],
            mode: $base->retrieval_mode ?? RetrievalMode::Hybrid,
            topK: $base->top_k ?? 5,
            candidatePool: $base->candidate_pool ?? 20,
            similarityThreshold: (float) ($base->similarity_threshold ?? 0.7),
            rerank: (bool) ($base->reranking_enabled ?? true),
            maxContextTokens: $base->max_context_tokens ?? 8000,
            channel: KnowledgeRetrievalLog::CHANNEL_WIDGET,
        );
    }

    /**
     * The widget's own no-answer copy still wins when it is set — it is
     * channel-specific wording ("leave us a message and we'll email you back")
     * that the behaviour profile has no way to express. The profile's
     * tone-aware fallback is used when the widget has nothing configured,
     * which is the case for every widget created before this field existed.
     */
    private function noAnswerMessage(WebChatWidget $widget, BotBehaviorProfile $behavior): string
    {
        return trim((string) $widget->no_answer_message) ?: $behavior->noAnswerMessage();
    }

    /**
     * Records what this answer cost against the conversation it answered.
     *
     * The widget's generation goes through `AIManager`, which logs to the
     * *central* platform usage table — operator-scoped, and with no notion of
     * a conversation. Without this row, per-conversation cost covered only
     * conversations an Agent answered, so a workspace running web chat alone
     * saw a cost of zero and a page that looked broken.
     *
     * Best-effort by design: an analytics row must never cost the visitor
     * their answer, which has already been generated by this point.
     *
     * @param  array<string, mixed>  $answer
     */
    private function recordRun(Conversation $conversation, array $answer): void
    {
        $usage = $answer['usage'] ?? null;

        // The extractive fallback makes no provider call, so there is nothing
        // to bill and no run to record.
        if (! is_array($usage)) {
            return;
        }

        try {
            Run::create([
                'feature' => 'widget_answer',
                'operation' => 'answer',
                'conversation_id' => $conversation->id,
                'provider' => $usage['provider'] ?? null,
                'model' => $usage['model'] ?? null,
                'status' => RunStatus::Completed,
                'started_at' => now()->subMilliseconds((int) ($usage['latency_ms'] ?? 0)),
                'finished_at' => now(),
                'latency_ms' => (int) ($usage['latency_ms'] ?? 0),
                'attempt_count' => 1,
                'input_token_count' => (int) ($usage['prompt_tokens'] ?? 0),
                'output_token_count' => (int) ($usage['completion_tokens'] ?? 0),
                'total_token_count' => (int) ($usage['total_tokens'] ?? 0),
                'estimated_cost' => (float) ($usage['estimated_cost'] ?? 0),
            ]);
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /**
     * Reopens and surfaces a conversation the bot could not answer.
     *
     * `unread_count` is what the Inbox badges, so an unanswered question
     * becomes visible work for a human instead of a silently-closed thread.
     *
     * Written through the query builder rather than a model instance on
     * purpose: the message insert runs `update(['message_count' =>
     * DB::raw(...)])`, which leaves an Expression object in the instance's
     * attributes, and saving it again risks re-persisting that raw expression
     * and double-incrementing the counter.
     */
    public function flagForHuman(Conversation $conversation): void
    {
        Conversation::query()->whereKey($conversation->id)->update([
            'status' => DB::raw("CASE WHEN status IN ('closed','resolved','snoozed') THEN 'open' ELSE status END"),
            'unread_count' => DB::raw('unread_count + 1'),
            'updated_at' => now(),
        ]);
    }

    /**
     * Whether an unanswered question on this widget should pull in a human.
     * Reads the widget's own switch, which predates the behaviour profile and
     * remains the channel-level control.
     */
    public function handsOffOnNoAnswer(WebChatWidget $widget): bool
    {
        return (bool) $widget->handoff_on_no_answer;
    }
}
