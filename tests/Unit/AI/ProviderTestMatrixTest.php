<?php

namespace Tests\Unit\AI;

use App\Enums\AI\ProviderStatus;
use App\Exceptions\AI\AIProviderException;
use App\Models\AI\ProviderConfig;
use App\Services\AI\ProviderCapabilityService;
use App\Services\AI\ProviderErrorClassifier;
use App\Services\AI\ProviderResolverService;
use Illuminate\Validation\ValidationException;
use NeuronAI\Exceptions\HttpException;
use NeuronAI\HttpClient\HttpResponse;
use NeuronAI\Providers\Anthropic\Anthropic;
use NeuronAI\Providers\Gemini\Gemini;
use NeuronAI\Providers\Mistral\Mistral;
use NeuronAI\Providers\Ollama\Ollama;
use NeuronAI\Providers\OpenAI\Responses\OpenAIResponses;
use NeuronAI\Providers\OpenAILike;
use NeuronAI\Providers\XAI\Grok;
use ReflectionProperty;
use RuntimeException;
use Tests\TestCase;

/**
 * The provider test matrix §59 of the hardening request asks for, scoped to
 * what is actually PromptBot's own responsibility rather than Neuron AI's:
 * does every supported provider string resolve to the right client, is a
 * provider failure classified into the right safe/retryable category
 * without leaking upstream detail, does capability checking actually block
 * an unsupported request before it reaches a provider, and are stored
 * credentials genuinely never serialisable. None of this makes a live
 * network call — HTTP-level behaviour of each vendor's API is Neuron AI's
 * own test suite's responsibility, not a reason to re-mock seven vendors'
 * wire formats here.
 */
class ProviderTestMatrixTest extends TestCase
{
    private function config(string $provider, array $overrides = []): ProviderConfig
    {
        $config = new ProviderConfig(array_merge([
            'name' => 'Test', 'provider' => $provider, 'enabled' => true,
            'default_chat_model' => 'placeholder-model', 'credentials_encrypted' => ['api_key' => 'sk-test-secret'],
        ], $overrides));
        $config->exists = false;

        return $config;
    }

    // --- Resolver: every supported provider reaches the right client ---

    public function test_resolver_matrix_maps_every_supported_provider_to_its_client(): void
    {
        $resolver = app(ProviderResolverService::class);

        $this->assertInstanceOf(OpenAIResponses::class, $resolver->resolve($this->config('openai')));
        $this->assertInstanceOf(Anthropic::class, $resolver->resolve($this->config('anthropic')));
        $this->assertInstanceOf(Gemini::class, $resolver->resolve($this->config('gemini')));
        $this->assertInstanceOf(Mistral::class, $resolver->resolve($this->config('mistral')));
        $this->assertInstanceOf(Grok::class, $resolver->resolve($this->config('xai')));
        // A direct IP, not a hostname: assertSafe() short-circuits to a plain
        // filter_var() IP check for one, skipping DNS resolution entirely —
        // this proves the endpoint-validated path without any live network
        // dependency in the test.
        $this->assertInstanceOf(OpenAILike::class, $resolver->resolve($this->config('openai_compatible', ['base_url' => 'https://8.8.8.8/v1'])));
        // Forced off regardless of this machine's .env: the private-endpoint
        // bypass reads a *tenant* setting, which does not exist for a Unit
        // test with no tenancy initialized — this asserts the normal
        // (non-bypass) validated path, which every ollama URL takes anyway
        // in a workspace that has not explicitly opted into private endpoints.
        config(['ai.providers.ollama.allow_private_endpoints' => false]);
        $this->assertInstanceOf(Ollama::class, $resolver->resolve($this->config('ollama', ['base_url' => 'https://8.8.8.8:11434'])));
    }

    public function test_disabled_provider_is_refused_even_for_a_supported_type(): void
    {
        $this->expectException(AIProviderException::class);
        app(ProviderResolverService::class)->resolve($this->config('openai', ['enabled' => false]));
    }

    public function test_provider_with_open_circuit_is_refused(): void
    {
        $this->expectException(AIProviderException::class);
        app(ProviderResolverService::class)->resolve($this->config('openai', ['circuit_open_until' => now()->addMinutes(5)]));
    }

    public function test_missing_credential_is_refused_before_any_request(): void
    {
        $this->expectException(AIProviderException::class);
        app(ProviderResolverService::class)->resolve($this->config('openai', ['credentials_encrypted' => []]));
    }

    public function test_every_resolved_provider_client_has_redirects_disabled(): void
    {
        foreach (['openai', 'anthropic', 'gemini', 'mistral', 'xai'] as $provider) {
            $client = app(ProviderResolverService::class)->resolve($this->config($provider))->getHttpClient();
            $options = new ReflectionProperty($client, 'options');
            $options->setAccessible(true);
            $this->assertSame(false, $options->getValue($client)['allow_redirects'] ?? null, "[{$provider}] must not follow redirects — see the SSRF finding this pins.");
        }
    }

