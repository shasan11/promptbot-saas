<?php

namespace App\Services\AI\Response;

/**
 * The one place inline citation markers are added to or removed from
 * customer-facing text.
 *
 * There used to be exactly one regex for this, private to
 * `WebChatAutoReplyService`. The Agent path had none, so an autonomous reply
 * grounded in three documents reached the customer reading "...up to 20 seats
 * [1, 2]." with nothing anywhere in the widget able to explain what [1] was.
 *
 * Stripping is a fallback, not the primary mechanism: the composer now asks
 * models not to emit markers at all unless the profile displays them inline.
 * Models comply inconsistently, so this stays as the guarantee — but because
 * it is a guarantee rather than the normal path, it can afford to be
 * conservative about what it touches.
 *
 * Structured citation metadata is never altered here. It travels alongside
 * the text on `ResponseResult::$citations` and reaches runs, suggestions and
 * analytics whatever the channel chooses to render.
 */
class CitationPolicyService
{
    /**
     * Inline markers: `[1]`, `[2]`, `[1, 2]`, `[1,2,3]`.
     *
     * Bounded to one or two digits so that legitimate customer-facing text
     * containing bracketed numbers — a year range, an order like `[2024]`, a
     * code sample — is not silently mangled. Real citation counts never reach
     * three digits; `top_k` is capped far below that.
     */
    private const MARKER = '/\[\s*\d{1,2}(?:\s*,\s*\d{1,2})*\s*\]/';

    /**
     * Removes inline markers and repairs the spacing they leave behind.
     *
     * Fenced and inline code are protected: a marker-shaped token inside a
     * code block is the customer's own content, and rewriting it would be a
     * correctness bug rather than a cosmetic one.
     */
    public function strip(string $text): string
    {
        return $this->outsideCode($text, function (string $segment): string {
            $segment = preg_replace(self::MARKER, '', $segment) ?? $segment;
            // "…20 seats ." and "…seats  ." are the two artefacts removal
            // leaves; both read as a typo to a customer.
            $segment = preg_replace('/[ \t]+([.,!?;:])/', '$1', $segment) ?? $segment;
            $segment = preg_replace('/[ \t]{2,}/', ' ', $segment) ?? $segment;

            return preg_replace('/[ \t]+$/m', '', $segment) ?? $segment;
        });
    }

    /**
     * Applies the profile's citation display policy to generated text.
     *
     * @param  array<int, array<string, mixed>>  $citations
     */
    public function apply(string $text, BotBehaviorProfile $behavior, array $citations = []): string
    {
        if ($behavior->hidesInlineCitations()) {
            $text = $this->strip($text);
        }

        return trim($text);
    }

    /**
     * The citation list a customer surface may render, reduced to the fields
     * that are safe to show.
     *
     * Internal identifiers — chunk ids, knowledge base ids, scores — are
     * dropped here rather than at the view layer, so a new surface cannot leak
     * them by rendering the raw array.
     *
     * @param  array<int, array<string, mixed>>  $citations
     * @return array<int, array{label:string,url:string|null}>
     */
    public function forDisplay(array $citations, BotBehaviorProfile $behavior): array
    {
        if (! $behavior->showsSourceList()) {
            return [];
        }

        $display = [];

        foreach ($citations as $citation) {
            if (! is_array($citation)) {
                continue;
            }

            $label = trim((string) ($citation['document_title'] ?? $citation['title'] ?? ''));
            $url = $this->safeUrl($citation['url'] ?? null);

            if ($label === '' && $url === null) {
                continue;
            }

            $display[] = [
                'label' => $label !== '' ? $label : (string) $url,
                'url' => $url,
            ];
        }

        return array_values($display);
    }

    /**
     * Only http(s) URLs are handed to a customer surface.
     *
     * Source URLs originate in tenant-uploaded documents and crawled pages —
     * untrusted content by the same rule that governs retrieved text — so a
     * `javascript:` href reaching an anchor tag is a real path, not a
     * theoretical one.
     */
    private function safeUrl(mixed $url): ?string
    {
        $url = trim((string) ($url ?? ''));

        if ($url === '') {
            return null;
        }

        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));

        return in_array($scheme, ['http', 'https'], true) ? $url : null;
    }

    /**
     * Runs a transformation over the parts of the text that are not code.
     *
     * Splits on fenced blocks first, then on inline spans within each
     * non-fenced part. The capture groups in the split patterns keep the
     * delimiters, so reassembly is exact.
     *
     * @param  callable(string):string  $transform
     */
    private function outsideCode(string $text, callable $transform): string
    {
        $parts = preg_split('/(```.*?```|~~~.*?~~~)/s', $text, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$text];
        $output = '';

        foreach ($parts as $part) {
            if (str_starts_with($part, '```') || str_starts_with($part, '~~~')) {
                $output .= $part;

                continue;
            }

            $inline = preg_split('/(`[^`\n]*`)/', $part, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$part];

            foreach ($inline as $span) {
                $output .= str_starts_with($span, '`') ? $span : $transform($span);
            }
        }

        return $output;
    }
}
