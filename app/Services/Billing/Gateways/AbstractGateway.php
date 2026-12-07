<?php

namespace App\Services\Billing\Gateways;

use App\Contracts\Billing\PaymentGateway;
use App\Services\Billing\PaymentGatewayException;
use App\Services\Platform\PlatformSettingsService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Credentials come from Admin > Settings > Payments: the public key, secret
 * key and webhook secret fields mean something different per provider (see
 * each gateway), and "Gateway mode" picks the sandbox or live endpoints.
 */
abstract class AbstractGateway implements PaymentGateway
{
    private const TIMEOUT_SECONDS = 20;

    /** Currencies without minor units (Stripe's list). */
    private const ZERO_DECIMAL = ['BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA', 'PYG', 'RWF', 'UGX', 'VND', 'VUV', 'XAF', 'XOF', 'XPF'];

    public function __construct(protected readonly PlatformSettingsService $settings) {}

    protected function sandbox(): bool
    {
        return $this->settings->get('payment', 'gateway_mode', 'sandbox') !== 'live';
    }

    protected function publicKey(): string
    {
        return trim((string) $this->settings->get('payment', 'gateway_public_key', ''));
    }

    protected function secretKey(): string
    {
        return trim((string) $this->settings->get('payment', 'gateway_secret_key', ''));
    }

    protected function webhookSecret(): string
    {
        return trim((string) $this->settings->get('payment', 'gateway_webhook_secret', ''));
    }

    protected function requireSecret(): string
    {
        $secret = $this->secretKey();

        if ($secret === '') {
            throw new PaymentGatewayException('Online payment is not set up yet. Please contact billing support.');
        }

        return $secret;
    }

    protected function http(): PendingRequest
    {
        return Http::timeout(self::TIMEOUT_SECONDS)->connectTimeout(10)->acceptJson()->withUserAgent('PromptBot-Billing/1.0');
    }

    /**
     * Sends a request and turns network errors and error responses into a
     * PaymentGatewayException, logging the provider's answer.
     *
     * @param  callable(PendingRequest): Response  $send
     */
    protected function call(string $action, callable $send, bool $throwOnError = true): Response
    {
        try {
            $response = $send($this->http());
        } catch (ConnectionException $exception) {
            Log::warning("{$this->label()} {$action} failed: could not connect.", ['error' => $exception->getMessage()]);

            throw new PaymentGatewayException("{$this->label()} could not be reached. Please try again in a moment.", previous: $exception);
        }

        if ($throwOnError && $response->failed()) {
            Log::warning("{$this->label()} {$action} failed.", ['status' => $response->status(), 'body' => mb_substr($response->body(), 0, 2000)]);

            throw new PaymentGatewayException("{$this->label()} refused the request. Please try again or contact billing support.");
        }

        return $response;
    }

    protected function minorUnits(float|string $amount, string $currency): int
    {
        return in_array(strtoupper($currency), self::ZERO_DECIMAL, true)
            ? (int) round((float) $amount)
            : (int) round((float) $amount * 100);
    }

    protected function majorUnits(int|string $amount, string $currency): float
    {
        return in_array(strtoupper($currency), self::ZERO_DECIMAL, true) ? (float) $amount : round(((int) $amount) / 100, 2);
    }

    protected function decimal(float|string $amount): string
    {
        return number_format((float) $amount, 2, '.', '');
    }
}
