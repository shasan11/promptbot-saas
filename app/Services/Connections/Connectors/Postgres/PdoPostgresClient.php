<?php

namespace App\Services\Connections\Connectors\Postgres;

use PDO;

/**
 * PostgreSQL over PDO, opened read-only: every transaction in the session
 * is READ ONLY, so even a statement that slipped past the checks could not
 * change data. Queries stop after the statement timeout.
 */
class PdoPostgresClient implements PostgresClient
{
    private PDO $pdo;

    /**
     * @param  array{host: string, port: int, database: string, sslmode: string, username: string, password: string, statement_timeout_ms: int}  $config
     */
    public function __construct(array $config)
    {
        $options = sprintf("--default_transaction_read_only=on --statement_timeout=%d --application_name=PromptBot", $config['statement_timeout_ms']);
        $dsn = sprintf(
            "pgsql:host=%s;port=%d;dbname=%s;sslmode=%s;connect_timeout=10;options='%s'",
            $config['host'],
            $config['port'],
            $config['database'],
            $config['sslmode'],
            $options,
        );

        $this->pdo = new PDO($dsn, $config['username'], $config['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_TIMEOUT => 10,
        ]);
    }

    public function select(string $sql, array $bindings = []): array
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute(array_values($bindings));

        return $statement->fetchAll();
    }
}
