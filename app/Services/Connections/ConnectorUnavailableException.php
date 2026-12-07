<?php

namespace App\Services\Connections;

/**
 * Thrown when an integration has no working connector yet. Recorded as
 * CONNECTOR_UNAVAILABLE, which is never retried and never opens the circuit.
 */
class ConnectorUnavailableException extends ConnectorRequestException
{
    public const CODE = 'CONNECTOR_UNAVAILABLE';

    public static function for(string $integrationName): self
    {
        return new self("{$integrationName} is not available yet. PromptBot cannot connect to it until its connector is released.", self::CODE);
    }
}
