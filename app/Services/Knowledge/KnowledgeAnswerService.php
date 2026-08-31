<?php

namespace App\Services\Knowledge;

use App\Enums\AI\AIPurpose;
use App\Services\AI\AIFeatureManager;
use App\Services\AI\AIManager;
use App\Services\AI\Data\ChatMessage;
use App\Services\AI\Data\ChatRequest;
use App\Services\AI\Exceptions\AIException;
use App\Services\Knowledge\Data\RetrievalHit;
use App\Services\Knowledge\Data\RetrievalOutcome;

/**
 * Turns a retrieval outcome into an answer for the human asking the question.
 *
 * Real generation (a chat-model call grounded in the retrieved context) is
 * used whenever the platform has AI enabled, the `knowledge_answers` feature
 * is on, and — for tenant-originated requests — the platform owner has
 * allowed tenant AI access. Otherwise this degrades to a purely extractive
 * preview stitched from the top chunks, which needs no AI configuration at
 * all. Callers never see the difference in shape, only `generated_by`.
 */
class KnowledgeAnswerService
{
    private const FEATURE_KEY = 'knowledge_answers';

    public function __construct(
        private readonly AIManager $ai,
        private readonly AIFeatureManager $features,
    ) {}

    /**
     * @param  string|null  $styleInstruction  Tone/length guidance from the
     *                                         channel's bot profile. Appended
     *                                         rather than replacing the system
     *                                         prompt, so a tenant can adjust
     *                                         voice without being able to
     *                                         weaken the grounding and
     *                                         anti-fabrication rules.
     * @param  bool  $inlineCitations  Whether the surface receiving this answer
     *                                 can render `[1]`-style markers. False for
     *                                 every customer channel by default: the
     *                                 markers were being generated here and
     *                                 regex-stripped downstream, which mangled
     *                                 punctuation and occasionally left orphan
     *                                 brackets. Not asking for them is both
     *                                 cleaner and one fewer lossy step.
     * @param  array<int, array{role: string, content: string}>  $history  Prior
     *                                 turns, oldest first, role `user`/`assistant`.
     *                                 Without this the model answers a follow-up
     *                                 like "how much does it cost?" with no idea
     *                                 what "it" refers to, even though retrieval
     *                                 itself was already rewritten with context.
     * @return array<string, mixed>
     */
    public function answer(RetrievalOutcome $outcome, string $question, ?string $styleInstruction = null, bool $inlineCitations = true, array $history = []): array
    {
        if ($outcome->isEmpty()) {
            return [
                'answer' => 'I could not find enough matching knowledge to answer this safely.',
                'confidence' => 'low',
                'sources_used' => [],
                'generated_by' => 'extractive',
            ];
        }

        if ($this->features->isEnabled(self::FEATURE_KEY)) {
            try {
                return $this->generate($outcome, $question, $styleInstruction, $inlineCitations, $history);
            } catch (AIException $exception) {
                report($exception);
                // Fall through to the extractive preview — a broken provider
                // must never take the whole playground/answer surface down.
            }
        }

        return $this->extractive($outcome, $this->features->isEnabled(self::FEATURE_KEY)
            ? 'AI generation failed; showing an extractive preview instead.'
            : 'Preview is grounded only in retrieved excerpts and does not call a chat model.');
    }

