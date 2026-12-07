<?php

namespace App\Services\Connections;

use App\Contracts\Connections\ConnectorInterface;
use App\Models\Connections\Connection;

/**
 * Stands in for an integration that has no real connector. Every call fails
 * with a clear message instead of reporting a success that never happened.
 */
class UnavailableConnector implements ConnectorInterface
{
    public function testConnection(Connection $connection): array
    {
        return [
            'ok' => false,
            'code' => ConnectorUnavailableException::CODE,
            'message' => $this->exception($connection)->getMessage(),
        ];
    }

    public function discoverResources(Connection $connection): array
    {
        throw $this->exception($connection);
    }

    public function sync(Connection $connection, ?int $dataSourceId = null): array
    {
        throw $this->exception($connection);
    }

    public function executeAction(Connection $connection, string $actionKey, array $input = []): array
    {
        throw $this->exception($connection);
    }

    public function capabilities(): array
    {
        return [];
    }

    private function exception(Connection $connection): ConnectorUnavailableException
    {
        return ConnectorUnavailableException::for($connection->integration?->name ?? 'This app');
    }
}
