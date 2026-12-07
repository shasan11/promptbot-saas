<?php

namespace App\Console\Commands;

use App\Models\PaymentAttempt;
use App\Services\Billing\PaymentGatewayManager;
use App\Services\Platform\PaymentAttemptService;
use Illuminate\Console\Command;
use Throwable;

/**
 * Asks the provider about checkouts still open or pending from the last two
 * days. Khalti and eSewa send no webhooks, so a customer who pays and closes
 * the tab before returning is only noticed here; for Stripe and PayPal it
 * covers missed webhooks (and captures approved PayPal orders).
 */
class ReconcilePaymentsCommand extends Command
{
    protected $signature = 'billing:reconcile-payments {--hours=48 : How far back to look}';

    protected $description = 'Confirm open online payment attempts with their payment provider.';

    public function handle(PaymentGatewayManager $gateways, PaymentAttemptService $attempts): int
    {
        $checked = 0;
        $settled = 0;

        PaymentAttempt::query()
            ->whereIn('status', ['requires_action', 'processing'])
            ->whereIn('provider', array_keys(PaymentGatewayManager::GATEWAYS))
            ->whereNotNull('provider_reference')
            // Give the customer time to finish paying first.
            ->where('created_at', '<=', now()->subMinutes(10))
            ->where('created_at', '>=', now()->subHours(max(1, (int) $this->option('hours'))))
            ->orderBy('created_at')
            ->limit(200)
            ->get()
            ->each(function (PaymentAttempt $attempt) use ($gateways, $attempts, &$checked, &$settled): void {
                $checked++;

                try {
                    $result = $gateways->for($attempt->provider)?->confirm($attempt);

                    if ($result) {
                        $attempts->complete($attempt, $result);
                        $settled++;
                    }
                } catch (Throwable $exception) {
                    report($exception);
                }
            });

        $this->info("Checked {$checked} payment attempts; {$settled} updated.");

        return self::SUCCESS;
    }
}
