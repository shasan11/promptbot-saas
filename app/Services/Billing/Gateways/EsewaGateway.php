<?php

namespace App\Services\Billing\Gateways;

use App\Models\Invoice;
use App\Models\PaymentAttempt;
use App\Services\Billing\CheckoutResult;
use App\Services\Billing\PaymentGatewayException;
use Illuminate\Http\Request;

/**
 * eSewa ePay v2. NPR only.
 *
 * Settings: public key = the merchant (product) code, e.g. EPAYTEST in the
 * sandbox; secret key = the merchant secret. The browser POSTs a signed
 * form to eSewa. On return eSewa adds a signed, base64 `data` parameter;
 * its signature is checked, but the payment is confirmed only by eSewa's
 * status API. There are no webhooks; `billing:reconcile-payments` checks
 * attempts whose customer never came back.
 */
class EsewaGateway extends AbstractGateway
{
    private const SIGNED_FIELDS = 'total_amount,transaction_uuid,product_code';

    public function key(): string
    {
        return 'esewa';
    }

    public function label(): string
    {
        return 'eSewa';
    }

    public function supportsCurrency(string $currency): bool
    {
        return strtoupper($currency) === 'NPR';
    }

    public function createCheckout(PaymentAttempt $attempt, Invoice $invoice, array $returnUrls): CheckoutResult
    {
        $secret = $this->requireSecret();
        $productCode = $this->productCode();
        $total = $this->decimal($attempt->amount);
        $uuid = (string) $attempt->getKey();

        $fields = [
            'amount' => $total,
            'tax_amount' => '0',
            'total_amount' => $total,
            'transaction_uuid' => $uuid,
            'product_code' => $productCode,
            'product_service_charge' => '0',
            'product_delivery_charge' => '0',
            'success_url' => $returnUrls['success'],
            'failure_url' => $returnUrls['cancel'],
            'signed_field_names' => self::SIGNED_FIELDS,
        ];
        $fields['signature'] = $this->sign($fields, self::SIGNED_FIELDS, $secret);

        return new CheckoutResult($uuid, formAction: $this->formUrl(), formFields: $fields);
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
        $uuid = (string) $attempt->provider_reference;

        if ($uuid === '') {
            return null;
        }

        $secret = $this->requireSecret();

        // A return with data must be signed by eSewa and be about this attempt.
        if ($request && filled($request->query('data'))) {
            $data = json_decode((string) base64_decode((string) $request->query('data'), true), true);

            if (! is_array($data)
                || ($data['transaction_uuid'] ?? null) !== $uuid
                || ! hash_equals($this->sign($data, (string) ($data['signed_field_names'] ?? ''), $secret), (string) ($data['signature'] ?? ''))) {
                return null;
            }
        }

        $json = (array) $this->call('status', fn ($http) => $http->get($this->statusUrl(), [
            'product_code' => $this->productCode(),
            'total_amount' => $this->decimal($attempt->amount),
            'transaction_uuid' => $uuid,
        ]), throwOnError: false)->json();

        $status = match ($json['status'] ?? null) {
            'COMPLETE' => 'paid',
            'CANCELED' => 'canceled',
            default => null,
        };

        if ($status === null || ($json['transaction_uuid'] ?? $uuid) !== $uuid) {
            return null;
        }

        return [
            'reference' => $uuid,
            'status' => $status,
            'amount' => (float) str_replace(',', '', (string) ($json['total_amount'] ?? 0)),
            'currency' => 'NPR',
            'failure_reason' => null,
        ];
    }

    /**
     * base64(HMAC-SHA256("field=value,field=value", secret)) over the named fields.
     */
    private function sign(array $values, string $signedFields, string $secret): string
    {
        $message = collect(explode(',', $signedFields))
            ->filter()
            ->map(fn (string $field) => $field.'='.($values[$field] ?? ''))
            ->implode(',');

        return base64_encode(hash_hmac('sha256', $message, $secret, true));
    }

    private function productCode(): string
    {
        $code = $this->publicKey();

        if ($code === '') {
            throw new PaymentGatewayException('Online payment is not set up yet. Please contact billing support.');
        }

        return $code;
    }

    private function formUrl(): string
    {
        return $this->sandbox() ? 'https://rc-epay.esewa.com.np/api/epay/main/v2/form' : 'https://epay.esewa.com.np/api/epay/main/v2/form';
    }

    private function statusUrl(): string
    {
        return $this->sandbox() ? 'https://rc.esewa.com.np/api/epay/transaction/status/' : 'https://esewa.com.np/api/epay/transaction/status/';
    }
}
