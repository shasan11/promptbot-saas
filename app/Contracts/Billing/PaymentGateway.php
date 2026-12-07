<?php

namespace App\Contracts\Billing;

use App\Models\Invoice;
use App\Models\PaymentAttempt;
use App\Services\Billing\CheckoutResult;
use Illuminate\Http\Request;

/**
 * One online payment provider. Every method that reports a payment returns
 * the normalized event PaymentWebhookService records:
 *
 *   ['status' => 'paid'|'failed'|'pending', 'reference' => provider payment
 *    reference, 'amount' => major units, 'currency' => ISO code,
 *    'failure_reason' => ?string]
 *
 * or null when there is nothing to record yet. `reference` must be the value
 * stored as the attempt's provider_reference, so every path (webhook, return
 * page, reconciliation) points at the same attempt and payment.
 */
interface PaymentGateway
{
    public function key(): string;

    public function label(): string;

    /** Whether the provider can charge in this currency. */
    public function supportsCurrency(string $currency): bool;

    /**
     * Starts a hosted checkout for the attempt.
     *
     * @param  array{success: string, cancel: string}  $returnUrls
     */
    public function createCheckout(PaymentAttempt $attempt, Invoice $invoice, array $returnUrls): CheckoutResult;

    /** Checks the provider's own webhook signature. */
    public function verifyWebhook(Request $request): bool;

    /**
     * The provider reference a verified webhook is about, and the event, or
     * null for events that do not concern a payment.
     *
     * @return array{reference: string, status: string, amount: float|int|string, currency: string, failure_reason?: ?string}|null
     */
    public function normalizeEvent(Request $request): ?array;

    /**
     * Asks the provider, server to server, what happened to the attempt's
     * checkout. `$request` is the customer's return request where there is
     * one; nothing in it is trusted without the provider's confirmation.
     *
     * @return array{reference: string, status: string, amount: float|int|string, currency: string, failure_reason?: ?string}|null
     */
    public function confirm(PaymentAttempt $attempt, ?Request $request = null): ?array;
}
