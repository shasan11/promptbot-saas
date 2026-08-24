<?php

namespace App\Services\AI\Response;

use App\Enums\AI\KnowledgePolicy;
use App\Models\AI\Agent;
use App\Models\Channel\BotProfile;
use Illuminate\Support\Str;

/**
 * The behaviour actually in force for one reply, after precedence is applied.
 *
 * Two configurations describe how a bot should sound and neither is complete
 * on its own: the channel's `BotProfile` (the business voice — the same
 * wherever the bot runs) and the answering `Agent` (its role, its security
 * posture, and any style notes its author wrote into `system_instructions`).
 * Before this class existed the Agent path read only the Agent and the widget
 * path read only the profile, which is why enabling an autonomous Agent made
 * the same workspace's bot start speaking completely differently.
 *
 * Precedence, highest first:
 *
 *   1. Platform safety rules      — not represented here; applied
 *                                   unconditionally by the composer and never
 *                                   reachable from tenant configuration.
 *   2. Agent capability/security  — `require_citations` can only *tighten* the
 *                                   knowledge policy, never loosen it.
 *   3. Channel BotProfile         — tone, length, language, emoji, citations,
 *                                   clarification, handoff, examples.
 *   4. Agent style additions      — `system_instructions`, appended as
 *                                   supplementary guidance.
 *
 * The object is immutable and cheap: no queries, no I/O. It is safe to build
 * per message.
 */
final class BotBehaviorProfile
{
    /**
     * @param  array<int, string>  $preferredTerms
     * @param  array<int, string>  $avoidedTerms
     * @param  array<int, string>  $goodExamples
     * @param  array<int, string>  $badExamples
     * @param  array<int, string>  $supportedLanguages
     */
    private function __construct(
        public readonly string $tone,
        public readonly string $responseLength,
        public readonly string $formattingMode,
        public readonly bool $autoLists,
        public readonly string $emojiPolicy,
        public readonly string $languagePolicy,
        public readonly string $defaultLanguage,
        public readonly array $supportedLanguages,
        public readonly string $greetingStyle,
        public readonly ?string $greetingMessage,
        public readonly KnowledgePolicy $knowledgePolicy,
        public readonly string $citationDisplay,
        public readonly string $clarificationPolicy,
        public readonly string $handoffStyle,
        public readonly ?string $fallbackMessage,
        public readonly ?string $customVoiceInstructions,
        public readonly array $preferredTerms,
        public readonly array $avoidedTerms,
        public readonly array $goodExamples,
        public readonly array $badExamples,
        public readonly string $salesBehavior,
        public readonly bool $escalateOnRequest,
        public readonly int $escalateAfterFailures,
        public readonly ?int $escalationTeamId,
        public readonly ?string $agentRole,
        public readonly ?string $agentStyleAdditions,
    ) {}

    /**
     * Builds the effective behaviour for a channel profile and, optionally,
     * the Agent that is answering.
     */
    public static function resolve(?BotProfile $profile = null, ?Agent $agent = null): self
    {
        $profile ??= BotProfile::defaults();
        $defaults = BotProfile::defaultAttributes();

        $value = static fn (string $key) => filled($profile->{$key}) ? $profile->{$key} : $defaults[$key];

        return new self(
            tone: (string) $value('tone'),
            responseLength: (string) $value('response_length'),
            formattingMode: (string) $value('formatting_mode'),
            // A boolean read through `filled()` would treat false as absent,
            // so it is taken directly with a null-coalesce instead.
            autoLists: (bool) ($profile->auto_lists ?? $defaults['auto_lists']),
            emojiPolicy: (string) $value('emoji_policy'),
            languagePolicy: $profile->languagePolicy(),
            defaultLanguage: (string) $value('default_language'),
            supportedLanguages: self::strings($profile->supported_languages),
            greetingStyle: (string) $value('greeting_style'),
            greetingMessage: self::text($profile->greeting_message),
            knowledgePolicy: self::knowledgePolicyFor($profile, $agent),
            citationDisplay: (string) $value('citation_display'),
            clarificationPolicy: (string) $value('clarification_policy'),
            handoffStyle: (string) $value('handoff_style'),
            fallbackMessage: self::text($profile->fallback_message),
            customVoiceInstructions: self::text($profile->custom_voice_instructions, BotProfile::MAX_CUSTOM_INSTRUCTIONS),
            preferredTerms: self::strings($profile->preferred_terms, BotProfile::MAX_TERMS, BotProfile::MAX_TERM_LENGTH),
            avoidedTerms: self::strings($profile->avoided_terms, BotProfile::MAX_TERMS, BotProfile::MAX_TERM_LENGTH),
            goodExamples: self::strings($profile->good_response_examples, BotProfile::MAX_EXAMPLES, BotProfile::MAX_EXAMPLE_LENGTH),
            badExamples: self::strings($profile->bad_response_examples, BotProfile::MAX_EXAMPLES, BotProfile::MAX_EXAMPLE_LENGTH),
            salesBehavior: (string) $value('sales_behavior'),
            escalateOnRequest: (bool) ($profile->escalate_on_request ?? $defaults['escalate_on_request']),
            escalateAfterFailures: (int) ($profile->escalate_after_failures ?? $defaults['escalate_after_failures']),
            escalationTeamId: $profile->escalation_team_id,
            agentRole: self::text($agent?->purpose ?: $agent?->description),
            // Lowest-precedence layer: the Agent author's own style notes.
            // Length-capped for the same reason the profile's are.
            agentStyleAdditions: self::text($agent?->system_instructions, BotProfile::MAX_CUSTOM_INSTRUCTIONS),
        );
    }

