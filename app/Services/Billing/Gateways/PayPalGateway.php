<?php

namespace App\Services\Billing\Gateways;

use App\Models\Invoice;
use App\Models\PaymentAttempt;
use App\Services\Billing\CheckoutResult;
use App\Services\Billing\PaymentGatewayException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * PayPal Orders API v2: create an order, send the customer to approve it,
 * capture it when they return.
 *
 * Settings: public key = REST app client ID; secret key = client secret;
 * webhook secret = the webhook ID (PayPal verifies signatures against it).
 * The webhook should send PAYMENT.CAPTURE.COMPLETED, PAYMENT.CAPTURE.PENDING
 * and PAYMENT.CAPTURE.DENIED. The order ID is the payment reference
 * everywhere.
 */
class PayPalGateway extends AbstractGateway
{
    /** Currencies PayPal accepts for payments. */
    private const CURRENCIES = ['AUD', 'BRL', 'CAD', 'CNY', 'CZK', 'DKK', 'EUR', 'HKD', 'HUF', 'ILS', 'JPY', 'MYR', 'MXN', 'TWD', 'NZD', 'NOK', 'PHP', 'PLN', 'GBP', 'SGD', 'SEK', 'CHF', 'THB', 'USD'];

    /** Currencies PayPal takes without decimals. */
    private const NO_DECIMALS = ['HUF', 'JPY', 'TWD'];

    public function key(): string
    {
        return 'paypal';
    }

    public function label(): string
    {
        return 'PayPal';
    }

    public function supportsCurrency(string $currency): bool
    {
        return in_array(strtoupper($currency), self::CURRENCIES, true);
    }

    public function createCheckout(PaymentAttempt $attempt, Invoice $invoice, array $returnUrls): CheckoutResult
    {
        $token = $this->accessToken();
        $currency = strtoupper($attempt->currency);

        $order = (array) $this->call('order', fn ($http) => $http->withToken($token)
            ->withHeaders(['PayPal-Request-Id' => 'order-'.$attempt->idempotency_key])
            ->post($this->api('/v2/checkout/orders'), [
                'intent' => 'CAPTURE',
                'purchase_units' => [[
                    'reference_id' => $attempt->getKey(),
                    'custom_id' => $attempt->getKey(),
                    'description' => "Invoice {$invoice->number}",
                    'amount' => ['currency_code' => $currency, 'value' => $this->amount($attempt->amount, $currency)],
                ]],
                'payment_source' => ['paypal' => ['experience_context' => [
                    'user_action' => 'PAY_NOW',
                    'shipping_preference' => 'NO_SHIPPING',
                    'return_url' => $returnUrls['success'],
                    'cancel_url' => $returnUrls['cancel'],
                ]]],
            ]))->json();

        $approve = collect($order['links'] ?? [])->first(fn ($link) => in_array($link['rel'] ?? null, ['payer-action', 'approve'], true));

        if (! $approve || empty($order['id'])) {
            throw new PaymentGatewayException('PayPal did not return a checkout page. Please try again.');
        }

        return new CheckoutResult((string) $order['id'], redirectUrl: (string) $approve['href']);
    }

    /**
     * PayPal checks the signature itself: the transmission headers and the
     * event go to its verify-webhook-signature API with our webhook ID.
     */
    public function verifyWebhook(Request $request): bool
    {
        $webhookId = $this->webhookSecret();
        $event = json_decode($request->getContent(), true);

        if ($webhookId === '' || ! is_array($event) || blank($request->header('PAYPAL-TRANSMISSION-SIG'))) {
            return false;
        }

        try {
            $token = $this->accessToken();
            $response = $this->call('webhook verification', fn ($http) => $http->withToken($token)->post($this->api('/v1/notifications/verify-webhook-signature'), [
                'auth_algo' => (string) $request->header('PAYPAL-AUTH-ALGO'),
                'cert_url' => (string) $request->header('PAYPAL-CERT-URL'),
                'transmission_id' => (string) $request->header('PAYPAL-TRANSMISSION-ID'),
                'transmission_sig' => (string) $request->header('PAYPAL-TRANSMISSION-SIG'),
                'transmission_time' => (string) $request->header('PAYPAL-TRANSMISSION-TIME'),
                'webhook_id' => $webhookId,
                'webhook_event' => $event,
            ]));
        } catch (PaymentGatewayException) {
            return false;
        }

        return $response->json('verification_status') === 'SUCCESS';
    }