    // --- Error classification: every category, and no leaked secrets ---

    private function httpFailure(int $status, string $body = ''): HttpException
    {
        return new HttpException('request failed', response: new HttpResponse($status, $body));
    }

    public function test_authentication_failures_are_classified_and_non_retryable(): void
    {
        foreach ([401, 403] as $status) {
            $result = (new ProviderErrorClassifier)->classify($this->httpFailure($status));
            $this->assertSame('authentication_failed', $result->safeCode);
            $this->assertFalse($result->retryable);
        }
    }

    public function test_rate_limit_is_classified_and_retryable(): void
    {
        $result = (new ProviderErrorClassifier)->classify($this->httpFailure(429));
        $this->assertSame('rate_limited', $result->safeCode);
        $this->assertTrue($result->retryable);
    }

    public function test_server_errors_are_classified_as_retryable_unavailable(): void
    {
        foreach ([500, 502, 503, 529] as $status) {
            $result = (new ProviderErrorClassifier)->classify($this->httpFailure($status));
            $this->assertSame('provider_unavailable', $result->safeCode, "status {$status}");
            $this->assertTrue($result->retryable);
        }
    }

    public function test_not_found_is_classified_as_non_retryable_configuration_error(): void
    {
        $result = (new ProviderErrorClassifier)->classify($this->httpFailure(404));
        $this->assertSame('model_or_endpoint_not_found', $result->safeCode);
        $this->assertFalse($result->retryable);
    }

    public function test_timeout_message_is_classified_as_retryable_without_a_status_code(): void
    {
        $result = (new ProviderErrorClassifier)->classify(new RuntimeException('cURL error 28: Operation timed out after 30000 milliseconds'));
        $this->assertSame('timeout', $result->safeCode);
        $this->assertTrue($result->retryable);
    }

    public function test_dns_failure_message_is_classified_as_retryable_connection_failure(): void
    {
        $result = (new ProviderErrorClassifier)->classify(new RuntimeException('cURL error 6: Could not resolve host: api.example.invalid'));
        $this->assertSame('connection_failed', $result->safeCode);
        $this->assertTrue($result->retryable);
    }

    public function test_unrecognised_failure_falls_back_to_generic_non_retryable_error(): void
    {
        $result = (new ProviderErrorClassifier)->classify(new RuntimeException('something unexpected'));
        $this->assertSame('provider_error', $result->safeCode);
        $this->assertFalse($result->retryable);
    }

    public function test_already_classified_exception_passes_through_unchanged(): void
    {
        $original = new AIProviderException('rate_limited', 'x', true);
        $this->assertSame($original, (new ProviderErrorClassifier)->classify($original));
    }

    public function test_classification_never_leaks_the_api_key_from_the_exception_message(): void
    {
        $result = (new ProviderErrorClassifier)->classify(new RuntimeException('rejected token sk-live-abc123secret'));
        $this->assertStringNotContainsString('sk-live-abc123secret', $result->getMessage());
    }

    // --- Capability routing: reject before a request is ever made ---

    public function test_capability_check_passes_for_a_supported_combination(): void
    {
        app(ProviderCapabilityService::class)->ensure($this->config('mistral'), ['chat', 'tool_calling']);
        $this->addToAssertionCount(1);
    }

    public function test_capability_check_blocks_an_unsupported_combination(): void
    {
        $this->expectException(ValidationException::class);
        // Mistral's Neuron adapter has no embeddings trait — see config/ai.php.
        app(ProviderCapabilityService::class)->ensure($this->config('mistral'), ['embeddings']);
    }

    public function test_provider_level_capability_override_takes_precedence_over_config(): void
    {
        $config = $this->config('mistral', ['capabilities' => ['chat']]);
        $this->assertSame(['chat'], app(ProviderCapabilityService::class)->available($config));
    }

    // --- Credential redaction ---

    public function test_credentials_never_appear_in_array_or_json_serialization(): void
    {
        $config = $this->config('openai');
        $this->assertArrayNotHasKey('credentials_encrypted', $config->toArray());
        $this->assertStringNotContainsString('sk-test-secret', $config->toJson());
    }

    public function test_safe_payload_exposes_only_a_configured_boolean_never_the_key(): void
    {
        $config = $this->config('openai');
        $config->status = ProviderStatus::Healthy;
        $payload = $config->safePayload();

        $this->assertTrue($payload['credential_configured']);
        $this->assertArrayNotHasKey('credentials_encrypted', $payload);
        $this->assertStringNotContainsString('sk-test-secret', json_encode($payload));
    }

    public function test_ollama_reports_configured_even_without_an_api_key(): void
    {
        $config = $this->config('ollama', ['credentials_encrypted' => [], 'base_url' => 'https://8.8.8.8:11434']);
        $config->status = ProviderStatus::Healthy;
        $this->assertTrue($config->safePayload()['credential_configured']);
    }
}
