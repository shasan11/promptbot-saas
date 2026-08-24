<?php

namespace App\Services\AI\Response;

use App\Enums\AI\CustomerIntent;
use App\Enums\AI\KnowledgePolicy;
use App\Enums\AI\ResponseStatus;

/**
 * One customer reply, normalised.
 *
 * Every path that can answer a customer — the widget's knowledge-only
 * generator, an autonomous Agent, and the deterministic smalltalk shortcut —
 * used to return something different: a bool, an array with ad-hoc keys, or a
 * bare string. Callers re-derived "did that work?" from whichever shape they
 * happened to receive, which is why an empty answer and a successful answer
 * were indistinguishable to the escalation counter.
 *
 * Providers are not asked to emit this natively. Forcing JSON out of every
 * model would make streaming brittle for no gain; instead each execution path
 * normalises into this DTO at its edge.
 *
 * `text` is the only field a customer ever sees. Everything else exists for
 * escalation, analytics, quality review and debugging.
 */
final class ResponseResult
{
    /**
     * @param  array<int, array<string, mixed>>  $citations  Structured source
     *                                                       metadata. Retained
     *                                                       in full even when
     *                                                       the channel does
     *                                                       not display it.
     * @param  array<string, mixed>  $metadata
     */
    private function __construct(
        public readonly ResponseStatus $status,
        public readonly string $text,
        public readonly ?float $confidence = null,
        public readonly bool $knowledgeUsed = false,
        public readonly bool $needsHandoff = false,
        public readonly array $citations = [],
        public readonly array $metadata = [],
    ) {}

    /** @param array<int, array<string, mixed>> $citations */
    public static function answered(string $text, ?float $confidence = null, bool $knowledgeUsed = false, array $citations = [], array $metadata = []): self
    {
        return new self(ResponseStatus::Answered, $text, $confidence, $knowledgeUsed, false, $citations, $metadata);
    }

    public static function needsClarification(string $text, array $metadata = []): self
    {
        return new self(ResponseStatus::NeedsClarification, $text, metadata: $metadata);
    }

    /**
     * Required evidence was missing. Carries customer-facing wording so the
     * caller never has to invent it — and so the technical reason ("retrieval
     * outcome empty") stays in metadata where it belongs.
     */
    public static function insufficientKnowledge(string $text, bool $needsHandoff = true, array $metadata = []): self
    {
        return new self(ResponseStatus::InsufficientKnowledge, $text, 0.0, false, $needsHandoff, [], $metadata);
    }

    public static function handoff(string $text, string $reason, array $metadata = []): self
    {
        return new self(ResponseStatus::Handoff, $text, null, false, true, [], $metadata + ['handoff_reason' => $reason]);
    }

    public static function actionRequired(string $text, array $metadata = []): self
    {
        return new self(ResponseStatus::ActionRequired, $text, metadata: $metadata);
    }

    /**
     * Generated text failed safety or quality validation.
     *
     * `text` is intentionally the safe replacement wording, not the rejected
     * output — nothing downstream should be able to send the bad text by
     * reading the wrong field. The rejected content is not carried at all;
     * only the structured reasons are.
     *
     * @param  array<int, string>  $reasons
     */
    public static function blocked(string $safeText, array $reasons, array $metadata = []): self
    {
        return new self(ResponseStatus::Blocked, $safeText, null, false, true, [], $metadata + ['blocked_reasons' => array_values($reasons)]);
    }

    public static function failed(string $safeText, string $reason, array $metadata = []): self
    {
        return new self(ResponseStatus::Failed, $safeText, null, false, true, [], $metadata + ['failure_reason' => $reason]);
    }

    /** Returns a copy with the text replaced — used after citation cleanup. */
    public function withText(string $text): self
    {
        return new self($this->status, $text, $this->confidence, $this->knowledgeUsed, $this->needsHandoff, $this->citations, $this->metadata);
    }

    /** @param array<string, mixed> $metadata */
    public function withMetadata(array $metadata): self
    {
        return new self($this->status, $this->text, $this->confidence, $this->knowledgeUsed, $this->needsHandoff, $this->citations, array_merge($this->metadata, $metadata));
    }

    /** @param array<int, array<string, mixed>> $citations */
    public function withCitations(array $citations): self
    {
        return new self($this->status, $this->text, $this->confidence, $this->knowledgeUsed, $this->needsHandoff, $citations, $this->metadata);
    }

    /**
     * True when this result carries text that should actually be sent.
     *
     * A deliverable status is necessary but not sufficient — a "handoff"
     * result with empty text means the escalation itself is the response and
     * there is nothing to post.
     */
    public function isSendable(): bool
    {
        return $this->status->isDeliverable() && trim($this->text) !== '';
    }

    /**
     * The observability record for this reply.
     *
     * Carries identifiers, decisions and measurements — never the customer's
     * text and never the reply body, both of which already live on the
     * message row and would only be duplicated into a metadata column.
     *
     * @return array<string, mixed>
     */
    public function toMetadata(?CustomerIntent $intent = null, ?KnowledgePolicy $policy = null): array
    {
        return array_filter([
            'ai_generated' => true,
            'response_status' => $this->status->value,
            'customer_intent' => $intent?->value,
            'knowledge_policy' => $policy?->value,
            'knowledge_used' => $this->knowledgeUsed,
            'confidence' => $this->confidence,
            'needs_handoff' => $this->needsHandoff,
            'citation_count' => count($this->citations),
        ], static fn ($value) => $value !== null) + $this->metadata;
    }
}
