<?php

namespace App\Services\AI\Providers;

class XaiProvider extends AbstractOpenAiCompatibleProvider
{
    public function driverKey(): string
    {
        return 'xai';
    }
}
