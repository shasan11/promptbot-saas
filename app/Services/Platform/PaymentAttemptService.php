<?php

namespace App\Services\Platform;

use App\Contracts\Billing\PaymentGateway;
use App\Models\CustomerAccount;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentAttempt;
use App\Services\Billing\PaymentGatewayException;
use App\Services\Billing\PaymentGatewayManager;
use Illuminate\Support\Facades\DB;

/**
 * A customer's attempt to pay an invoice: with an online gateway it opens
 * the provider's checkout, and later records what the provider confirmed.
 *
 * Attempt statuses: requires_action (checkout open, or manual payment),
 * processing (provider reports pending), succeeded, failed, canceled.
 */
class PaymentAttemptService
{
    public function __construct(
        private readonly PaymentGatewayManager $gateways,
        private readonly PaymentWebhookService $webhooks,
    ) {}

    /**
     * Creates the attempt for this click (the same key returns the same
     * attempt) and, for an online gateway, the provider checkout.
     *
     * @throws PaymentGatewayException when the checkout cannot be created
     */
    public function forInvoice(CustomerAccount $account, Invoice $invoice, string $key, ?Payment $retry = null): PaymentAttempt
    {
        $idempotencyKey = hash('sha256', $account->getKey().'|'.$invoice->getKey().'|'.$key);
        $provider = $this->gateways->defaultKey();
        $gateway = $this->gateways->for($provider);

        $attempt = DB::transaction(function () use ($account, $invoice, $retry, $idempotencyKey, $provider, $gateway): PaymentAttempt {
            $existing = PaymentAttempt::where('idempotency_key', $idempotencyKey)->lockForUpdate()->first();
            if ($existing) {
                return $existing;
            }

            return PaymentAttempt::create([
                'customer_account_id' => $account->getKey(), 'invoice_id' => $invoice->getKey(), 'payment_id' => $retry?->getKey(),
                'provider' => $provider, 'status' => $gateway ? 'pending' : 'requires_action', 'idempotency_key' => $idempotencyKey,
                'amount' => max(0, (float) $invoice->total - $this->netPaid($invoice)), 'currency' => $invoice->currency,
                'metadata' => ['instruction' => $gateway
                    ? "Continue to {$gateway->label()} to pay."
                    : 'Contact billing support and quote the invoice number to complete payment.'],
            ]);
        });

        if (! $gateway || $attempt->status !== 'pending') {
            return $attempt;
        }

        return $this->openCheckout($attempt, $invoice, $gateway);
    }

    /**
     * Records what the provider confirmed for the attempt.
     *
     * @param  array{reference: string, status: string, amount: mixed, currency: string, failure_reason?: ?string}  $result
     */
    public function complete(PaymentAttempt $attempt, array $result): PaymentAttempt
    {
        if ($result['status'] === 'canceled') {
            return $this->cancel($attempt);
        }

        $invoice = $attempt->invoice ?? throw new PaymentGatewayException('The invoice for this payment no longer exists.');
        $event = $this->webhooks->record($attempt->provider, $invoice->number, $result);

        $status = match ($result['status']) {
            'paid' => 'succeeded',
            'failed' => 'failed',
            default => 'processing',
        };

        // A later failure never overrides a success.
        if ($attempt->status !== 'succeeded') {
            $attempt->update([
                'status' => $status,
                'failure_reason' => $status === 'failed' ? ($result['failure_reason'] ?? 'The provider declined the payment.') : null,
                'metadata' => [...(array) $attempt->metadata, 'result_payment_id' => $event->payment_id],
            ]);
        }

        return $attempt->refresh();
    }

    public function cancel(PaymentAttempt $attempt): PaymentAttempt
    {
        if (in_array($attempt->status, ['pending', 'requires_action'], true)) {
            $attempt->update(['status' => 'canceled']);
        }

        return $attempt->refresh();
    }

    public function findByReference(string $provider, string $reference): ?PaymentAttempt
    {
        return $reference === '' ? null : PaymentAttempt::query()->where('provider', $provider)->where('provider_reference', $reference)->latest()->first();
    }

    private function openCheckout(PaymentAttempt $attempt, Invoice $invoice, PaymentGateway $gateway): PaymentAttempt
    {
        try {
            if ((float) $attempt->amount <= 0) {
                throw new PaymentGatewayException('There is nothing left to pay on this invoice.');
            }

            if (! $gateway->supportsCurrency($attempt->currency)) {
                throw new PaymentGatewayException("{$gateway->label()} cannot take payments in {$attempt->currency}. Please contact billing support.");
            }

            $checkout = $gateway->createCheckout($attempt, $invoice, [
                'success' => route('portal.billing.checkout.return', ['attempt' => $attempt->getKey(), 'result' => 'success']),
                'cancel' => route('portal.billing.checkout.return', ['attempt' => $attempt->getKey(), 'result' => 'cancel']),
            ]);
        } catch (PaymentGatewayException $exception) {
            $attempt->update(['status' => 'failed', 'failure_reason' => $exception->getMessage()]);

            throw $exception;
        }

        $attempt->update([
            'status' => 'requires_action',
            'provider_reference' => $checkout->reference,
            'attempted_at' => now(),
            'metadata' => [...(array) $attempt->metadata, 'checkout' => $checkout->toArray()],
        ]);

        return $attempt->refresh();
    }

    private function netPaid(Invoice $invoice): float
    {
        return (float) $invoice->payments()->whereIn('status', ['paid', 'partially_refunded', 'refunded'])->get()
            ->sum(fn (Payment $payment) => (float) $payment->amount - (float) $payment->refunded_amount);
    }
}
