<?php

namespace Tests\Feature\Tenant\Administration;

use App\Enums\AI\ProviderStatus;
use App\Models\AI\ProviderConfig;
use App\Models\Feature;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AI\AgentConfigurationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

/**
 * The "Deployed AI agents" plan feature (`ai_agents`) had a real limit column
 * in the plan-editing UI that nothing ever read: AgentConfigurationService
 * had no idea a limit existed, so a tenant on a 3-agent plan could create as
 * many agents as they wanted — a billing leak, not just a display bug.
 */
class AIAgentPlanLimitTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    protected function tearDown(): void
    {
        $this->cleanUpTenants();
        parent::tearDown();
    }

    private function agentData(ProviderConfig $provider, string $name): array
    {
        return [
            'name' => $name, 'description' => null, 'purpose' => null,
            'system_instructions' => 'You are a helpful assistant.',
            'provider_config_id' => $provider->id, 'model' => $provider->default_chat_model,
            'temperature' => 0.4, 'max_tokens' => 2048, 'reasoning_effort' => 'off',
            'deployment_mode' => 'copilot', 'require_citations' => false,
            'human_approval_mode' => 'risk_based', 'auto_reply_enabled' => false,
            'max_context_tokens' => 4000, 'max_tool_calls' => 3, 'max_steps' => 8,
            'timeout_seconds' => 60, 'memory_enabled' => false, 'memory_strategy' => 'none',
        ];
    }

    public function test_creating_an_agent_beyond_the_plan_limit_is_rejected(): void
    {
        [$tenant] = $this->createTenantWithDomain();
        $owner = $this->createTenantUser($tenant, ['name' => 'Owner'], 'Tenant Owner');

        $plan = Plan::create(['name' => 'Limited Plan', 'slug' => 'limited-plan-'.$tenant->id, 'monthly_price' => 0, 'annual_price' => 0, 'currency' => 'USD', 'trial_days' => 0, 'is_active' => true, 'is_public' => false, 'sort_order' => 1]);
        $feature = Feature::firstOrCreate(['code' => 'ai_agents'], ['name' => 'Deployed AI agents', 'type' => 'limited', 'description' => 'Number of AI agents a workspace may deploy']);
        $plan->features()->attach($feature->id, ['enabled' => true, 'unlimited' => false, 'limit' => 1]);
        Subscription::create(['tenant_id' => $tenant->id, 'plan_id' => $plan->id, 'status' => 'active', 'billing_interval' => 'monthly', 'current_period_starts_at' => now(), 'current_period_ends_at' => now()->addMonth()]);

        tenancy()->initialize($tenant);

        $provider = ProviderConfig::create([
            'name' => 'Test OpenAI', 'provider' => 'openai', 'enabled' => true,
            'status' => ProviderStatus::Healthy, 'default_chat_model' => 'gpt-4o-mini',
            'credentials_encrypted' => ['api_key' => 'sk-test'],
        ]);

        $service = app(AgentConfigurationService::class);
        $owner = User::query()->find($owner->id);

        $service->create($this->agentData($provider, 'Agent One'), $owner);

        $this->expectException(ValidationException::class);
        $service->create($this->agentData($provider, 'Agent Two'), $owner);
    }

    public function test_unlimited_plan_allows_more_than_one_agent(): void
    {
        [$tenant] = $this->createTenantWithDomain();
        $owner = $this->createTenantUser($tenant, ['name' => 'Owner'], 'Tenant Owner');

        $plan = Plan::create(['name' => 'Unlimited Plan', 'slug' => 'unlimited-plan-'.$tenant->id, 'monthly_price' => 0, 'annual_price' => 0, 'currency' => 'USD', 'trial_days' => 0, 'is_active' => true, 'is_public' => false, 'sort_order' => 1]);
        $feature = Feature::firstOrCreate(['code' => 'ai_agents'], ['name' => 'Deployed AI agents', 'type' => 'limited', 'description' => 'Number of AI agents a workspace may deploy']);
        $plan->features()->attach($feature->id, ['enabled' => true, 'unlimited' => true]);
        Subscription::create(['tenant_id' => $tenant->id, 'plan_id' => $plan->id, 'status' => 'active', 'billing_interval' => 'monthly', 'current_period_starts_at' => now(), 'current_period_ends_at' => now()->addMonth()]);

        tenancy()->initialize($tenant);

        $provider = ProviderConfig::create([
            'name' => 'Test OpenAI', 'provider' => 'openai', 'enabled' => true,
            'status' => ProviderStatus::Healthy, 'default_chat_model' => 'gpt-4o-mini',
            'credentials_encrypted' => ['api_key' => 'sk-test'],
        ]);

        $service = app(AgentConfigurationService::class);
        $owner = User::query()->find($owner->id);

        $service->create($this->agentData($provider, 'Agent One'), $owner);
        $second = $service->create($this->agentData($provider, 'Agent Two'), $owner);

        $this->assertNotNull($second->id);
    }
}
