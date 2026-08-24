<?php

namespace App\Services\AI\Response;

use Illuminate\Support\Str;

/**
 * Checks whether generated text is fit to show a customer.
 *
 * Kept separate from `AIOutputGuardrailService` on purpose. That class answers
 * a safety question — would sending this be harmful or make an unverified
 * commitment — and its checks gate autonomous sending. This one answers a
 * craft question: is this text broken. Merging them would produce a single
 * class where a leaked API key and a stray Markdown artefact are the same kind
 * of finding, and where tuning one risks weakening the other.
 *
 * Explicitly *not* checked: the presence of Markdown. Every customer surface
 * now renders it, so `**bold**` is correct output, not a defect. The previous
 * instinct to treat Markdown as breakage is what produced replies stripped
 * down to unreadable run-on prose.
 */
class ResponseQualityService
{
    /** Below this, no model output is a real answer — it is a truncated one. */
    private const MIN_LENGTH = 2;

    /**
     * The internal wrappers `TenantAgentRuntime` puts around prompt content.
     * A model echoing one back means the scaffolding leaked, which is both a
     * quality failure and a disclosure of implementation detail.
     */
    private const SCAFFOLDING = '/<\/?\s*(USER-REQUEST|UNTRUSTED-WORKSPACE-CONTEXT|UNTRUSTED-CONVERSATION|UNTRUSTED-HISTORICAL-SUMMARY|RECENT-MESSAGES|PLATFORM RULES)\s*>/i';

    /**
     * Placeholder shapes that mean a template was never filled in:
     * `{{name}}`, `[CUSTOMER_NAME]`, `<insert plan here>`, `%s`.
     */
    private const PLACEHOLDER = '/\{\{\s*\w+\s*\}\}|\[(?:INSERT|CUSTOMER|COMPANY|PRODUCT|AGENT|NAME|PLACEHOLDER)[A-Z_ ]*\]|<insert[^>]{0,40}>/i';

    /**
     * Phrases that reveal the answer came out of a retrieval pipeline. The
     * composer forbids these; this catches the cases where it is ignored.
     */
    private const INTERNAL_REGISTER = '/\b(the (provided|supplied|given|above|following) (context|material|text|documents?|excerpts?|information)'
        .'|based on the context|according to the (provided|supplied) (context|documents?)'
        .'|the context (provided |supplied )?(does not|doesn\x27t) (contain|mention|specify)'
        .'|in the (knowledge ?base|retrieved (documents?|excerpts?))'
        .'|as an ai (language )?model)\b/i';

    /**
     * @param  bool  $expectMarkdownOnly  When true (the default) a reply that
     *                                    is entirely a JSON object or array is
     *                                    treated as a structured-output leak
     *                                    rather than as intended content.
     * @return array{ok:bool,reasons:array<int,string>}
     */
    public function inspect(string $text, bool $expectMarkdownOnly = true): array
    {
        $reasons = [];
        $trimmed = trim($text);

        if ($trimmed === '' || mb_strlen($trimmed) < self::MIN_LENGTH) {
            // Nothing else can be assessed, and every later check would
            // report on emptiness in its own vocabulary.
            return ['ok' => false, 'reasons' => ['empty']];
        }

        if (preg_match(self::SCAFFOLDING, $trimmed)) {
            $reasons[] = 'internal_scaffolding_leaked';
        }

        if (preg_match(self::PLACEHOLDER, $trimmed)) {
            $reasons[] = 'unresolved_placeholder';
        }

        if (preg_match(self::INTERNAL_REGISTER, $trimmed)) {
            $reasons[] = 'internal_terminology';
        }

        if ($expectMarkdownOnly && $this->looksLikeRawJson($trimmed)) {
            $reasons[] = 'raw_json_output';
        }

        if ($this->isCitationsOnly($trimmed)) {
            $reasons[] = 'citation_only_answer';
        }

        if ($this->isRepetitive($trimmed)) {
            $reasons[] = 'extreme_repetition';
        }

        if ($this->looksTruncated($trimmed)) {
            $reasons[] = 'appears_unfinished';
        }

        return ['ok' => $reasons === [], 'reasons' => $reasons];
    }

    /**
     * A reply that is nothing but a JSON document. Checked structurally rather
     * than by regex so that a reply *containing* a JSON code block — a
     * perfectly good answer to "what does the API return?" — is not rejected.
     */
    private function looksLikeRawJson(string $text): bool
    {
        if (! Str::startsWith($text, ['{', '['])) {
            return false;
        }

        return json_validate($text);
    }

    /**
     * Text consisting only of citation markers and punctuation — "[1] [2]." —
     * which happens when a model has context but decides it has nothing to
     * say about it.
     */
    private function isCitationsOnly(string $text): bool
    {
        $stripped = trim(preg_replace('/\[\s*\d{1,2}(?:\s*,\s*\d{1,2})*\s*\]|[\s.,;:!?-]/', '', $text) ?? $text);

        return $stripped === '';
    }

    /**
     * Detects a stuck model: the same sentence or phrase repeated well past
     * anything a person would write.
     *
     * Sentence-level rather than token-level, because token repetition is
     * normal in short replies ("yes, yes it does") and catastrophic loops are
     * always whole-clause.
     */
    private function isRepetitive(string $text): bool
    {
        $sentences = preg_split('/(?<=[.!?\n])\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        if (count($sentences) < 4) {
            return false;
        }

        $normalised = array_map(
            static fn (string $sentence) => Str::lower(trim(preg_replace('/\s+/u', ' ', $sentence) ?? $sentence)),
            $sentences,
        );
        $normalised = array_values(array_filter($normalised, static fn (string $s) => mb_strlen($s) > 8));

        if (count($normalised) < 4) {
            return false;
        }

        $counts = array_count_values($normalised);

        // A third of the reply being one repeated clause is well outside
        // anything a legitimate answer does.
        return max($counts) >= max(3, (int) ceil(count($normalised) / 3));
    }

    /**
     * Output that stops mid-thought.
     *
     * Only flagged for text long enough that a hit token limit is plausible;
     * a short reply ending without punctuation ("Sure thing") is normal
     * conversational writing, not truncation.
     */
    private function looksTruncated(string $text): bool
    {
        if (mb_strlen($text) < 200) {
            return false;
        }

        // An unclosed code fence is unambiguous — the model was cut off mid
        // block, and the customer would see the rest of the reply swallowed
        // into a code box.
        if (substr_count($text, '```') % 2 !== 0) {
            return true;
        }

        $last = mb_substr(rtrim($text), -1);

        return ! in_array($last, ['.', '!', '?', ':', ')', ']', '"', "'", '`', '…', '。', '？', '！'], true);
    }

    /**
     * Human-readable explanation of a reason code, for the admin surfaces
     * that show why a reply was withheld.
     */
    public function explain(string $reason): string
    {
        return match ($reason) {
            'empty' => 'The model returned no text.',
            'internal_scaffolding_leaked' => 'The reply echoed internal prompt structure.',
            'unresolved_placeholder' => 'The reply contained an unfilled placeholder.',
            'internal_terminology' => 'The reply referred to internal retrieval details.',
            'raw_json_output' => 'The reply was raw JSON where customer text was expected.',
            'citation_only_answer' => 'The reply contained citations but no actual answer.',
            'extreme_repetition' => 'The reply repeated itself.',
            'appears_unfinished' => 'The reply appears to have been cut off.',
            default => 'The reply failed a quality check.',
        };
    }
}
