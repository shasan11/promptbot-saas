<?php

namespace App\Services\Billing;

/**
 * Where to send the customer to pay: a redirect URL, or a form the browser
 * must POST (eSewa).
 */
final class CheckoutResult
{
    /**
     * @param  array<string, string>  $formFields
     */
    public function __construct(
        public readonly string $reference,
        public readonly ?string $redirectUrl = null,
        public readonly ?string $formAction = null,
        public readonly array $formFields = [],
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array_filter([
            'redirect_url' => $this->redirectUrl,
            'form_action' => $this->formAction,
            'form_fields' => $this->formFields ?: null,
        ]);
    }
}