    public function normalizeEvent(Request $request): ?array
    {
        $status = match ((string) $request->json('event_type')) {
            'PAYMENT.CAPTURE.COMPLETED' => 'paid',
            'PAYMENT.CAPTURE.PENDING' => 'pending',
            'PAYMENT.CAPTURE.DENIED', 'PAYMENT.CAPTURE.DECLINED' => 'failed',
            default => null,
        };
        $capture = (array) $request->json('resource', []);
        $orderId = $capture['supplementary_data']['related_ids']['order_id'] ?? null;

        if (! $status || blank($orderId)) {
            return null;
        }

        return $this->event((string) $orderId, $capture, $status);
    }

    /**
     * Captures the approved order. An order captured already (a second
     * return, or reconciliation after the webhook) is read instead.
     */
    public function confirm(PaymentAttempt $attempt, ?Request $request = null): ?array
    {
        $orderId = (string) $attempt->provider_reference;

        if ($orderId === '') {
            return null;
        }

        $token = $this->accessToken();
        $order = (array) $this->call('order lookup', fn ($http) => $http->withToken($token)->get($this->api('/v2/checkout/orders/'.rawurlencode($orderId))))->json();

        if (($order['status'] ?? null) === 'APPROVED') {
            $order = (array) $this->call('capture', fn ($http) => $http->withToken($token)
                ->withHeaders(['PayPal-Request-Id' => 'capture-'.$attempt->idempotency_key])
                ->withBody('{}', 'application/json')
                ->post($this->api('/v2/checkout/orders/'.rawurlencode($orderId).'/capture')))->json();
        }

        $capture = $order['purchase_units'][0]['payments']['captures'][0] ?? null;

        if (! is_array($capture)) {
            return null;
        }

        $status = match ($capture['status'] ?? null) {
            'COMPLETED' => 'paid',
            'PENDING' => 'pending',
            'DECLINED', 'FAILED' => 'failed',
            default => null,
        };

        return $status ? $this->event($orderId, $capture, $status) : null;
    }

    private function event(string $orderId, array $capture, string $status): array
    {
        return [
            'reference' => $orderId,
            'status' => $status,
            'amount' => (string) ($capture['amount']['value'] ?? '0'),
            'currency' => strtoupper((string) ($capture['amount']['currency_code'] ?? '')),
            'failure_reason' => $status === 'failed' ? 'PayPal declined the payment.' : null,
        ];
    }

    private function amount(float|string $amount, string $currency): string
    {
        return in_array($currency, self::NO_DECIMALS, true) ? (string) (int) round((float) $amount) : $this->decimal($amount);
    }

    private function api(string $path): string
    {
        return ($this->sandbox() ? 'https://api-m.sandbox.paypal.com' : 'https://api-m.paypal.com').$path;
    }

    private function accessToken(): string
    {
        $clientId = $this->publicKey();
        $secret = $this->requireSecret();

        if ($clientId === '') {
            throw new PaymentGatewayException('Online payment is not set up yet. Please contact billing support.');
        }

        $cacheKey = 'billing:paypal-token:'.hash('sha256', $clientId.'|'.$secret.'|'.($this->sandbox() ? 'sandbox' : 'live'));

        if ($token = Cache::get($cacheKey)) {
            return $token;
        }

        $json = (array) $this->call('token', fn ($http) => $http->withBasicAuth($clientId, $secret)->asForm()
            ->post($this->api('/v1/oauth2/token'), ['grant_type' => 'client_credentials']))->json();
        $token = (string) ($json['access_token'] ?? '');

        if ($token === '') {
            throw new PaymentGatewayException('PayPal did not accept the configured credentials.');
        }

        Cache::put($cacheKey, $token, max(60, (int) ($json['expires_in'] ?? 3600) - 120));

        return $token;
    }
}
