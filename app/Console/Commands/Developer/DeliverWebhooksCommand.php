<?php

namespace App\Console\Commands\Developer;

use App\Enums\TenantStatus;
use App\Exceptions\Knowledge\UnsafeUrlException;
use App\Models\Tenant;
use App\Services\Knowledge\Crawler\UrlSafetyGuard;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

class DeliverWebhooksCommand extends Command
{
    protected $signature = 'webhooks:deliver {--tenant=*}';

    protected $description = 'Deliver queued tenant webhooks with HMAC signatures and retry backoff';

    public function handle(UrlSafetyGuard $guard): int
    {
        Tenant::where('status', TenantStatus::Active)
            ->when($this->option('tenant'), fn ($tenants, $ids) => $tenants->whereIn('id', $ids))
            ->each(function (Tenant $tenant) use ($guard): void {
                try {
                    tenancy()->initialize($tenant);
                    $this->deliverTenant($guard);
                } catch (Throwable $exception) {
                    report($exception);
                } finally {
                    if (tenancy()->initialized) {
                        tenancy()->end();
                    }
                }
            });

        return self::SUCCESS;
    }

    private function deliverTenant(UrlSafetyGuard $guard): void
    {
        DB::table('outbound_webhook_deliveries as deliveries')
            ->join('outbound_webhooks as hooks', 'hooks.id', '=', 'deliveries.outbound_webhook_id')
            ->where('hooks.active', true)->whereIn('deliveries.status', ['pending', 'retrying'])
            ->where('deliveries.next_attempt_at', '<=', now())->orderBy('deliveries.id')->limit(100)
            ->get(['deliveries.*', 'hooks.url', 'hooks.secret_encrypted'])
            ->each(fn ($delivery) => $this->deliver($delivery, $guard));
    }

    private function deliver(object $delivery, UrlSafetyGuard $guard): void
    {
        // Claim the attempt for a bounded time so a second worker cannot send it concurrently.
        $record = DB::table('outbound_webhook_deliveries')->where('id', $delivery->id);
        if (! (clone $record)->whereIn('status', ['pending', 'retrying'])->where('next_attempt_at', '<=', now())
            ->update(['next_attempt_at' => now()->addMinutes(2), 'updated_at' => now()])) {
            return;
        }

        $attempt = $delivery->attempts + 1;
        $success = false;
        $permanent = false;
        $code = null;
        $message = null;
        try {
            $options = $this->publicHttpsOptions($delivery->url, $guard);
            $signature = hash_hmac('sha256', $delivery->payload, Crypt::decryptString($delivery->secret_encrypted));
            $response = Http::timeout(10)->withOptions($options)->withHeaders([
                'X-PromptBot-Event' => $delivery->event, 'X-PromptBot-Delivery' => $delivery->event_id,
                'X-PromptBot-Signature' => 'sha256='.$signature,
            ])->withBody($delivery->payload, 'application/json')->post($delivery->url);
            $code = $response->status();
            $success = $response->successful();
            $permanent = $response->redirect();
            $message = $permanent ? 'Webhook endpoints must accept delivery without redirecting.' : null;
        } catch (UnsafeUrlException) {
            $permanent = true;
            $message = 'Only public HTTPS endpoints are allowed.';
        } catch (Throwable) {
            $message = 'The webhook delivery failed before a valid response was received.';
        }

        $status = $success ? 'delivered' : (($permanent || $attempt >= 8) ? 'failed' : 'retrying');
        $record->update([
            'attempts' => $attempt, 'status' => $status, 'response_code' => $code, 'response_excerpt' => $message,
            'delivered_at' => $success ? now() : null,
            'next_attempt_at' => $status === 'retrying' ? now()->addMinutes(min(1440, 2 ** $attempt)) : null,
            'updated_at' => now(),
        ]);
    }

    private function publicHttpsOptions(string $url, UrlSafetyGuard $guard): array
    {
        if (parse_url($url, PHP_URL_SCHEME) !== 'https') {
            throw UnsafeUrlException::blocked($url, 'HTTPS is required');
        }
        $addresses = $guard->publicAddresses($url);
        $host = trim((string) parse_url($url, PHP_URL_HOST), '[]');
        $options = ['allow_redirects' => false, 'proxy' => ''];
        if (! filter_var($host, FILTER_VALIDATE_IP)) {
            if (! defined('CURLOPT_RESOLVE')) {
                throw UnsafeUrlException::blocked($url, 'DNS pinning is unavailable');
            }
            $port = parse_url($url, PHP_URL_PORT) ?? 443;
            $address = str_contains($addresses[0], ':') ? '['.$addresses[0].']' : $addresses[0];
            $options['curl'] = [CURLOPT_RESOLVE => ["{$host}:{$port}:{$address}"]];
        }

        return $options;
    }
}
