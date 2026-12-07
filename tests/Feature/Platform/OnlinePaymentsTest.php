<?php

namespace Tests\Feature\Platform;

use App\Models\CustomerAccount;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentAttempt;
use App\Models\PlatformSetting;
use App\Models\PortalUser;
use App\Services\Platform\PlatformSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Paying an invoice through each provider against faked provider APIs. An
 * invoice becomes paid only from a verified webhook or a server-side lookup,
 * and each payment is recorded once whichever path reports it.
 */
class OnlinePaymentsTest extends TestCase
{
    use RefreshDatabase;

    private const ESEWA_SECRET = '8gBm/:&EnhH.1/q';

    private array $provider = [];

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Notification::fake();
    }

    public function test_stripe_checkout_webhook_and_return_record_one_payment(): void
    {
        [$user, $account] = $this->member();
        $invoice = $this->invoice($account, 50, 'USD');
        $this->gateway('stripe', ['gateway_secret_key' => 'sk_test_123', 'gateway_webhook_secret' => 'whsec_test']);

        Http::fake([
            'api.stripe.com/v1/checkout/sessions/cs_test_1' => Http::response(['id' => 'cs_test_1', 'object' => 'checkout.session', 'status' => 'complete', 'payment_status' => 'paid', 'amount_total' => 5000, 'currency' => 'usd']),
            'api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_test_1', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_1']),
        ]);

        $this->portal($user, $account)->post(route('portal.billing.invoices.pay', $invoice), ['idempotency_key' => (string) Str::uuid()])
            ->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_1');
        Http::assertSent(fn (Request $request) => $request->url() === 'https://api.stripe.com/v1/checkout/sessions'
            && $request->hasHeader('Authorization', 'Bearer sk_test_123')
            && $request['line_items'][0]['price_data']['unit_amount'] == 5000
            && $request['line_items'][0]['price_data']['currency'] === 'usd');
        $attempt = PaymentAttempt::query()->sole();
        $this->assertSame(['requires_action', 'cs_test_1'], [$attempt->status, $attempt->provider_reference]);

        $event = json_encode(['id' => 'evt_1', 'type' => 'checkout.session.completed', 'data' => ['object' => [
            'id' => 'cs_test_1', 'object' => 'checkout.session', 'payment_status' => 'paid', 'amount_total' => 5000, 'currency' => 'usd',
        ]]]);

        // A bad signature is refused and changes nothing.
        $this->stripeWebhook($event, 'whsec_wrong')->assertStatus(401);
        $this->assertSame('open', $invoice->fresh()->status);

        $this->stripeWebhook($event, 'whsec_test')->assertOk()->assertJson(['status' => 'succeeded']);
        $this->assertSame('paid', $invoice->fresh()->status);

        // A replayed webhook and the customer's return add nothing.
        $this->stripeWebhook($event, 'whsec_test')->assertOk();
        $this->portal($user, $account)->get(route('portal.billing.checkout.return', ['attempt' => $attempt->id, 'result' => 'success']))
            ->assertOk()->assertInertia(fn ($page) => $page->component('Portal/Billing/CheckoutReturn')->where('status', 'succeeded'));
        $this->assertSame(1, Payment::query()->count());
        $this->assertSame('50.00', Payment::query()->sole()->amount);
    }

    public function test_paypal_order_is_captured_on_return_and_webhooks_are_verified_with_paypal(): void
    {
        [$user, $account] = $this->member();
        $invoice = $this->invoice($account, 50, 'USD');
        $this->gateway('paypal', ['gateway_public_key' => 'client-id', 'gateway_secret_key' => 'client-secret', 'gateway_webhook_secret' => 'WH-1']);
        $this->provider = ['paypal_verified' => 'SUCCESS'];

        Http::fake(function (Request $request) {
            $path = parse_url($request->url(), PHP_URL_PATH);

            return match (true) {
                $path === '/v1/oauth2/token' => Http::response(['access_token' => 'A21', 'expires_in' => 3600]),
                $path === '/v2/checkout/orders' => Http::response(['id' => 'ORDER1', 'status' => 'PAYER_ACTION_REQUIRED', 'links' => [['rel' => 'payer-action', 'href' => 'https://www.sandbox.paypal.com/checkoutnow?token=ORDER1']]], 201),
                $path === '/v2/checkout/orders/ORDER1' => Http::response(['id' => 'ORDER1', 'status' => 'APPROVED']),
                $path === '/v2/checkout/orders/ORDER1/capture' => Http::response(['id' => 'ORDER1', 'status' => 'COMPLETED', 'purchase_units' => [['payments' => ['captures' => [['id' => 'CAP1', 'status' => 'COMPLETED', 'amount' => ['currency_code' => 'USD', 'value' => '50.00']]]]]]], 201),
                $path === '/v1/notifications/verify-webhook-signature' => Http::response(['verification_status' => $this->provider['paypal_verified']]),
                default => Http::response([], 404),
            };
        });

        $this->portal($user, $account)->post(route('portal.billing.invoices.pay', $invoice), ['idempotency_key' => (string) Str::uuid()])
            ->assertRedirect('https://www.sandbox.paypal.com/checkoutnow?token=ORDER1');
        Http::assertSent(fn (Request $request) => str_starts_with($request->url(), 'https://api-m.sandbox.paypal.com/v2/checkout/orders')
            && $request['purchase_units'][0]['amount'] === ['currency_code' => 'USD', 'value' => '50.00']);
        $attempt = PaymentAttempt::query()->sole();

        // Returning captures the approved order.
        $this->portal($user, $account)->get(route('portal.billing.checkout.return', ['attempt' => $attempt->id, 'result' => 'success', 'token' => 'ORDER1']))
            ->assertInertia(fn ($page) => $page->where('status', 'succeeded'));
        $this->assertSame('paid', $invoice->fresh()->status);

        $event = json_encode(['id' => 'WH-EVT-1', 'event_type' => 'PAYMENT.CAPTURE.COMPLETED', 'resource' => [
            'id' => 'CAP1', 'status' => 'COMPLETED', 'amount' => ['currency_code' => 'USD', 'value' => '50.00'],
            'supplementary_data' => ['related_ids' => ['order_id' => 'ORDER1']],
        ]]);
        $headers = ['CONTENT_TYPE' => 'application/json', 'HTTP_PAYPAL_TRANSMISSION_SIG' => 'sig', 'HTTP_PAYPAL_TRANSMISSION_ID' => 't1', 'HTTP_PAYPAL_TRANSMISSION_TIME' => now()->toIso8601String(), 'HTTP_PAYPAL_AUTH_ALGO' => 'SHA256withRSA', 'HTTP_PAYPAL_CERT_URL' => 'https://api.sandbox.paypal.com/cert.pem'];

        // The same capture by webhook is recorded once.
        $this->call('POST', route('billing.webhooks.receive', 'paypal'), [], [], [], $headers, $event)->assertOk();
        $this->assertSame(1, Payment::query()->count());
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/verify-webhook-signature') && $request['webhook_id'] === 'WH-1');

        $this->provider['paypal_verified'] = 'FAILURE';
        $this->call('POST', route('billing.webhooks.receive', 'paypal'), [], [], [], $headers, $event)->assertStatus(401);

        // Only the configured gateway's webhook is open.
        $this->call('POST', route('billing.webhooks.receive', 'stripe'), [], [], [], ['CONTENT_TYPE' => 'application/json'], '{}')->assertNotFound();
    }

    public function test_khalti_is_confirmed_only_by_lookup_and_reconciliation(): void
    {
        [$user, $account] = $this->member();
        $invoice = $this->invoice($account, 2500, 'NPR');
        $this->gateway('khalti', ['gateway_secret_key' => 'test_secret_key']);
        $this->provider = ['khalti_status' => 'Pending'];

        Http::fake([
            'dev.khalti.com/api/v2/epayment/initiate/' => Http::response(['pidx' => 'PIDX1', 'payment_url' => 'https://test-pay.khalti.com/?pidx=PIDX1']),
            'dev.khalti.com/api/v2/epayment/lookup/' => fn () => Http::response(['pidx' => 'PIDX1', 'total_amount' => 250000, 'status' => $this->provider['khalti_status'], 'transaction_id' => 'T1']),
        ]);

        $this->portal($user, $account)->post(route('portal.billing.invoices.pay', $invoice), ['idempotency_key' => (string) Str::uuid()])
            ->assertRedirect('https://test-pay.khalti.com/?pidx=PIDX1');
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/epayment/initiate/') && $request['amount'] === 250000 && $request->hasHeader('Authorization', 'Key test_secret_key'));
        $attempt = PaymentAttempt::query()->sole();

        // The return URL claims success, but Khalti says pending: nothing is paid.
        $this->portal($user, $account)->get(route('portal.billing.checkout.return', ['attempt' => $attempt->id, 'result' => 'success', 'pidx' => 'PIDX1', 'status' => 'Completed']))
            ->assertInertia(fn ($page) => $page->where('status', 'requires_action'));
        $this->assertSame('open', $invoice->fresh()->status);

        // The customer never comes back; reconciliation finds the payment.
        $this->provider['khalti_status'] = 'Completed';
        $this->travel(15)->minutes();
        $this->artisan('billing:reconcile-payments')->assertSuccessful();
        $this->assertSame('paid', $invoice->fresh()->status);
        $this->assertSame('2500.00', Payment::query()->sole()->amount);

        // Khalti takes only NPR.
        $usd = $this->invoice($account, 20, 'USD');
        $this->portal($user, $account)->post(route('portal.billing.invoices.pay', $usd), ['idempotency_key' => (string) Str::uuid()])
            ->assertSessionHas('error', 'Khalti cannot take payments in USD. Please contact billing support.');
        $this->assertSame('failed', PaymentAttempt::query()->where('invoice_id', $usd->id)->sole()->status);
    }

    public function test_esewa_signed_form_and_status_check(): void
    {
        [$user, $account] = $this->member();
        $invoice = $this->invoice($account, 100, 'NPR');
        $this->gateway('esewa', ['gateway_public_key' => 'EPAYTEST', 'gateway_secret_key' => self::ESEWA_SECRET]);

        Http::fake(['rc.esewa.com.np/api/epay/transaction/status/*' => fn (Request $request) => Http::response([
            'product_code' => 'EPAYTEST', 'transaction_uuid' => $request['transaction_uuid'], 'total_amount' => 100.0, 'status' => 'COMPLETE', 'ref_id' => 'R1',
        ])]);

        $response = $this->portal($user, $account)->post(route('portal.billing.invoices.pay', $invoice), ['idempotency_key' => (string) Str::uuid()]);
        $attempt = PaymentAttempt::query()->sole();
        $response->assertRedirect(route('portal.billing.checkout.form', $attempt));

        $expected = base64_encode(hash_hmac('sha256', "total_amount=100.00,transaction_uuid={$attempt->id},product_code=EPAYTEST", self::ESEWA_SECRET, true));
        $this->portal($user, $account)->get(route('portal.billing.checkout.form', $attempt))->assertInertia(fn ($page) => $page
            ->component('Portal/Billing/CheckoutForm')
            ->where('action', 'https://rc-epay.esewa.com.np/api/epay/main/v2/form')
            ->where('fields.signature', $expected)
            ->where('fields.total_amount', '100.00'));

        // Data whose signature does not match is ignored.
        $forged = $this->esewaData($attempt->id, 'not-the-secret');
        $this->portal($user, $account)->get(route('portal.billing.checkout.return', ['attempt' => $attempt->id, 'result' => 'success', 'data' => $forged]))
            ->assertInertia(fn ($page) => $page->where('status', 'requires_action'));
        Http::assertNothingSent();

        $this->portal($user, $account)->get(route('portal.billing.checkout.return', ['attempt' => $attempt->id, 'result' => 'success', 'data' => $this->esewaData($attempt->id, self::ESEWA_SECRET)]))
            ->assertInertia(fn ($page) => $page->where('status', 'succeeded'));
        $this->assertSame('paid', $invoice->fresh()->status);
        Http::assertSent(fn (Request $request) => $request['product_code'] === 'EPAYTEST' && $request['transaction_uuid'] === $attempt->id && $request['total_amount'] === '100.00');
    }

    public function test_a_confirmed_amount_above_the_invoice_is_refused(): void
    {
        [$user, $account] = $this->member();
        $invoice = $this->invoice($account, 50, 'USD');
        $this->gateway('stripe', ['gateway_secret_key' => 'sk_test_123', 'gateway_webhook_secret' => 'whsec_test']);
        Http::fake(['api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_test_2', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_2'])]);
        $this->portal($user, $account)->post(route('portal.billing.invoices.pay', $invoice), ['idempotency_key' => (string) Str::uuid()]);

        $event = json_encode(['id' => 'evt_2', 'type' => 'checkout.session.completed', 'data' => ['object' => [
            'id' => 'cs_test_2', 'object' => 'checkout.session', 'payment_status' => 'paid', 'amount_total' => 999900, 'currency' => 'usd',
        ]]]);

        $this->stripeWebhook($event, 'whsec_test')->assertStatus(422);
        $this->assertSame('open', $invoice->fresh()->status);
        $this->assertSame(0, Payment::query()->count());
    }

    private function stripeWebhook(string $payload, string $secret)
    {
        $time = time();
        $signature = hash_hmac('sha256', "{$time}.{$payload}", $secret);

        return $this->call('POST', route('billing.webhooks.receive', 'stripe'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => "t={$time},v1={$signature}",
        ], $payload);
    }

    private function esewaData(string $uuid, string $secret): string
    {
        $data = ['transaction_code' => '000AWEO', 'status' => 'COMPLETE', 'total_amount' => '100.0', 'transaction_uuid' => $uuid, 'product_code' => 'EPAYTEST', 'signed_field_names' => 'transaction_code,status,total_amount,transaction_uuid,product_code,signed_field_names'];
        $message = collect(explode(',', $data['signed_field_names']))->map(fn ($field) => $field.'='.$data[$field])->implode(',');
        $data['signature'] = base64_encode(hash_hmac('sha256', $message, $secret, true));

        return base64_encode(json_encode($data));
    }

    private function gateway(string $key, array $values): void
    {
        foreach (['default_gateway' => $key, 'gateway_mode' => 'sandbox', ...$values] as $name => $value) {
            PlatformSetting::query()->updateOrCreate(['group' => 'payment', 'key' => $name], ['value' => ['value' => $value], 'encrypted' => true, 'is_sensitive' => false]);
        }

        app(PlatformSettingsService::class)->clear();
    }

    private function portal(PortalUser $user, CustomerAccount $account): static
    {
        return $this->actingAs($user, 'portal')->withSession(['portal.active_customer_account_id' => $account->id]);
    }

    private function invoice(CustomerAccount $account, float $total, string $currency): Invoice
    {
        return Invoice::create([
            'customer_account_id' => $account->id, 'number' => 'INV-'.Str::upper(Str::random(6)), 'status' => 'open',
            'subtotal' => $total, 'tax_total' => 0, 'total' => $total, 'currency' => $currency,
        ]);
    }

    private function member(): array
    {
        $user = PortalUser::factory()->create();
        $account = CustomerAccount::factory()->create(['primary_owner_user_id' => $user->id]);
        $account->users()->attach($user, ['role' => 'owner', 'can_manage_services' => true, 'can_manage_billing' => true, 'can_manage_members' => true, 'can_manage_support' => true, 'joined_at' => now(), 'created_at' => now(), 'updated_at' => now()]);

        return [$user, $account];
    }
}
