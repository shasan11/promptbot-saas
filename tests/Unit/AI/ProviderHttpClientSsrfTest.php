<?php

namespace Tests\Unit\AI;

use App\Models\AI\ProviderConfig;
use App\Services\AI\ProviderResolverService;
use ReflectionProperty;
use Tests\TestCase;

/**
 * `UrlSafetyGuard` validates a provider's configured base URL once, but says
 * nothing about a *redirect response* from that endpoint — and Guzzle
 * follows redirects by default. A malicious or compromised custom/Ollama
 * endpoint could 302 the request that actually carries data (not the one
 * that was validated) to a cloud metadata address or another tenant's
 * internal service, and it would be followed silently. This pins the fix:
 * every provider's underlying HTTP client has redirects disabled.
 */
class ProviderHttpClientSsrfTest extends TestCase
{
    public function test_resolved_provider_http_client_has_redirects_disabled(): void
    {
        $config = new ProviderConfig([
            'name' => 'Test', 'provider' => 'xai', 'enabled' => true,
            'default_chat_model' => 'grok-beta', 'credentials_encrypted' => ['api_key' => 'test-key'],
        ]);
        $config->exists = false;

        $provider = app(ProviderResolverService::class)->resolve($config);
        $httpClient = $provider->getHttpClient();

        $options = new ReflectionProperty($httpClient, 'options');
        $options->setAccessible(true);

        $this->assertSame(false, $options->getValue($httpClient)['allow_redirects'] ?? null, 'The AI provider HTTP client must not follow redirects — see ProviderResolverService::resolve().');
    }
}
