<?php

namespace App\Services\Connections;

use App\Contracts\Connections\ConnectorInterface;
use App\Models\Connections\Connection;
use App\Models\Connections\ConnectionIntegration;

class ConnectorManager
{
    public const FAKE_OFF = 'off';

    public const FAKE_FALLBACK = 'fallback';

    public const FAKE_ALWAYS = 'always';

    public function for(Connection $connection): ConnectorInterface
    {
        if ($this->fakeMode() === self::FAKE_ALWAYS) {
            return app(FakeConnector::class);
        }

        $class = $this->connectorClass($connection->integration);

        if ($class) {
            return app($class);
        }

        return $this->fakeMode() === self::FAKE_FALLBACK
            ? app(FakeConnector::class)
            : app(UnavailableConnector::class);
    }

    /**
     * Whether new connections to this integration can be made: it has a real
     * connector, or the simulated connector is switched on.
     */
    public function isAvailable(?ConnectionIntegration $integration): bool
    {
        return $this->connectorClass($integration) !== null || $this->fakeMode() !== self::FAKE_OFF;
    }

    /** @return class-string<ConnectorInterface>|null */
    public function connectorClass(?ConnectionIntegration $integration): ?string
    {
        if (! $integration) {
            return null;
        }

        $class = $integration->connector_class ?: config("connections.connectors.{$integration->key}");

        return $class && is_a($class, ConnectorInterface::class, true) ? $class : null;
    }

    private function fakeMode(): string
    {
        $mode = (string) config('connections.fake_connector', self::FAKE_OFF);

        return in_array($mode, [self::FAKE_FALLBACK, self::FAKE_ALWAYS], true) ? $mode : self::FAKE_OFF;
    }
}
