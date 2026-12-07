<?php

namespace App\Services\Billing;

use App\Contracts\Billing\PaymentGateway;
use App\Services\Billing\Gateways\EsewaGateway;
use App\Services\Billing\Gateways\KhaltiGateway;
use App\Services\Billing\Gateways\PayPalGateway;
use App\Services\Billing\Gateways\StripeGateway;
use App\Services\Platform\PlatformSettingsService;

/**
 * The payment providers PromptBot can take money through, and the one
 * chosen in Admin > Settings > Payments. "manual" has no gateway: customers
 * are told to contact billing support.
 */
class PaymentGatewayManager
{
    public const GATEWAYS = [
        'stripe' => StripeGateway::class,
        'paypal' => PayPalGateway::class,
        'khalti' => KhaltiGateway::class,
        'esewa' => EsewaGateway::class,
    ];

    public function __construct(private readonly PlatformSettingsService $settings) {}

    public function defaultKey(): string
    {
        return (string) $this->settings->get('payment', 'default_gateway', 'manual');
    }

    /** The configured gateway, or null for manual payment. */
    public function current(): ?PaymentGateway
    {
        return $this->for($this->defaultKey());
    }

    public function for(string $key): ?PaymentGateway
    {
        $class = self::GATEWAYS[strtolower($key)] ?? null;

        return $class ? app($class) : null;
    }

    /**
     * Options for the settings dropdown: manual plus every gateway with an adapter.
     *
     * @return array<int, array{value: string, label: string}>
     */
    public function options(): array
    {
        return [
            ['value' => 'manual', 'label' => 'Manual'],
            ...collect(self::GATEWAYS)->map(fn ($class, $key) => ['value' => $key, 'label' => app($class)->label()])->values()->all(),
        ];
    }
}
