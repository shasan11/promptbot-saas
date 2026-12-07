<?php

namespace App\Http\Controllers;

use App\Services\Billing\PaymentGatewayManager;
use App\Services\Platform\PaymentAttemptService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Receives each provider's own webhook (Stripe, PayPal) for the gateway
 * chosen in settings. The provider's signature is checked, the event is
 * matched to the payment attempt by its reference, and the result goes
 * through PaymentWebhookService, which records each result once.
 */
class PaymentWebhookController extends Controller
{
    public function __invoke(Request $request, string $provider, PaymentGatewayManager $gateways, PaymentAttemptService $attempts): JsonResponse
    {
        $provider = strtolower($provider);
        $gateway = $gateways->for($provider);
        abort_unless($gateway && $provider === $gateways->defaultKey(), 404);

        if (! $gateway->verifyWebhook($request)) {
            Log::warning('Payment webhook rejected: bad or missing signature.', ['provider' => $provider, 'ip' => $request->ip()]);

            return response()->json(['accepted' => false], 401);
        }

        $result = $gateway->normalizeEvent($request);

        if (! $result) {
            return response()->json(['accepted' => true, 'ignored' => true]);
        }

        $attempt = $attempts->findByReference($provider, (string) $result['reference']);

        if (! $attempt) {
            Log::warning('Payment webhook for an unknown checkout.', ['provider' => $provider, 'reference' => $result['reference']]);

            return response()->json(['accepted' => true, 'ignored' => true]);
        }

        $attempt = $attempts->complete($attempt, $result);

        return response()->json(['accepted' => true, 'status' => $attempt->status]);
    }
}
