<?php

namespace App\Enums\AI;

/**
 * How hard a bot leans on verified workspace knowledge before it speaks.
 *
 * This replaces the previous `$ground = $operation === 'draft'` rule, which
 * conflated "this is a customer reply" with "this needs retrieval" and so
 * pushed every "hi", "thanks" and "what do you mean?" through the vector
 * store — producing document-dump answers to messages that had no factual
 * content to ground in the first place.
 *
 * The distinction that matters is not *who* is being answered, it is *what is
 * being claimed*. Business facts need evidence; conversation does not.
 */
enum KnowledgePolicy: string
{
    /** Never retrieve. For agents with no knowledge base, or pure-chat bots. */
    case Off = 'off';

    /**
     * Retrieve when the message looks like it needs workspace-specific facts.
     * The recommended default: ordinary conversation flows without a lookup,
     * and unsupported business facts are still refused.
     */
    case Optional = 'optional';

    /**
     * Factual answers must come from retrieved evidence or confirmed tool
     * results. With no evidence the bot returns an insufficient-knowledge
     * outcome rather than guessing.
     */
    case Required = 'required';

    public function label(): string
    {
        return match ($this) {
            self::Off => 'Never look anything up',
            self::Optional => 'Look things up when the question needs it',
            self::Required => 'Only answer from verified knowledge',
        };
    }

    /** True when retrieval must be attempted regardless of what was asked. */
    public function alwaysRetrieves(): bool
    {
        return $this === self::Required;
    }

    /**
     * True when an empty retrieval result should stop the answer rather than
     * fall through to a conversational reply.
     */
    public function refusesWithoutEvidence(): bool
    {
        return $this === self::Required;
    }

    /** @return array<int, string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * Reads the policy an existing Agent implies.
     *
     * `require_citations` was the only grounding switch Agents ever had, so
     * pre-migration Agents are mapped through it: citations required means the
     * workspace intended strict grounding, anything else gets the recommended
     * optional mode rather than being silently downgraded to Off.
     */
    public static function fromLegacyCitationFlag(bool $requiresCitations): self
    {
        return $requiresCitations ? self::Required : self::Optional;
    }
}
