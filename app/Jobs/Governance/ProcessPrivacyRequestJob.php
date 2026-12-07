<?php

namespace App\Jobs\Governance;

use App\Jobs\Concerns\TenantAware;
use App\Models\Governance\PrivacyRequest;
use App\Services\Governance\PrivacyRequestService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Runs an approved privacy request (export or erasure) in its workspace.
 */
class ProcessPrivacyRequestJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, TenantAware;

    public int $timeout = 900;

    public int $tries = 1;

    public function __construct(private readonly int $privacyRequestId)
    {
        $this->captureTenant();
    }

    public function handle(PrivacyRequestService $privacy): void
    {
        $request = PrivacyRequest::query()->find($this->privacyRequestId);

        if ($request) {
            $privacy->process($request);
        }
    }
}
