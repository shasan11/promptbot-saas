<?php

namespace App\Services\Connections\Connectors\Postgres;

/**
 * A read-only PostgreSQL session. PostgresConnector talks to the database
 * only through this, so tests can run without the pdo_pgsql extension.
 */
interface PostgresClient
{
    /**
     * Runs one SELECT with bound parameters.
     *
     * @param  array<int, mixed>  $bindings
     * @return array<int, array<string, mixed>>
     */
    public function select(string $sql, array $bindings = []): array;
}
