<?php

namespace Tests\Feature\AI;

use App\Enums\AI\AgentStatus;
use App\Enums\AI\ApprovalStatus;
use App\Enums\AI\DeploymentMode;
use App\Enums\Connections\ActionRiskLevel;
use App\Models\AI\Agent;
use App\Models\AI\ApprovalRequest;
use App\Models\AI\Run;
use App\Models\AI\ToolCall;
use App\Models\Connections\Connection;
use App\Models\Connections\ConnectionAction;
use App\Models\Connections\ConnectionActionExecution;
use App\Models\Connections\ConnectionAgentAccess;
use App\Services\AI\AIToolExecutionService;
use App\Services\AI\ApprovalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

/**
 * A high-risk action an AI agent asks for must run once a person approves
 * it. It used to be sent back to "waiting for approval" by the connection
 * layer, which nothing ever approves, while the approval showed "Executed".
 */
class ApprovedToolActionTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    protected function tearDown(): void
    {
        $this->cleanUpTenants();
        parent::tearDown();
    }

    public function test_an_approved_high_risk_ai_action_runs_once_and_cannot_be_replayed(): void
    {
        [$tenant] = $this->createTenantWithDomain();
        $reviewer = $this->createTenantUser($tenant, ['name' => 'Reviewer'], 'Tenant Administrator');

        tenancy()->initialize($tenant);

        try {
            $connection = Connection::query()->whereHas('integration', fn ($query) => $query->where('key', 'slack'))->firstOrFail();
            $action = ConnectionAction::create([
                'tenant_id' => tenant('id'),
                'connection_integration_id' => $connection->connection_integration_id,
                'connection_id' => $connection->id,
                'key' => 'archive_channel',
                'name' => 'Archive Channel',
                'risk_level' => ActionRiskLevel::High,
                'requires_approval' => false,
                'enabled_for_ai' => true,
                'enabled_for_workflows' => false,
                'input_schema' => ['type' => 'object', 'additionalProperties' => false],
                'status' => 'active',
            ]);
            ConnectionAgentAccess::create([
                'connection_id' => $connection->id,
                'agent_key' => 'ops-agent',
                'allowed_actions' => [$action->key],
                'allowed_resources' => [],
                'read_only' => false,
                'approval_required' => false,
            ]);
            $agent = Agent::create(['agent_key' => 'ops-agent', 'name' => 'Ops', 'status' => AgentStatus::Active, 'deployment_mode' => DeploymentMode::Copilot, 'human_approval_mode' => 'risk_based']);
            $agent->connectionActions()->attach($action->id, ['enabled' => true]);
            $run = Run::create(['feature' => 'test', 'operation' => 'test', 'agent_id' => $agent->id]);

            app(AIToolExecutionService::class)->invoke($run, $agent, $action, [], null);

            $approval = ApprovalRequest::query()->where('ai_run_id', $run->id)->firstOrFail();
            $this->assertSame(ApprovalStatus::Pending, $approval->status);
            $this->assertSame(0, ConnectionActionExecution::query()->where('connection_action_id', $action->id)->count(), 'Nothing runs before approval.');

            app(ApprovalService::class)->approve($approval, $reviewer, 'Looks right');

            $this->assertSame(ApprovalStatus::Executed, $approval->fresh()->status);
            $this->assertSame('completed', ToolCall::query()->findOrFail($approval->tool_call_id)->status);

            $execution = ConnectionActionExecution::query()->where('connection_action_id', $action->id)->sole();
            $this->assertSame('completed', $execution->status);
            $this->assertTrue((bool) $execution->approval_required, 'The record still shows that approval was needed.');

            // An approval cannot be used twice.
            try {
                app(ApprovalService::class)->approve($approval->fresh(), $reviewer);
                $this->fail('A decided approval must not run again.');
            } catch (ValidationException) {
                $this->assertSame(1, ConnectionActionExecution::query()->where('connection_action_id', $action->id)->count());
            }
        } finally {
            tenancy()->end();
        }
    }
}
