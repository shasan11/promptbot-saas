<?php

namespace App\Jobs\Experience;

use App\Jobs\Concerns\TenantAware;
use App\Services\Experience\CsatService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendCsatSurveyJob implements ShouldQueue
{
    use Queueable, TenantAware;

    public function __construct(
        private string $type,
        private string $resource,
        private string $survey,
        private string $scheme,
    ) {
        $this->captureTenant();
    }

    public function handle(CsatService $csat): void
    {
        $csat->deliver($this->type, $this->resource, $this->survey, $this->scheme);
    }
}
