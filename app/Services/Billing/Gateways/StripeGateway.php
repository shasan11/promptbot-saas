<?php

namespace App\Services\Billing\Gateways;

use App\Models\Invoice;
use App\Models\PaymentAttempt;
use App\Services\Billing\CheckoutResult;
use Illuminate\Http\Request;

/**
 * Stripe Checkout (hosted page).
 *
 * Settings: secret key = the Stripe secret key (sk_test_… / sk_live_…, which
 * also decides test or live mode); webhook secret = the endpoint's signing
 * secret (whsec_…). The endpoint should send checkout.session.completed,
 * checkout.session.async_payment_succeeded and
 * checkout.session.async_payment_failed.
 */
class StripeGateway extends AbstractGateway
{
    private const API = 'https://api.stripe.com/v1';

    /** Seconds a signed webhook stays valid, as in Stripe's libraries. */
    private const SIGNATURE_TOLERANCE = 300;

    public function key(): string
    {
        return 'stripe';
    }

    public function label(): string
    {
        return 'Stripe';
    }

    public function supportsCurrency(string $currency): bool
    {
        return (bool) preg_match('/^[A-Z]{3}$/', strtoupper($currency));
    }

    public function createCheckout(PaymentAttempt $attempt, Invoice $invoice, array $returnUrls): CheckoutResult
    {
        $secret = $this->requireSecret();
        $currency = strtolower($attempt->currency);
        $email = $invoice->customerAccount?->billingProfile?->billing_email;

        $response = $this->call('checkout', fn ($http) => $http
            ->withToken($secret)
            ->withHeaders(['Idempotency-Key' => 'checkout-'.$attempt->idempotency_key])
            ->asForm()
            ->post(self::API.'/checkout/sessions', array_filter([
                'mode' => 'payment',
                'client_reference_id' => $attempt->getKey(),
                'success_url' => $returnUrls['success'],
                'cancel_url' => $returnUrls['cancel'],
                'customer_email' => $email ?: null,
                'line_items' => [[
                    'quantity' => 1,
                    'price_data' => [
                        'currency' => $currency,
                        'unit_amount' => $this->minorUnits($attempt->amount, $currency),
                        'product_data' => ['name' => "Invoice {$invoice->number}"],
                    ],
                ]],
                'metadata' => ['invoice_number' => $invoice->number, 'payment_attempt_id' => $attempt->getKey()],
                'payment_intent_data' => ['metadata' => ['invoice_number' => $invoice->number, 'payment_attempt_id' => $attempt->getKey()]],
            ])));

        return new CheckoutResult((string) $response->json('id'), redirectUrl: (string) $response->json('url'));
    }

    /**
     * Stripe-Signature: t=<timestamp>,v1=<hex hmac of "t.payload">[,v1=…].
     */
    public function verifyWebhook(Request $request): bool
    {
        $secret = $this->webhookSecret();
        $header = (string) $request->header('Stripe-Signature');

        if ($secret === '' || $header === '') {
            return false;
        }

        $timestamp = null;
        $signatures = [];

        foreach (explode(',', $header) as $part) {
            [$name, $value] = array_pad(explode('=', trim($part), 2), 2, '');

            if ($name === 't') {
                $timestamp = $value;
            } elseif ($name === 'v1') {
                $signatures[] = $value;
            }
        }

        if (! ctype_digit((string) $timestamp) || abs(time() - (int) $timestamp) > self::SIGNATURE_TOLERANCE) {
            return false;
        }

        $expected = hash_hmac('sha256', $timestamp.'.'.$request->getContent(), $secret);

        foreach ($signatures as $signature) {
            if (hash_equals($expected, strtolower($signature))) {
                return true;
            }
        }

        return false;
    }

    public function normalizeEvent(Request $request): ?array
    {
        $type = (string) $request->json('type');
        $session = (array) $request->json('data.object', []);

        if (($session['object'] ?? null) !== 'checkout.session') {
            return null;
        }

        $status = match ($type) {
            'checkout.session.completed' => $this->sessionStatus($session),
            'checkout.session.async_payment_succeeded' => 'paid',
            'checkout.session.async_payment_failed' => 'failed',
            default => null,
        };

        return $status ? $this->event($session, $status) : null;
    }

    public function confirm(PaymentAttempt $attempt, ?Request $request = null): ?array
    {
        if (blank($attempt->provider_reference)) {
            return null;
        }

        $secret = $this->requireSecret();
        $session = (array) $this->call('session lookup', fn ($http) => $http->withToken($secret)
            ->get(self::API.'/checkout/sessions/'.rawurlencode($attempt->provider_reference)))->json();

        if (($session['status'] ?? null) === 'expired') {
            return [...$this->event($session, 'canceled'), 'failure_reason' => null];
        }

        if (($session['status'] ?? null) !== 'complete') {
            return null;
        }

        $status = $this->sessionStatus($session);

        return $status === 'paid' ? $this->event($session, 'paid') : null;
    }

    private function sessionStatus(array $session): string
    {
        return in_array($session['payment_status'] ?? null, ['paid', 'no_payment_required'], true) ? 'paid' : 'pending';
    }

    private function event(array $session, string $status): array
    {
        $currency = strtoupper((string) ($session['currency'] ?? ''));

        return [
            'reference' => (string) ($session['id'] ?? ''),
            'status' => $status,
            'amount' => $this->majorUnits((int) ($session['amount_total'] ?? 0), $currency),
            'currency' => $currency,
            'failure_reason' => $status === 'failed' ? 'The payment could not be completed.' : null,
        ];
    }
}
