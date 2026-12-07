<?php

namespace Tests\Unit;

use App\Contracts\Connections\ConnectorInterface;
use App\Enums\Connections\ConnectionErrorCategory;
use App\Models\Connections\Connection;
use App\Models\Connections\ConnectionIntegration;
use App\Services\Connections\ConnectorManager;
use App\Services\Connections\ConnectorUnavailableException;
use App\Services\Connections\FakeConnector;
use App\Services\Connections\RetryPolicyService;
use App\Services\Connections\UnavailableConnector;
use Tests\TestCase;

/**
 * Outside tests, an app with no real connector must say so instead of
 * reporting a success that never happened.
 */
class ConnectorManagerTest extends TestCase
{
    public function test_without_the_fake_an_app_with_no_connector_is_unavailable_and_says_so(): void
    {
        config(['connections.fake_connector' => 'off', 'connections.connectors' => []]);
        $connection = $this->connection('slack', 'Slack');
        $manager = app(ConnectorManager::class);

        $connector = $manager->for($connection);

        $this->assertInstanceOf(UnavailableConnector::class, $connector);
        $this->assertFalse($manager->isAvailable($connection->integration));

        $result = $connector->testConnection($connection);
        $this->assertFalse($result['ok']);
        $this->assertSame('CONNECTOR_UNAVAILABLE', $result['code']);
        $this->assertStringContainsString('Slack is not available yet', $result['message']);

        foreach (['discoverResources' => [$connection], 'sync' => [$connection], 'executeAction' => [$connection, 'post_message']] as $method => $arguments) {
            try {
                $connector->{$method}(...$arguments);
                $this->fail("{$method} must not report success.");
            } catch (ConnectorUnavailableException) {
                $this->addToAssertionCount(1);
            }
        }

        // Never retried: retrying cannot make a missing connector appear.
        $retry = new RetryPolicyService;
        $this->assertSame(ConnectionErrorCategory::InvalidConfiguration, $retry->classify(errorCode: 'CONNECTOR_UNAVAILABLE'));
        $this->assertFalse($retry->isRetryable(ConnectionErrorCategory::InvalidConfiguration));
    }

    public function test_a_connector_mapped_in_config_is_used_and_makes_the_app_available(): void
    {
        config(['connections.fake_connector' => 'off', 'connections.connectors' => ['custom-rest' => StubConnector::class]]);
        $connection = $this->connection('custom-rest', 'Custom REST API');

        $this->assertInstanceOf(StubConnector::class, app(ConnectorManager::class)->for($connection));
        $this->assertTrue($connection->integration->is_available);
    }

    public function test_fallback_simulates_only_apps_without_a_connector(): void
    {
        config(['connections.fake_connector' => 'fallback', 'connections.connectors' => ['custom-rest' => StubConnector::class]]);
        $manager = app(ConnectorManager::class);

        $this->assertInstanceOf(FakeConnector::class, $manager->for($this->connection('slack', 'Slack')));
        $this->assertInstanceOf(StubConnector::class, $manager->for($this->connection('custom-rest', 'Custom REST API')));
        $this->assertTrue($manager->isAvailable($this->connection('slack', 'Slack')->integration));
    }

    public function test_always_simulates_every_app_and_unknown_modes_count_as_off(): void
    {
        config(['connections.fake_connector' => 'always', 'connections.connectors' => ['custom-rest' => StubConnector::class]]);
        $this->assertInstanceOf(FakeConnector::class, app(ConnectorManager::class)->for($this->connection('custom-rest', 'Custom REST API')));

        config(['connections.fake_connector' => 'yes-please', 'connections.connectors' => []]);
        $this->assertInstanceOf(UnavailableConnector::class, app(ConnectorManager::class)->for($this->connection('slack', 'Slack')));
    }

    public function test_a_class_that_is_not_a_connector_is_ignored(): void
    {
        config(['connections.fake_connector' => 'off', 'connections.connectors' => ['slack' => \stdClass::class]]);

        $this->assertInstanceOf(UnavailableConnector::class, app(ConnectorManager::class)->for($this->connection('slack', 'Slack')));
    }

    private function connection(string $key, string $name): Connection
    {
        $integration = new ConnectionIntegration(['key' => $key, 'name' => $name, 'connector_class' => null]);

        return (new Connection)->setRelation('integration', $integration);
    }
}

class StubConnector implements ConnectorInterface
{
    public function testConnection(Connection $connection): array
    {
        return ['ok' => true, 'code' => 'OK', 'message' => 'Stub.'];
    }

    public function discoverResources(Connection $connection): array
    {
        return [];
    }

    public function sync(Connection $connection, ?int $dataSourceId = null): array
    {
        return [];
    }

    public function executeAction(Connection $connection, string $actionKey, array $input = []): array
    {
        return [];
    }

    public function capabilities(): array
    {
        return [];
    }
}