    /**
     * The knowledge policy in force, taking the stricter of what the profile
     * asks for and what the Agent's security settings require.
     *
     * `require_citations` is an Agent security control, so it sits above the
     * channel profile in precedence: a workspace cannot loosen an Agent that
     * was deliberately configured to answer only from verified sources by
     * attaching a chattier profile to the channel. Tightening in the other
     * direction is allowed, because tightening is always the safe direction.
     */
    private static function knowledgePolicyFor(BotProfile $profile, ?Agent $agent): KnowledgePolicy
    {
        $requested = $profile->knowledgePolicy();

        if ($agent?->require_citations) {
            return KnowledgePolicy::Required;
        }

        return $requested;
    }

    /** @param  mixed  $value */
    private static function text($value, ?int $limit = null): ?string
    {
        $text = trim((string) ($value ?? ''));

        if ($text === '') {
            return null;
        }

        return $limit ? Str::limit($text, $limit, '') : $text;
    }

    /**
     * @param  mixed  $value
     * @return array<int, string>
     */
    private static function strings($value, int $maxItems = 50, int $maxLength = 500): array
    {
        if (! is_array($value)) {
            return [];
        }

        $items = [];

        foreach ($value as $item) {
            if (! is_scalar($item)) {
                continue;
            }

            $text = trim((string) $item);

            if ($text !== '') {
                $items[] = Str::limit($text, $maxLength, '');
            }
        }

        return array_slice(array_values(array_unique($items)), 0, $maxItems);
    }

    // ---- Derived instruction fragments ---------------------------------
    //
    // Each of these renders one setting as a sentence. They live here rather
    // than in the composer so that the widget's `styleInstruction()` (a plain
    // string handed to KnowledgeAnswerService) and the Agent path's layered
    // prompt are guaranteed to describe the same behaviour.

    public function toneInstruction(): string
    {
        return match ($this->tone) {
            'friendly' => 'Write warmly and personably, like a helpful colleague.',
            'casual' => 'Write casually and conversationally, using plain everyday language.',
            'empathetic' => 'Acknowledge how the customer feels before answering, and write with genuine warmth and patience.',
            'custom' => 'Follow the workspace voice instructions below for tone.',
            default => 'Write in a professional, courteous tone.',
        };
    }

    public function lengthInstruction(): string
    {
        return match ($this->responseLength) {
            'very_short' => 'Answer in a single short sentence wherever possible. Never pad.',
            'short' => 'Answer in one or two sentences. Never pad.',
            'detailed' => 'Give a thorough answer, including relevant caveats and next steps.',
            default => 'Keep the answer brief but complete — usually two to four sentences.',
        };
    }

    public function formattingInstruction(): string
    {
        if ($this->formattingMode === 'plain') {
            return 'Reply in plain prose only. Do not use Markdown, bullet characters, headings or code fences.';
        }

        $base = 'You may use light Markdown — bold, italics, links, inline code and fenced code blocks — which the customer sees rendered, not as raw symbols. Do not use headings; a chat reply is not a document.';

        return $this->autoLists
            ? $base.' Use a short bulleted or numbered list when the answer genuinely has several parts, and prose otherwise.'
            : $base.' Prefer prose; avoid lists unless the customer explicitly asked for one.';
    }

    public function emojiInstruction(): string
    {
        return match ($this->emojiPolicy) {
            'rare' => 'Emojis are allowed very sparingly — at most one, and only when it genuinely adds warmth.',
            'moderate' => 'A small number of emojis is welcome where they add warmth. Never more than two in a reply.',
            default => 'Do not use emojis.',
        };
    }

