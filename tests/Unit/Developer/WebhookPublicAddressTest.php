<?php

namespace Tests\Unit\Developer;

use App\Exceptions\Knowledge\UnsafeUrlException;
use App\Services\Knowledge\Crawler\UrlSafetyGuard;
use Tests\TestCase;

class WebhookPublicAddressTest extends TestCase
{
    public function test_public_only_validation_is_independent_of_the_crawler_private_network_setting(): void
    {
        config(['knowledge.crawler.security.allow_private_networks' => true]);
        $guard = app(UrlSafetyGuard::class);
        $this->assertSame(['93.184.215.14'], $guard->publicAddresses('https://93.184.215.14/webhooks'));

        $this->expectException(UnsafeUrlException::class);
        $guard->publicAddresses('https://127.0.0.1/webhooks');
    }
}
