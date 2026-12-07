<?php

namespace App\Services\Billing\Gateways;

use App\Models\Invoice;
use App\Models\PaymentAttempt;
use App\Services\Billing\CheckoutResult;
use App\Services\Billing\PaymentGatewayException;
use Illuminate\Http\Request;

/**
 * Khalti ePayment (KPG-2). NPR only.
 *
 * Settings: secret key = the merchant's live or test secret key. Khalti
 * sends no signed webhooks: a payment is confirmed only by looking up its
 * pidx with Khalti, on the customer's return and by
 * `billing:reconcile-payments` for customers who never come back. The
 * query string on the return URL is never trusted.
 */
class KhaltiGateway extends AbstractGateway
{
    /** Khalti's minimum: NPR 10. */
    private const MIN_PAISA = 1000;

    public function key(): string
    {
        return 'khalti';
    }

    public function label(): string
    {
        return 'Khalti';
    }

    public function supportsCurrency(string $currency): bool
    {
        return strtoupper($currency) === 'NPR';
    }

    public function createCheckout(PaymentAttempt $attempt, Invoice $invoice, array $returnUrls): CheckoutResult
    {
        $secret = $this->requireSecret();
        $paisa = $this->minorUnits($attempt->amount, 'NPR');

        if ($paisa < self::MIN_PAISA) {
            throw new PaymentGatewayException('Khalti cannot take payments below NPR 10.');
        }

        $json = (array) $this->call('initiate', fn ($http) => $http
            ->withHeaders(['Authorization' => 'Key '.$secret])
            ->post($this->api('/epayment/initiate/'), [
                'return_url' => $returnUrls['success'],
                'website_url' => rtrim((string) config('app.url'), '/'),
                'amount' => $paisa,
                'purchase_order_id' => $attempt->getKey(),
                'purchase_order_name' => "Invoice {$invoice->number}",
            ]))->json();

        if (empty($json['pidx']) || empty($json['payment_url'])) {
            throw new PaymentGatewayException('Khalti did not return a payment page. Please try again.');
        }

        return new CheckoutResult((string) $json['pidx'], redirectUrl: (string) $json['payment_url']);
    }

    public function verifyWebhook(Request $request): bool
    {
        return false;
    }

    public function normalizeEvent(Request $request): ?array
    {
        return null;
    }

    public function confirm(PaymentAttempt $attempt, ?Request $request = null): ?array
    {
        $pidx = (string) $attempt->provider_reference;

        if ($pidx === '') {
            return null;
        }

        $secret = $this->requireSecret();
        $response = $this->call('lookup', fn ($http) => $http
            ->withHeaders(['Authorization' => 'Key '.$secret])
            ->post($this->api('/epayment/lookup/'), ['pidx' => $pidx]), throwOnError: false);

        // 404/400 with a status means the payment is gone (expired, canceled).
        $json = (array) $response->json();
        $status = match ($json['status'] ?? null) {
            'Completed' => 'paid',
            'Expired', 'User canceled' => 'canceled',
            default => null,
        };

        if ($response->serverError() || $status === null || ($json['pidx'] ?? $pidx) !== $pidx) {
            return null;
        }

        return [
            'reference' => $pidx,
            'status' => $status,
            'amount' => $this->majorUnits((int) ($json['total_amount'] ?? 0), 'NPR'),
            'currency' => 'NPR',
            'failure_reason' => null,
        ];
    }

    private function api(string $path): string
    {
        return ($this->sandbox() ? 'https://dev.khalti.com/api/v2' : 'https://khalti.com/api/v2').$path;
    }
}
