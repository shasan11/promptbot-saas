<?php

namespace Tests\Feature\Tenant\Connections;

use App\Enums\Connections\ActionRiskLevel;
use App\Enums\Connections\AuthenticationType;
use App\Enums\Connections\ConnectionHealth;
use App\Enums\Connections\ConnectionStatus;
use App\Enums\Connections\ConnectionType;
use App\Enums\Connections\CredentialStatus;
use App\Enums\Connections\Environment;
use App\Models\Connections\Connection;
use App\Models\Connections\ConnectionAction;
use App\Models\Connections\ConnectionIntegration;
use App\Services\Connections\ConnectionActionExecutionService;
use App\Services\Connections\ConnectionHealthService;
use App\Services\Connections\CredentialVault;
use App\Services\Connections\CustomApiSafetyService;
use App\Services\Connections\ResourceDiscoveryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

class McpServerConnectorTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    private const SERVER = 'https://mcp.example.test/mcp';

    protected function setUp(): void
    {
        parent::setUp();

        config(['connections.fake_connector' => 'off']);
        CustomApiSafetyService::resolveHostsUsing(fn () => ['93.184.216.34']);
    }

    protected function tearDown(): void
    {
        CustomApiSafetyService::resolveHostsUsing(null);
        $this->cleanUpTenants();
        parent::tearDown();
    }

    public function test_mcp_server_tools_are_discovered_switched_off_and_callable_once_enabled(): void
    {
        [$tenant] = $this->createTenantWithDomain();
        $admin = $this->createTenantUser($tenant, ['name' => 'MCP Admin'], 'Tenant Administrator');

        Http::fake([self::SERVER => function (Request $request) {
            $message = $request->data();
            $reply = fn (array $result) => ['jsonrpc' => '2.0', 'id' => $message['id'], 'result' => $result];

            return match ($message['method']) {
                'initialize' => Http::response($reply([
                    'protocolVersion' => '2025-03-26',
                    'serverInfo' => ['name' => 'Docs MCP', 'version' => '2.1'],
                    'capabilities' => ['tools' => new \stdClass],
                ]), 200, ['Mcp-Session-Id' => 'session-1']),
                'notifications/initialized' => Http::response('', 202),
                // Paginated, and answered as an event stream.
                'tools/list' => Http::response(
                    "event: message\ndata: ".json_encode($reply(isset($message['params']['cursor'])
                        ? ['tools' => [['name' => 'delete_page', 'description' => 'Deletes a page.', 'annotations' => ['destructiveHint' => true], 'inputSchema' => ['type' => 'object', 'properties' => ['id' => ['type' => 'string']]]]]]
                        : ['tools' => [
                            ['name' => 'search_docs', 'description' => 'Search the docs.', 'annotations' => ['readOnlyHint' => true], 'inputSchema' => ['type' => 'object', 'required' => ['query'], 'properties' => ['query' => ['type' => 'string', 'maxLength' => 200]]]],
                            ['name' => 'bad name!', 'inputSchema' => ['type' => 'object']],
                        ], 'nextCursor' => 'page-2']))."\n\n",
                    200,
                    ['Content-Type' => 'text/event-stream'],
                ),
                'tools/call' => Http::response($reply($message['params']['arguments']['query'] === 'broken'
                    ? ['isError' => true, 'content' => [['type' => 'text', 'text' => 'Index unavailable']]]
                    : ['content' => [['type' => 'text', 'text' => 'Found 2 pages about '.$message['params']['arguments']['query']]]])),
                default => Http::response(['jsonrpc' => '2.0', 'id' => $message['id'] ?? null, 'error' => ['code' => -32601, 'message' => 'Method not found']]),
            };
        }]);

        $this->inTenant($tenant, function () use ($admin) {
            $connection = Connection::create([
                'tenant_id' => tenant('id'),
                'connection_integration_id' => ConnectionIntegration::query()->where('key', 'mcp-server')->value('id'),
                'name' => 'Docs MCP',
                'status' => ConnectionStatus::Active,
                'health_status' => ConnectionHealth::Unknown,
                'connection_type' => ConnectionType::McpServer,
                'auth_type' => AuthenticationType::BearerToken,
                'environment' => Environment::Production,
                'credential_status' => CredentialStatus::Missing,
                'configuration' => ['server_url' => self::SERVER],
                'owner_user_id' => $admin->id,
            ]);
            app(CredentialVault::class)->store($connection, AuthenticationType::BearerToken, ['bearer_token' => 'mcp-token']);

            // Test: initialize, then list tools.
            $result = app(ConnectionHealthService::class)->test($connection, $admin);
            $this->assertTrue($result['ok'], $result['message'] ?? '');
            $this->assertSame('Connected to Docs MCP; 3 tools available.', $result['message']);
            Http::assertSent(fn (Request $request) => $request['method'] === 'tools/list'
                && $request->hasHeader('Authorization', 'Bearer mcp-token')
                && $request->hasHeader('Mcp-Session-Id', 'session-1')
                && $request->hasHeader('MCP-Protocol-Version', '2025-03-26'));

            // Discover: valid tools are registered, switched off, with a risk level from their annotations.
            $this->assertSame(2, app(ResourceDiscoveryService::class)->discover($connection, $admin));
            $search = ConnectionAction::query()->where('connection_id', $connection->id)->where('key', 'search_docs')->sole();
            $delete = ConnectionAction::query()->where('connection_id', $connection->id)->where('key', 'delete_page')->sole();
            $this->assertSame('mcp_tool', $search->action_type);
            $this->assertFalse($search->enabled_for_ai);
            $this->assertSame(ActionRiskLevel::Low, $search->risk_level);
            $this->assertSame(ActionRiskLevel::High, $delete->risk_level);
            $this->assertTrue($delete->requires_approval);
            $this->assertSame(0, ConnectionAction::query()->where('connection_id', $connection->id)->where('key', 'bad name!')->count());

            // Rediscovery keeps the policy someone chose.
            $search->forceFill(['enabled_for_ai' => true])->save();
            app(ResourceDiscoveryService::class)->discover($connection, $admin);
            $this->assertTrue($search->fresh()->enabled_for_ai);

            // Calling a tool.
            $service = app(ConnectionActionExecutionService::class);
            $execution = $service->execute($connection->fresh(), $search->fresh(), ['query' => 'refunds'], $admin, idempotencyKey: 'mcp-1');
            $this->assertSame('completed', $execution->status, (string) $execution->error_message);
            $this->assertSame('Found 2 pages about refunds', $execution->output['text']);
            Http::assertSent(fn (Request $request) => $request['method'] === 'tools/call' && $request['params']['name'] === 'search_docs');

            $failed = $service->execute($connection->fresh(), $search->fresh(), ['query' => 'broken'], $admin, idempotencyKey: 'mcp-2');
            $this->assertSame('failed', $failed->status);
            $this->assertSame('TOOL_ERROR', $failed->error_code);
        });
    }

    private function inTenant($tenant, callable $callback): mixed
    {
        tenancy()->initialize($tenant);

        try {
            return $callback();
        } finally {
            tenancy()->end();
        }
    }
}
