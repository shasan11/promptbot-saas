<?php

namespace App\Services\AI\Response;

use App\Enums\AI\AgentStatus;
use App\Enums\AI\CustomerIntent;
use App\Models\AI\Agent;
use App\Models\Channel\BotProfile;
use App\Models\User;
use App\Services\AI\TenantAgentRuntime;
use Throwable;

/**
 * Answers "what would my bot say to this?" using the real runtime.
 *
 * Deliberately not a frontend mock. A preview that composes its own prompt is
 * worse than no preview at all: an admin tunes their settings against it,
 * ships, and finds the live bot behaves differently. This runs the same intent
 * router, the same knowledge decision, the same layered prompt composition,
 * the same citation policy and the same quality validation that a customer
 * reply goes through — the only difference is that the result is returned to
 * the admin rather than posted to a conversation.
 *
 * There is no conversation, so there is no transcript, no query rewriting and
 * no escalation. Those are per-conversation concerns; the preview exists to
 * exercise *voice and policy*, which are not.
 */
class BehaviorPreviewService
{
    /**
     * Messages offered as one-click presets, each chosen to exercise a
     * different branch: no retrieval, retrieval, transcript-only, handoff.
     */
    public const PRESETS = [
        'Hi',
        'What is your refund policy?',
        'Can you explain that more simply?',
        'I need a human',
        'What does your Enterprise plan include?',
    ];

    public function __construct(
        private readonly CustomerIntentRouter $router,
        private readonly KnowledgeDecisionService $knowledge,
        private readonly CitationPolicyService $citations,
        private readonly ResponseQualityService $quality,
        private readonly ResponseInstructionComposer $composer,
        private readonly TenantAgentRuntime $runtime,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function preview(BotProfile $profile, string $message, ?User $actor = null): array
    {
        $behavior = BotBehaviorProfile::resolve($profile);
        $intent = $this->router->classify($message);
        $policy = $behavior->knowledgePolicy;

        $base = [
            'message' => $message,
            'intent' => $intent->value,
            'knowledge_policy' => $policy->value,
            'preview' => true,
        ];

        // Handoff and smalltalk are answered without a model call in
        // production, and the preview must show that — an admin who sees a
        // generated paragraph here would be previewing behaviour their
        // customers never get.
        if ($intent === CustomerIntent::HumanHandoffRequest) {
            return $base + [
                'status' => 'handoff',
                'text' => $behavior->escalateOnRequest
                    ? 'Of course — I am bringing a teammate into this conversation now.'
                    : 'I can keep helping here. What would you like to know?',
                'knowledge_used' => false,
                'generated_by' => 'intent_router',
                'note' => $behavior->escalateOnRequest
                    ? 'Handled without an AI call. The conversation is handed to a teammate immediately.'
                    : 'Handoff on request is switched off for this profile, so the bot keeps the conversation.',
            ];
        }

        if ($reply = $this->router->deterministicReply($intent)) {
            return $base + [
                'status' => 'answered',
                'text' => $intent === CustomerIntent::Greeting ? $behavior->greetingFor($reply) : $reply,
                'knowledge_used' => false,
                'generated_by' => 'intent_router',
                'note' => 'Handled without an AI call or a knowledge lookup.',
            ];
        }

        $agent = $this->previewAgent();

        if (! $agent) {
            return $base + [
                'status' => 'failed',
                'text' => '',
                'knowledge_used' => false,
                'note' => 'No active AI agent is available to generate a preview. Deploy an agent to see generated replies; routing, tone rules and knowledge policy above still apply.',
                'instructions' => $this->composer->compose($behavior, $policy, $intent),
            ];
        }

        $shouldRetrieve = $this->knowledge->shouldRetrieve($policy, $intent);

        try {
            $result = $this->runtime->chat(
                $agent,
                $message,
                $actor,
                feature: 'behavior_preview',
                operation: 'preview',
                knowledgeGrounding: $shouldRetrieve,
                context: GenerationContext::forPreview($behavior, $intent),
            );
        } catch (Throwable $exception) {
            report($exception);

            return $base + [
                'status' => 'failed',
                'text' => $behavior->noAnswerMessage(),
                'knowledge_used' => false,
                'note' => 'The AI provider could not be reached. The fallback wording above is what a customer would see.',
            ];
        }

        if ($result['insufficient_knowledge'] ?? false) {
            return $base + [
                'status' => 'insufficient_knowledge',
                'text' => $behavior->noAnswerMessage(),
                'knowledge_used' => false,
                'note' => 'Knowledge policy is set to "only answer from verified knowledge" and nothing matched, so the bot declines rather than guessing.',
            ];
        }

        $citations = (array) ($result['citations'] ?? []);
        $text = $this->citations->apply((string) ($result['text'] ?? ''), $behavior, $citations);
        $inspection = $this->quality->inspect($text);

        return $base + [
            'status' => $inspection['ok'] ? 'answered' : 'blocked',
            'text' => $inspection['ok'] ? $text : $behavior->noAnswerMessage(),
            'knowledge_used' => (bool) ($result['knowledge_used'] ?? false),
            'sources' => $this->citations->forDisplay($citations, $behavior),
            'generated_by' => 'agent',
            'latency_ms' => $result['latency_ms'] ?? null,
            'quality_reasons' => array_map(fn (string $reason) => $this->quality->explain($reason), $inspection['reasons']),
            'note' => $shouldRetrieve
                ? 'Knowledge was looked up for this message because it asks for a business-specific fact.'
                : 'No knowledge lookup was needed for this message.',
        ];
    }

    /**
     * An agent to generate the preview with.
     *
     * The preview is of the *profile*, not of a particular agent — the profile
     * supplies voice and policy, and the agent only supplies a provider and a
     * knowledge scope. The oldest active agent is a stable, predictable choice;
     * picking a different one between two previews would make the feature look
     * non-deterministic for reasons the admin cannot see.
     */
    private function previewAgent(): ?Agent
    {
        return Agent::query()
            ->where('status', AgentStatus::Active)
            ->with('providerConfig')
            ->orderBy('id')
            ->first();
    }
}
