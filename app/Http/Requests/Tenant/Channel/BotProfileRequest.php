<?php

namespace App\Http\Requests\Tenant\Channel;

use App\Enums\AI\KnowledgePolicy;
use App\Models\Channel\BotProfile;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BotProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user('tenant')?->can($this->isMethod('post') ? 'channels.create' : 'channels.update');
    }

    /**
     * The fields that existed before behaviour-and-voice stay `required`; the
     * ones added by it are `sometimes`.
     *
     * That asymmetry is deliberate backward compatibility. A workspace with
     * automation or a saved integration posting the original six-field payload
     * must keep working, and it will: an absent optional field is simply not
     * present in `validated()`, so `fill()` leaves the column at its migration
     * default on create and unchanged on update. Marking them required would
     * turn every pre-existing client into a 422.
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],

            // --- Voice ---
            'tone' => ['required', Rule::in(BotProfile::TONES)],
            'custom_voice_instructions' => ['nullable', 'string', 'max:'.BotProfile::MAX_CUSTOM_INSTRUCTIONS],
            // Capped in count and length, not because a workspace is untrusted,
            // but because every one of these strings is concatenated into a
            // system prompt: unbounded input could out-weigh the platform
            // safety layer simply by being longer than it.
            'preferred_terms' => ['nullable', 'array', 'max:'.BotProfile::MAX_TERMS],
            'preferred_terms.*' => ['string', 'max:'.BotProfile::MAX_TERM_LENGTH],
            'avoided_terms' => ['nullable', 'array', 'max:'.BotProfile::MAX_TERMS],
            'avoided_terms.*' => ['string', 'max:'.BotProfile::MAX_TERM_LENGTH],

            // --- Response style ---
            'response_length' => ['required', Rule::in(BotProfile::RESPONSE_LENGTHS)],
            'formatting_mode' => ['sometimes', Rule::in(BotProfile::FORMATTING_MODES)],
            'auto_lists' => ['boolean'],
            'emoji_policy' => ['sometimes', Rule::in(BotProfile::EMOJI_POLICIES)],

            // --- Language ---
            // `always_default` is still accepted so a client that has not been
            // reloaded since the rename does not start failing validation.
            'language_policy' => ['required', Rule::in([...BotProfile::LANGUAGE_POLICIES, 'always_default'])],
            'default_language' => ['required', 'string', 'max:12'],
            'supported_languages' => ['nullable', 'array', 'max:20'],
            'supported_languages.*' => ['string', 'max:12'],

            // --- Greeting ---
            'greeting_style' => ['sometimes', Rule::in(BotProfile::GREETING_STYLES)],
            'greeting_message' => ['nullable', 'string', 'max:500', 'required_if:greeting_style,custom'],

            // --- Knowledge & accuracy ---
            'knowledge_policy' => ['sometimes', Rule::in(KnowledgePolicy::values())],
            'citation_display' => ['sometimes', Rule::in(BotProfile::CITATION_DISPLAYS)],
            'clarification_policy' => ['sometimes', Rule::in(BotProfile::CLARIFICATION_POLICIES)],

            // --- Escalation ---
            'escalate_on_request' => ['boolean'],
            // 0 means "never escalate on failures". The upper bound keeps a
            // typo from turning handoff off in practice by setting it to 200.
            'escalate_after_failures' => ['required', 'integer', 'min:0', 'max:10'],
            'escalate_on_negative_sentiment' => ['boolean'],
            'escalate_on_risk_flags' => ['boolean'],
            'escalation_team_id' => ['nullable', 'exists:teams,id'],
            'handoff_style' => ['sometimes', Rule::in(BotProfile::HANDOFF_STYLES)],
            'fallback_message' => ['nullable', 'string', 'max:500'],

            // --- Examples ---
            'good_response_examples' => ['nullable', 'array', 'max:'.BotProfile::MAX_EXAMPLES],
            'good_response_examples.*' => ['string', 'max:'.BotProfile::MAX_EXAMPLE_LENGTH],
            'bad_response_examples' => ['nullable', 'array', 'max:'.BotProfile::MAX_EXAMPLES],
            'bad_response_examples.*' => ['string', 'max:'.BotProfile::MAX_EXAMPLE_LENGTH],

            // --- Commercial posture ---
            'sales_behavior' => ['sometimes', Rule::in(BotProfile::SALES_BEHAVIORS)],

            'is_default' => ['boolean'],
        ];
    }

    /**
     * Normalises the array fields before validation.
     *
     * The UI sends terms and examples as chip lists, which routinely arrive
     * with an empty trailing entry from the "add" input. Dropping blanks here
     * rather than in the model keeps a stored profile from accumulating empty
     * strings that would render as empty chips and as blank prompt lines.
     */
    protected function prepareForValidation(): void
    {
        foreach (['preferred_terms', 'avoided_terms', 'good_response_examples', 'bad_response_examples', 'supported_languages'] as $field) {
            if (! is_array($this->input($field))) {
                continue;
            }

            $this->merge([$field => array_values(array_filter(
                array_map(fn ($value) => is_scalar($value) ? trim((string) $value) : '', $this->input($field)),
                fn (string $value) => $value !== '',
            ))]);
        }

        if ($this->input('language_policy') === 'always_default') {
            $this->merge(['language_policy' => 'fixed']);
        }
    }
}