    public function languageInstruction(): string
    {
        return match ($this->languagePolicy) {
            'fixed' => "Always reply in {$this->defaultLanguage}, regardless of the language the customer wrote in.",
            'multilingual' => $this->supportedLanguages === []
                ? "Reply in the customer's language when you can, otherwise in {$this->defaultLanguage}."
                : 'Reply in the customer\'s language when it is one of: '.implode(', ', $this->supportedLanguages).". Otherwise reply in {$this->defaultLanguage}.",
            default => "Reply in the same language the customer wrote in. If you cannot determine it, use {$this->defaultLanguage}.",
        }
        .' Keep product names, URLs, identifiers, codes and numbers exactly as they are — never translate them.';
    }

    public function clarificationInstruction(): string
    {
        return match ($this->clarificationPolicy) {
            'ask_when_uncertain' => 'If the request is ambiguous in a way that changes the answer, ask one short clarifying question instead of guessing.',
            'strict' => 'Ask a clarifying question whenever the request could reasonably mean more than one thing. Do not answer an ambiguous request.',
            default => 'Answer the most likely reading of an ambiguous request, say which reading you assumed, and offer to clarify. Ask a question only when no reading is answerable.',
        };
    }

    public function salesInstruction(): string
    {
        return match ($this->salesBehavior) {
            'soft_recommendations' => 'You may gently mention a plan or product that fits what the customer described, once, after answering their actual question.',
            'product_suggestions' => 'You may recommend products or plans that fit the customer\'s described need, provided every claim about them is supported by verified knowledge.',
            default => 'Do not upsell, cross-sell or recommend purchases. Answer the support question that was asked.',
        };
    }

    /**
     * The compact one-line style guidance handed to `KnowledgeAnswerService`,
     * which takes a single string rather than layered instructions.
     */
    public function styleInstruction(): string
    {
        return implode(' ', array_filter([
            $this->toneInstruction(),
            $this->lengthInstruction(),
            $this->formattingInstruction(),
            $this->emojiPolicy === 'never' ? null : $this->emojiInstruction(),
            $this->languageInstruction(),
            $this->customVoiceInstructions,
        ]));
    }

    /**
     * The greeting used for a deterministic hello, honouring greeting style.
     *
     * Returns null when the profile has nothing to say about greetings, so the
     * caller keeps the router's neutral default rather than being handed an
     * empty string to send.
     */
    public function greetingFor(string $fallback): string
    {
        if ($this->greetingStyle === 'custom' && $this->greetingMessage !== null) {
            return $this->greetingMessage;
        }

        return match ($this->greetingStyle) {
            'formal' => 'Good day. How may I assist you?',
            'friendly' => 'Hey there! What can I help you with today?',
            default => $fallback,
        };
    }

    /**
     * What the bot says when it has nothing verified to offer.
     *
     * A tenant override wins; otherwise the wording follows the tone so a
     * casual bot does not suddenly turn stiff at the exact moment it is
     * delivering bad news.
     */
    public function noAnswerMessage(): string
    {
        if ($this->fallbackMessage !== null) {
            return $this->fallbackMessage;
        }

        $apology = match ($this->tone) {
            'casual', 'friendly' => "I'm not totally sure about that one, and I don't want to guess.",
            'empathetic' => "I'm sorry — I don't have anything verified on that, and I'd rather not guess and risk misleading you.",
            default => "I don't have enough verified information to answer that accurately.",
        };

        $offer = $this->escalateOnRequest
            ? match ($this->tone) {
                'casual', 'friendly' => 'Want me to get a teammate involved?',
                default => 'Would you like me to connect you with our team?',
            }
        : 'Please let me know if there is anything else I can help with.';

        return $apology.' '.$offer;
    }

    /** True when customers should never see inline `[1]`-style markers. */
    public function hidesInlineCitations(): bool
    {
        return $this->citationDisplay !== 'inline';
    }

    /** True when a "Sources" affordance should accompany a grounded answer. */
    public function showsSourceList(): bool
    {
        return in_array($this->citationDisplay, ['sources', 'inline'], true);
    }

    /**
     * The observability snapshot recorded against each reply. Deliberately
     * settings-only — no customer text, no tenant free-text, nothing that
     * would duplicate sensitive content into a metadata column.
     *
     * @return array<string, mixed>
     */
    public function toMetadata(): array
    {
        return [
            'tone' => $this->tone,
            'response_length' => $this->responseLength,
            'formatting_mode' => $this->formattingMode,
            'language_policy' => $this->languagePolicy,
            'knowledge_policy' => $this->knowledgePolicy->value,
            'citation_display' => $this->citationDisplay,
            'clarification_policy' => $this->clarificationPolicy,
            'handoff_style' => $this->handoffStyle,
            'sales_behavior' => $this->salesBehavior,
            'has_custom_voice' => $this->customVoiceInstructions !== null,
            'good_example_count' => count($this->goodExamples),
            'bad_example_count' => count($this->badExamples),
        ];
    }
}
