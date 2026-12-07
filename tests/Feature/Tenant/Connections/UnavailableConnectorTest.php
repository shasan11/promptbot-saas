<?php

namespace Tests\Feature\Tenant\Connections;

use App\Enums\Connections\AuthenticationType;
use App\Enums\Connections\ConnectionHealth;
use App\Enums\Connections\ConnectionStatus;
use App\Enums\Connections\ConnectionType;
use App\Enums\Connections\CredentialStatus;
use App\Enums\Connections\Environment;
use App\Enums\Connections\SyncStatus;
use App\Models\Connections\Connection;
use App\Models\Connections\ConnectionIntegration;
use App\Services\Connections\ConnectionCircuitBreakerService;
use App\Services\Connections\ConnectionHealthService;
use App\Services\Connections\SyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

/**
 * A production workspace (no simulated connector, no sample data): apps
 * without a connector cannot be connected, and an existing connection to one
 * reports "not available" instead of a fake success.
 */
class UnavailableConnectorTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    protected function tearDown(): void
    {
        $this->cleanUpTenants();
        parent::tearDown();
    }

    public function test_a_real_workspace_has_no_samples_and_never_reports_fake_success(): void
    {
        config(['connections.fake_connector' => 'off', 'connections.seed_samples' => false, 'connections.connectors' => []]);

        [$tenant, $domain] = $this->createTenantWithDomain();
        $admin = $this->createTenantUser($tenant, ['name' => 'Real Admin'], 'Tenant Administrator');

        tenancy()->initialize($tenant);

        try {
            $this->assertSame(0, Connection::query()->count(), 'A new workspace starts with no connections.');
            $this->assertGreaterThan(0, ConnectionIntegration::query()->count(), 'The app catalog is still seeded.');
            $slackId = ConnectionIntegration::query()->where('key', 'slack')->value('id');
            $this->assertFalse(ConnectionIntegration::query()->findOrFail($slackId)->is_available);
        } finally {
            tenancy()->end();
        }

        $this->actingAs($admin, 'tenant')->post("http://{$domain}/connections", [
            'connection_integration_id' => $slackId,
            'name' => 'Slack attempt',
            'connection_type' => ConnectionType::Application->value,
            'auth_type' => AuthenticationType::None->value,
            'environment' => Environment::Production->value,
        ])->assertSessionHasErrors(['connection_integration_id' => 'Slack is coming soon and cannot be connected yet.']);

        tenancy()->initialize($tenant);

        try {
            $this->assertSame(0, Connection::query()->count());

            // A connection made before the switch (for example from old sample data).
            $connection = Connection::create([
                'tenant_id' => tenant('id'),
                'connection_integration_id' => $slackId,
                'name' => 'Old Slack connection',
                'status' => ConnectionStatus::Active,
                'health_status' => ConnectionHealth::Healthy,
                'connection_type' => ConnectionType::Application,
                'auth_type' => AuthenticationType::None,
                'environment' => Environment::Production,
                'credential_status' => CredentialStatus::Missing,
                'owner_user_id' => $admin->id,
            ]);

            $result = app(ConnectionHealthService::class)->test($connection);
            $this->assertFalse($result['ok']);
            $this->assertSame(ConnectionStatus::NeedsAttention, $connection->fresh()->status, 'Not "authentication required": reconnecting would not help.');

            $run = app(SyncService::class)->run($connection->fresh());
            $this->assertSame(SyncStatus::Failed, $run->status);
            $this->assertSame('CONNECTOR_UNAVAILABLE', $run->error_code);
            $this->assertSame(0, $run->items()->count(), 'No invented sync items.');
            $this->assertFalse(app(ConnectionCircuitBreakerService::class)->isOpen($connection->fresh()), 'A missing connector is not a provider outage.');
        } finally {
            tenancy()->end();
        }
    }
}
