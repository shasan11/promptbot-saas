<?php

namespace App\Models\Channel;

use App\Enums\AI\KnowledgePolicy;
use App\Models\Concerns\HasPublicUuid;
use App\Models\Team;
use App\Models\User;
use App\Services\AI\Response\BotBehaviorProfile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * How a bot behaves — independent of which channel it is answering on.
 *
 * A channel with no profile attached uses the defaults declared here, which
 * are the values that were previously hardcoded in the reply orchestrator.
 * That keeps every existing channel behaving exactly as it did before this
 * table existed, and makes attaching a profile a purely additive act.
 *
 * This model is the *storage* of behaviour. The runtime never reads it
 * directly: `BotBehaviorProfile::resolve()` merges it with the answering
 * Agent's own settings and applies the precedence rules, and that value
 * object is what reaches prompt composition. Keeping the merge out of here
 * is what stops "which tone wins?" from being answered differently by each
 * caller.
 */
class BotProfile extends Model
{
    use HasPublicUuid;

    public const TONES = ['professional', 'friendly', 'casual', 'empathetic', 'custom'];

    public const RESPONSE_LENGTHS = ['very_short', 'short', 'balanced', 'detailed'];

    public const LANGUAGE_POLICIES = ['match_customer', 'fixed', 'multilingual'];

    public const FORMATTING_MODES = ['plain', 'rich'];

    public const EMOJI_POLICIES = ['never', 'rare', 'moderate'];

    public const GREETING_STYLES = ['default', 'formal', 'friendly', 'custom'];

    public const CITATION_DISPLAYS = ['hidden', 'sources', 'inline'];

    public const CLARIFICATION_POLICIES = ['ask_when_uncertain', 'best_effort', 'strict'];

    public const HANDOFF_STYLES = ['immediate', 'after_failures', 'ask_first'];

    public const SALES_BEHAVIORS = ['support_only', 'soft_recommendations', 'product_suggestions'];

    /**
     * Caps on tenant-supplied free text that ends up inside a system prompt.
     *
     * Unbounded examples would let a profile out-weigh every platform rule
     * simply by being longer than them, which is prompt injection with extra
     * steps — the tenant is trusted, but "trusted" is not the same as
     * "allowed unlimited room in the safety layer".
     */
    public const MAX_EXAMPLES = 5;

    public const MAX_EXAMPLE_LENGTH = 400;

    public const MAX_TERMS = 20;

    public const MAX_TERM_LENGTH = 60;

    public const MAX_CUSTOM_INSTRUCTIONS = 2000;

    protected $fillable = [
        'name', 'greeting_style', 'greeting_message',
        'tone', 'response_length', 'formatting_mode', 'auto_lists', 'emoji_policy',
        'language_policy', 'default_language', 'supported_languages',
        'custom_voice_instructions', 'preferred_terms', 'avoided_terms',
        'knowledge_policy', 'citation_display', 'clarification_policy',
        'escalate_on_request', 'escalate_after_failures', 'escalate_on_negative_sentiment',
        'escalate_on_risk_flags', 'escalation_team_id', 'handoff_style', 'fallback_message',
        'good_response_examples', 'bad_response_examples', 'sales_behavior',
        'is_default', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'escalate_on_request' => 'boolean',
            'escalate_on_negative_sentiment' => 'boolean',
            'escalate_on_risk_flags' => 'boolean',
            'auto_lists' => 'boolean',
            'is_default' => 'boolean',
            'escalate_after_failures' => 'integer',
            'supported_languages' => 'array',
            'preferred_terms' => 'array',
            'avoided_terms' => 'array',
            'good_response_examples' => 'array',
            'bad_response_examples' => 'array',
        ];
    }

    /**
     * The behaviour a channel without an attached profile gets. Mirrors the
     * column defaults so "no profile" and "a freshly created profile" behave
     * identically — a difference between those two would be invisible in the
     * UI and very confusing to debug.
     */
    public static function defaults(): self
    {
        return new self(static::defaultAttributes());
    }

    /** @return array<string, mixed> */
    public static function defaultAttributes(): array
    {
        return [
            'name' => 'Default',
            'greeting_style' => 'default',
            'greeting_message' => null,
            'tone' => 'professional',
            'response_length' => 'balanced',
            'formatting_mode' => 'rich',
            'auto_lists' => true,
            'emoji_policy' => 'never',
            'language_policy' => 'match_customer',
            'default_language' => 'en',
            'supported_languages' => [],
            'custom_voice_instructions' => null,
            'preferred_terms' => [],
            'avoided_terms' => [],
            // Optional, never required. Defaulting to required would recreate
            // the forced-RAG behaviour this profile exists to make optional.
            'knowledge_policy' => KnowledgePolicy::Optional->value,
            'citation_display' => 'hidden',
            'clarification_policy' => 'best_effort',
            'escalate_on_request' => true,
            'escalate_after_failures' => 2,
            'escalate_on_negative_sentiment' => true,
            'escalate_on_risk_flags' => true,
            'handoff_style' => 'immediate',
            'fallback_message' => null,
            'good_response_examples' => [],
            'bad_response_examples' => [],
            'sales_behavior' => 'support_only',
        ];
    }

    /**
     * The profile a channel with none attached should use, if the workspace
     * nominated one.
     *
     * Deliberately not memoised in a static: this runs inside queue workers
     * that switch tenants between jobs, and a cached profile would be answered
     * from the wrong tenant's database. The table holds a handful of rows, so
     * the query is not worth that risk.
     */
    public static function workspaceDefault(): ?self
    {
        return static::query()->where('is_default', true)->first();
    }

    public function channels(): HasMany
    {
        return $this->hasMany(Channel::class);
    }

    public function escalationTeam(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'escalation_team_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * The knowledge policy this profile asks for.
     *
     * Reads through `tryFrom` rather than an enum cast because rows written
     * before the column existed carry null, and a cast would surface that as
     * a hard failure inside a queue worker mid-reply.
     */
    public function knowledgePolicy(): KnowledgePolicy
    {
        return KnowledgePolicy::tryFrom((string) $this->knowledge_policy) ?? KnowledgePolicy::Optional;
    }

    /**
     * Language policy, normalising the pre-migration `always_default` value.
     *
     * Kept as a read-time fallback as well as a migration rewrite: a workspace
     * restoring an old database backup should not get an empty policy.
     */
    public function languagePolicy(): string
    {
        $policy = (string) ($this->language_policy ?: 'match_customer');

        return $policy === 'always_default' ? 'fixed' : $policy;
    }

    /**
     * Style guidance in plain instruction form.
     *
     * Retained because `KnowledgeAnswerService` has taken this as its style
     * argument since before the profile had any other fields. It now delegates
     * to the same composer the Agent path uses, so the two cannot drift.
     */
    public function styleInstruction(): string
    {
        return BotBehaviorProfile::resolve($this)->styleInstruction();
    }
}
