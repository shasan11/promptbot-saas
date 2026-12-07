<?php

namespace Tests\Feature\Tenant\Connections;

use App\Enums\Connections\ActionRiskLevel;
use App\Enums\Connections\AuthenticationType;
use App\Enums\Connections\ConnectionHealth;
use App\Enums\Connections\ConnectionStatus;
use App\Enums\Connections\ConnectionType;
use App\Enums\Connections\CredentialStatus;
use App\Enums\Connections\Environment;
use App\Enums\Connections\ResourceType;
use App\Enums\Connections\SyncStatus;
use App\Models\Connections\Connection;
use App\Models\Connections\ConnectionAccessGrant;
use App\Models\Connections\ConnectionAction;
use App\Models\Connections\ConnectionAgentAccess;
use App\Models\Connections\ConnectionIntegration;
use App\Models\Connections\ConnectionLog;
use App\Models\Connections\DataSource;
use App\Models\Connections\SyncRun;
use App\Models\Connections\WebhookEndpoint;
use App\Models\User;
use App\Notifications\Tenant\ConnectionQuotaWarning;
use App\Services\Connections\ConnectionActionExecutionService;
use App\Services\Connections\ConnectionActionPolicyService;
use App\Services\Connections\ConnectionAuditService;
use App\Services\Connections\ConnectionSettingsService;
use App\Services\Connections\ProviderRateLimitService;
use App\Services\Connections\SyncRecoveryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use InvalidArgumentException;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

/**
 * Each Connection setting must change behaviour, not just be saved. Tests are
 * grouped by area because every test provisions a real tenant database.
 */
class ConnectionSettingsEnforcementTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    protected function tearDown(): void
    {
        $this->cleanUpTenants();
        parent::tearDown();
    }

    public function test_ai_tool_mode_and_dangerous_action_approval_change_the_action_policy(): void
    {
        [$tenant] = $this->createTenantWithDomain();

        tenancy()->initialize($tenant);

        try {
            $slack = $this->slackConnection();
            $search = $slack->actions()->where('key', 'search_messages')->firstOrFail(); // low risk
            $send = $slack->actions()->where('key', 'send_message')->firstOrFail(); // medium risk
            $high = $this->createAction($slack, 'archive_channel', ActionRiskLevel::High);
            $critical = $this->createAction($slack, 'delete_workspace', ActionRiskLevel::Critical);
            $policy = app(ConnectionActionPolicyService::class);

            // Default "approval_required" mode: AI may use every action under the normal rules.
            $this->assertTrue($policy->aiModeAllows($search));
            $this->assertTrue($policy->aiModeAllows($send));

            $this->setConnectionSettings(['ai_tool_mode' => 'read_only']);
            $this->assertTrue($policy->aiModeAllows($search));
            $this->assertFalse($policy->aiModeAllows($send));

            $this->setConnectionSettings(['ai_tool_mode' => 'disabled']);
            $this->assertFalse($policy->aiModeAllows($search));

            try {
                app(ConnectionActionExecutionService::class)->execute($slack, $search, [], agentKey: 'sales-agent', idempotencyKey: 'mode-disabled');
                $this->fail('A disabled AI tool mode must refuse agent actions.');
            } catch (InvalidArgumentException $exception) {
                $this->assertSame('This AI agent is not allowed to execute this connection action.', $exception->getMessage());
            }

            // Dangerous-action approval: on by default for high risk.
            $this->assertTrue($policy->approvalRequired($slack, $high));

            $this->setConnectionSettings(['dangerous_action_approval' => false]);
            $this->assertFalse($policy->approvalRequired($slack, $high), 'People may run high-risk actions once the switch is off.');
            $this->assertTrue($policy->approvalRequired($slack, $high, 'sales-agent'), 'AI agents always need approval for high-risk actions.');
            $this->assertTrue($policy->approvalRequired($slack, $critical), 'Critical actions always need approval.');
        } finally {
            tenancy()->end();
        }
    }

    public function test_workspace_and_agent_grant_hourly_action_limits_are_enforced(): void
    {
        [$tenant] = $this->createTenantWithDomain();
        $admin = $this->createTenantUser($tenant, ['name' => 'Limits Admin'], 'Tenant Administrator');

        tenancy()->initialize($tenant);

        try {
            $slack = $this->slackConnection();
            $action = $this->createAction($slack, 'list_channels', ActionRiskLevel::Low);
            $service = app(ConnectionActionExecutionService::class);

            $this->setConnectionSettings(['action_rate_limit_per_hour' => 1]);

            $this->assertSame('completed', $service->execute($slack, $action, [], $admin, idempotencyKey: 'limit-1')->status);

            try {
                $service->execute($slack, $action, [], $admin, idempotencyKey: 'limit-2');
                $this->fail('The workspace hourly limit must refuse the second action.');
            } catch (InvalidArgumentException $exception) {
                $this->assertStringContainsString('workspace limit of 1 connection actions per hour', $exception->getMessage());
            }

            // A refused call leaves no execution behind.
            $this->assertSame(1, $slack->actionExecutions()->where('connection_action_id', $action->id)->count());

            // Per-agent grant limit, with plenty of workspace headroom.
            $this->setConnectionSettings(['action_rate_limit_per_hour' => 100]);
            ConnectionAgentAccess::create([
                'connection_id' => $slack->id,
                'agent_key' => 'limited-agent',
                'allowed_actions' => [$action->key],
                'allowed_resources' => [],
                'read_only' => false,
                'approval_required' => false,
                'rate_limit_per_hour' => 1,
            ]);

            $this->assertSame('completed', $service->execute($slack, $action, [], agentKey: 'limited-agent', idempotencyKey: 'agent-1')->status);

            try {
                $service->execute($slack, $action, [], agentKey: 'limited-agent', idempotencyKey: 'agent-2');
                $this->fail('The agent grant limit must refuse the second action.');
            } catch (InvalidArgumentException $exception) {
                $this->assertStringContainsString('This AI agent has reached its limit of 1 actions per hour', $exception->getMessage());
            }
        } finally {
            tenancy()->end();
        }
    }

    public function test_retry_limit_logging_level_and_quota_warning_follow_settings(): void
    {
        Notification::fake();

        [$tenant] = $this->createTenantWithDomain();
        $owner = $this->createTenantUser($tenant, ['name' => 'Quota Owner'], 'Manager');

        tenancy()->initialize($tenant);

        try {
            $connection = Connection::query()->where('status', ConnectionStatus::Active->value)->firstOrFail();

            // Max retries 0 switches automatic retries off, with a clear reason.
            $this->setConnectionSettings(['max_retry_count' => 0]);
            $syncRun = $connection->syncRuns()->create([
                'tenant_id' => tenant('id'),
                'sync_type' => 'manual',
                'status' => SyncStatus::Failed,
                'error_code' => 'HTTP_503',
                'trigger_source' => 'manual',
            ]);

            try {
                app(SyncRecoveryService::class)->retry($syncRun);
                $this->fail('A retry limit of 0 must refuse retries.');
            } catch (InvalidArgumentException $exception) {
                $this->assertStringContainsString('Automatic retries are switched off', $exception->getMessage());
            }

            // Minimal logging drops routine success events but keeps security events.
            $this->setConnectionSettings(['logging_level' => 'minimal']);
            $audit = app(ConnectionAuditService::class);
            $audit->record('sync.completed', $connection, message: 'Routine.');
            $audit->record('credential.rotated', $connection, message: 'Security.');
            $audit->record('sync.failed', $connection, status: 'failed', level: 'error');

            $this->assertFalse(ConnectionLog::query()->where('event', 'sync.completed')->where('message', 'Routine.')->exists());
            $this->assertTrue(ConnectionLog::query()->where('event', 'credential.rotated')->where('message', 'Security.')->exists());
            $this->assertTrue(ConnectionLog::query()->where('event', 'sync.failed')->where('connection_id', $connection->id)->exists());

            $this->setConnectionSettings(['logging_level' => 'verbose']);
            $this->assertTrue($audit->isVerbose());
            $this->assertSame('[redacted]', $audit->summarize(['api_key' => 'secret'])['api_key']);

            // Quota warning: notify the owner once per provider window.
            $this->setConnectionSettings(['provider_quota_warning_percent' => 80, 'logging_level' => 'standard']);
            $connection->forceFill(['owner_user_id' => $owner->id])->save();
            $headers = ['X-RateLimit-Limit' => '100', 'X-RateLimit-Remaining' => '15', 'X-RateLimit-Reset' => now()->addMinutes(30)->timestamp];

            app(ProviderRateLimitService::class)->record($connection, $headers);
            app(ProviderRateLimitService::class)->record($connection, $headers);

            Notification::assertSentToTimes($owner, ConnectionQuotaWarning::class, 1);
            $this->assertSame(1, ConnectionLog::query()->where('event', 'provider.quota_warning')->where('connection_id', $connection->id)->count());

            // Below the threshold: no warning.
            app(ProviderRateLimitService::class)->record($connection, ['X-RateLimit-Limit' => '100', 'X-RateLimit-Remaining' => '90', 'X-RateLimit-Reset' => now()->addHours(2)->timestamp]);
            Notification::assertSentToTimes($owner, ConnectionQuotaWarning::class, 1);
        } finally {
            tenancy()->end();
        }
    }

    public function test_unsigned_webhooks_and_database_read_only_default_follow_settings(): void
    {
        [$tenant, $domain] = $this->createTenantWithDomain();
        $admin = $this->createTenantUser($tenant, ['name' => 'Webhook Admin'], 'Tenant Administrator');

        tenancy()->initialize($tenant);

        try {
            $endpoint = WebhookEndpoint::create([
                'tenant_id' => tenant('id'),
                'connection_id' => Connection::query()->firstOrFail()->id,
                'name' => 'Unsigned inbound test',
                'provider' => 'custom',
                'status' => 'active',
                'endpoint_path' => 'unsigned-'.Str::random(16),
                'signature_algorithm' => 'hmac_sha256',
                'encrypted_secret' => null,
                'event_types' => [],
                'configuration' => [],
            ]);
            $endpointPath = $endpoint->endpoint_path;

            $database = Connection::query()->where('connection_type', ConnectionType::Database->value)->firstOrFail();
            $database->forceFill(['configuration' => ['host' => '93.184.216.34', 'read_only' => true]])->save();
            $dataSourceId = $database->dataSources()->where('resource_type', ResourceType::DatabaseTable->value)->firstOrFail()->id;
        } finally {
            tenancy()->end();
        }

        $send = fn (string $eventId) => $this->call('POST', "http://{$domain}/webhooks/inbound/{$endpointPath}", [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_EVENT_ID' => $eventId,
        ], json_encode(['type' => 'order.created', 'event_id' => $eventId]));

        // Signed webhooks are required by default: an endpoint with no secret refuses everything.
        $send('evt_unsigned_1')->assertStatus(400);

        $this->withSettings($tenant, ['webhook_signature_required' => false]);
        $send('evt_unsigned_2')->assertStatus(202);

        // Database read-only: an omitted value takes the workspace default.
        $this->withSettings($tenant, ['database_read_only_default' => false]);

        $this->actingAs($admin, 'tenant')
            ->post("http://{$domain}/connections/data-sources/{$dataSourceId}/database-config", [
                'schema_name' => 'public',
                'table_name' => 'orders',
                'allowed_columns' => ['id', 'status'],
                'excluded_columns' => [],
                'row_limit' => 500,
            ])
            ->assertSessionHasNoErrors();

        tenancy()->initialize($tenant);

        try {
            $this->assertFalse(DataSource::query()->findOrFail($dataSourceId)->databaseConfig->read_only);
        } finally {
            tenancy()->end();
        }
    }

    public function test_owner_only_connections_are_hidden_from_users_without_access(): void
    {
        [$tenant, $domain] = $this->createTenantWithDomain();
        [$admin, $owner, $outsider, $granted] = $this->createTenantUsers($tenant, [
            ['attributes' => ['name' => 'Visibility Admin'], 'role' => 'Tenant Administrator'],
            ['attributes' => ['name' => 'Connection Owner'], 'role' => 'Manager'],
            ['attributes' => ['name' => 'Outsider'], 'role' => 'Manager'],
            ['attributes' => ['name' => 'Granted Colleague'], 'role' => 'Manager'],
        ]);

        tenancy()->initialize($tenant);

        try {
            $hidden = $this->createConnection('Private finance API', 'owner_only', $owner->id);
            ConnectionAccessGrant::create([
                'connection_id' => $hidden->id,
                'subject_type' => 'user',
                'subject_id' => $granted->id,
                'capabilities' => ['resources.view'],
            ]);
            $syncRunId = $hidden->syncRuns()->create([
                'tenant_id' => tenant('id'),
                'sync_type' => 'manual',
                'status' => SyncStatus::Failed,
                'error_code' => 'HTTP_503',
                'trigger_source' => 'manual',
            ])->id;
            $hiddenId = $hidden->id;
        } finally {
            tenancy()->end();
        }

        $listed = fn (User $user) => $this->actingAs($user, 'tenant')
            ->get("http://{$domain}/connections/all")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('connections.data', fn ($rows) => collect($rows)->pluck('id')->contains($hiddenId)));
        $notListed = fn (User $user) => $this->actingAs($user, 'tenant')
            ->get("http://{$domain}/connections/all")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('connections.data', fn ($rows) => ! collect($rows)->pluck('id')->contains($hiddenId)));

        $notListed($outsider);
        $this->actingAs($outsider, 'tenant')->get("http://{$domain}/connections/{$hiddenId}")->assertNotFound();
        $this->actingAs($outsider, 'tenant')->get("http://{$domain}/connections/{$hiddenId}/edit")->assertNotFound();
        // Child records are hidden too, not just the connection page.
        $this->actingAs($outsider, 'tenant')->post("http://{$domain}/connections/sync-jobs/{$syncRunId}/retry")->assertNotFound();

        foreach ([$owner, $granted, $admin] as $user) {
            $listed($user);
            $this->actingAs($user, 'tenant')->get("http://{$domain}/connections/{$hiddenId}")->assertOk();
        }
    }

    public function test_new_connections_use_the_default_visibility_and_only_owners_can_change_it(): void
    {
        [$tenant, $domain] = $this->createTenantWithDomain();
        [$owner, $colleague] = $this->createTenantUsers($tenant, [
            ['attributes' => ['name' => 'Creator'], 'role' => 'Tenant Administrator'],
            ['attributes' => ['name' => 'Colleague'], 'role' => 'Manager'],
        ]);

        tenancy()->initialize($tenant);

        try {
            $this->setConnectionSettings(['default_visibility' => 'owner_only']);
            $integrationId = ConnectionIntegration::query()->where('key', 'custom-rest')->value('id');
        } finally {
            tenancy()->end();
        }

        $this->actingAs($owner, 'tenant')->post("http://{$domain}/connections", [
            'connection_integration_id' => $integrationId,
            'name' => 'Defaulted visibility',
            'connection_type' => ConnectionType::Api->value,
            'auth_type' => AuthenticationType::None->value,
            'environment' => Environment::Sandbox->value,
            'configuration' => ['base_url' => 'https://93.184.216.34'],
        ])->assertSessionHasNoErrors();

        tenancy()->initialize($tenant);

        try {
            $created = Connection::query()->where('name', 'Defaulted visibility')->firstOrFail();
            $this->assertSame('owner_only', $created->visibility);

            // A colleague with update rights cannot widen someone else's connection.
            $shared = $this->createConnection('Shared but owned', 'owner_only', $owner->id);
            ConnectionAccessGrant::create(['connection_id' => $shared->id, 'subject_type' => 'user', 'subject_id' => $colleague->id, 'capabilities' => ['resources.view']]);
            $sharedId = $shared->id;
        } finally {
            tenancy()->end();
        }

        $payload = [
            'name' => 'Shared but owned (renamed)',
            'connection_type' => ConnectionType::Api->value,
            'environment' => Environment::Production->value,
            'visibility' => 'workspace',
        ];

        $this->actingAs($colleague, 'tenant')->put("http://{$domain}/connections/{$sharedId}", $payload)->assertRedirect();

        tenancy()->initialize($tenant);

        try {
            $shared = Connection::query()->findOrFail($sharedId);
            $this->assertSame('Shared but owned (renamed)', $shared->name);
            $this->assertSame('owner_only', $shared->visibility);
        } finally {
            tenancy()->end();
        }

        $this->actingAs($owner, 'tenant')->put("http://{$domain}/connections/{$sharedId}", $payload)->assertRedirect();

        tenancy()->initialize($tenant);

        try {
            $this->assertSame('workspace', Connection::query()->findOrFail($sharedId)->visibility);
        } finally {
            tenancy()->end();
        }
    }

    private function setConnectionSettings(array $values): void
    {
        app(ConnectionSettingsService::class)->update($values);
    }

    private function withSettings($tenant, array $values): void
    {
        tenancy()->initialize($tenant);

        try {
            $this->setConnectionSettings($values);
        } finally {
            tenancy()->end();
        }
    }

    private function slackConnection(): Connection
    {
        return Connection::query()
            ->whereHas('integration', fn ($query) => $query->where('key', 'slack'))
            ->firstOrFail();
    }

    private function createAction(Connection $connection, string $key, ActionRiskLevel $risk): ConnectionAction
    {
        return ConnectionAction::create([
            'tenant_id' => tenant('id'),
            'connection_integration_id' => $connection->connection_integration_id,
            'connection_id' => $connection->id,
            'key' => $key,
            'name' => Str::headline($key),
            'risk_level' => $risk,
            'requires_approval' => false,
            'enabled_for_ai' => true,
            'enabled_for_workflows' => true,
            'input_schema' => ['type' => 'object', 'additionalProperties' => false],
            'status' => 'active',
        ]);
    }

    private function createConnection(string $name, string $visibility, int $ownerId): Connection
    {
        return Connection::create([
            'tenant_id' => tenant('id'),
            'connection_integration_id' => ConnectionIntegration::query()->where('key', 'custom-rest')->value('id'),
            'name' => $name,
            'status' => ConnectionStatus::Active,
            'health_status' => ConnectionHealth::Healthy,
            'connection_type' => ConnectionType::Api,
            'auth_type' => AuthenticationType::None,
            'environment' => Environment::Production,
            'credential_status' => CredentialStatus::Missing,
            'owner_user_id' => $ownerId,
            'visibility' => $visibility,
        ]);
    }
}
