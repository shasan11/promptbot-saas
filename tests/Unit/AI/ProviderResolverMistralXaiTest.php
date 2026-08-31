<?php

namespace Tests\Unit\AI;

use App\Models\AI\ProviderConfig;
use App\Services\AI\ProviderResolverService;
use NeuronAI\Providers\Mistral\Mistral;
use NeuronAI\Providers\XAI\Grok;
use Tests\TestCase;

/**
 * Mistral and xAI were listed in product docs as supported providers, but
 * `ProviderResolverService::resolve()` only ever matched openai/anthropic/
 * gemini/openai_compatible/ollama — selecting either in the workspace
 * Providers UI would have hit the `unsupported_provider` fallback the first
 * time an agent tried to use it, despite Neuron AI already shipping native
 * classes for both. These confirm the resolver actually reaches them.
 */
class ProviderResolverMistralXaiTest extends TestCase
{
    private function config(string $provider): ProviderConfig
    {
        $config = new ProviderConfig([
            'name' => 'Test', 'provider' => $provider, 'enabled' => true,
            'default_chat_model' => 'placeholder-model', 'credentials_encrypted' => ['api_key' => 'test-key'],
        ]);
        $config->exists = false;

        return $config;
    }

    public function test_mistral_resolves_to_neurons_native_mistral_provider(): void
    {
        $provider = app(ProviderResolverService::class)->resolve($this->config('mistral'));

        $this->assertInstanceOf(Mistral::class, $provider);
    }

    public function test_xai_resolves_to_neurons_native_grok_provider(): void
    {
        $provider = app(ProviderResolverService::class)->resolve($this->config('xai'));

        $this->assertInstanceOf(Grok::class, $provider);
    }
}