    /**
     * @param  array<int, array{role: string, content: string}>  $history
     * @return array<string, mixed>
     */
    private function generate(RetrievalOutcome $outcome, string $question, ?string $styleInstruction = null, bool $inlineCitations = true, array $history = []): array
    {
        $messages = [
            new ChatMessage('system', trim($this->systemPrompt($inlineCitations).($styleInstruction ? "\n\nStyle for this workspace:\n".$styleInstruction : ''))),
        ];

        // Real prior turns, not a flattened transcript, so the model can
        // actually resolve "it"/"that"/"the second one" against what was
        // said rather than guessing from the rewritten search query alone.
        foreach ($history as $turn) {
            $role = ($turn['role'] ?? '') === 'assistant' ? 'assistant' : 'user';
            $content = trim((string) ($turn['content'] ?? ''));

            if ($content !== '') {
                $messages[] = new ChatMessage($role, $content);
            }
        }

        $messages[] = new ChatMessage('user', "Context:\n{$outcome->context}\n\nQuestion: {$question}");

        $result = $this->ai->forPurpose(AIPurpose::RagAnswer)->chat(new ChatRequest(
            messages: $messages,
            // 0.2 read as near-extractive in practice — the model leaned on
            // copying the context's own wording instead of paraphrasing it.
            // 0.5 gives it room to write a natural, conversational sentence
            // while the system prompt's explicit "never invent" / "cite
            // everything" rules keep it grounded; the risk knob here is
            // phrasing, not facts.
            temperature: 0.5,
            // 700 clipped multi-part or genuinely detailed answers. 1500
            // gives real headroom without inviting padding — the system
            // prompt's own "keep it short" instruction still governs length.
            maxTokens: 1500,
        ));

        return [
            'answer' => trim($result->content),
            'confidence' => $this->confidenceFor($outcome),
            'sources_used' => $outcome->citations(),
            'generated_by' => 'ai',
            'model' => $result->model,
            // What this answer cost, handed back so the caller can record it
            // against the conversation it answered. The provider call itself
            // is already logged centrally, but that log is operator-scoped and
            // knows nothing about conversations — so a workspace asking "what
            // did answering this customer cost?" had no way to find out for
            // anything the widget answered.
            'usage' => [
                'provider' => $result->provider,
                'model' => $result->model,
                'prompt_tokens' => $result->promptTokens,
                'completion_tokens' => $result->completionTokens,
                'total_tokens' => $result->totalTokens,
                'estimated_cost' => $result->estimatedCost,
                'latency_ms' => $result->latencyMs,
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function extractive(RetrievalOutcome $outcome, string $note): array
    {
        $sentences = [];
        $sources = [];

        foreach (array_slice($outcome->hits, 0, 3) as $index => $hit) {
            /** @var RetrievalHit $hit */
            $citation = $hit->chunk->citation();
            $sources[] = array_merge($citation, ['rank' => $index + 1, 'score' => round($hit->finalScore, 5)]);

            $text = trim(preg_replace('/\s+/', ' ', $hit->chunk->content) ?? '');
            $firstSentence = preg_split('/(?<=[.!?])\s+/', $text, 2)[0] ?? $text;

            if ($firstSentence !== '') {
                $sentences[] = rtrim($firstSentence, '.').' ['.($index + 1).']';
            }
        }

        return [
            'answer' => $sentences
                ? implode(' ', $sentences)
                : 'The retrieved sources matched, but there was no concise text to preview.',
            'confidence' => $this->confidenceFor($outcome),
            'sources_used' => $sources,
            'generated_by' => 'extractive',
            'note' => $note,
        ];
    }

    private function confidenceFor(RetrievalOutcome $outcome): string
    {
        $topScore = $outcome->topScore() ?? 0.0;

        return $topScore >= 0.75 ? 'high' : ($topScore >= 0.45 ? 'medium' : 'low');
    }

    private function systemPrompt(bool $inlineCitations = true): string
    {
        $prompt = <<<'PROMPT'
            You are a warm, professional customer support agent. You are talking
            directly to a customer, not summarizing a document for a colleague.

            How to write:
            - Answer in your own natural words. Never copy or paste sentences
              verbatim from the reference material below, and never reproduce its
              headings, titles, version numbers, or any other document formatting
              — the customer should never see anything that reveals the answer
              came from a document at all.
            - Write like you would speak: plain sentences, a friendly and concise
              tone, no bullet-dump of everything the reference material says.
              Answer only what was asked.
            - Keep it short. One or two sentences for a simple question. Use a
              short list only when the question genuinely calls for one (e.g.
              "what are my options").
            - If the customer's message asks more than one distinct question,
              or bundles a request in with a question, address every part of
              it — do not answer only the first thing they asked and drop the
              rest. Use conversation history above to resolve anything the
              latest message refers to but does not restate (a pronoun, "the
              second one," "that plan," and similar).

            What you may claim:
            - Only state facts that are actually supported by the reference
              material. Never invent details, prices, policies, dates, or
              capabilities.
            - If the reference material does not answer the question, say so
              plainly and suggest the customer wait for a human teammate — do not
              guess or pad the answer with unrelated material.

            Citations:
            {{CITATIONS}}

            Never mention "the context," "the provided material," "excerpts," or
            any other system/internal detail — just answer like a person who
            already knows the answer.
            PROMPT;

        // Asking for markers a surface cannot render was the root of the
        // "[1]" bug: they were generated here and stripped downstream, and
        // stripping is lossy. When the caller says the surface has no way to
        // present them, they are simply never produced.
        return str_replace('{{CITATIONS}}', $inlineCitations
            ? "- Cite the source of each claim inline using [1], [2], etc., matching\n"
                ."  the order excerpts appear in the reference material. Citations\n"
                .'  support the sentence; they are not the sentence.'
            : "- Do not write citation markers such as [1] or [2]. Source attribution\n"
                .'  is handled outside your reply.', $prompt);
    }
}
