<?php

namespace App\Services\Connections;

use App\Enums\Connections\ConnectionErrorCategory;
use App\Enums\Connections\ConnectionHealth;
use App\Enums\Connections\ConnectionStatus;
use App\Models\Connections\Connection;
use App\Models\Connections\ConnectionHealthCheck;
use App\Models\User;

class ConnectionHealthService
{
    public function __construct(
        private readonly ConnectorManager $connectors,
        private readonly ConnectionAuditService $audit,
        private readonly ConnectionCircuitBreakerService $circuitBreaker,
        private readonly RetryPolicyService $retryPolicy,
    ) {}

    public function test(Connection $connection, ?User $actor = null): array
    {
        $started = microtime(true);
        $result = $this->connectors->for($connection)->testConnection($connection);
        $ok = (bool) ($result['ok'] ?? false);
        $code = $ok ? null : (string) ($result['code'] ?? 'CONNECTION_FAILED');
        [$status, $health] = $ok ? [ConnectionStatus::Active, ConnectionHealth::Healthy] : $this->failureState($code);
        $checkedAt = now();

        $connection->forceFill([
            'status' => $status,
            'health_status' => $health,
            'last_checked_at' => $checkedAt,
            'last_successful_check_at' => $ok ? $checkedAt : $connection->last_successful_check_at,
            'last_error_at' => $ok ? null : $checkedAt,
            'last_error_code' => $code,
            'last_error_message' => $ok ? null : ($result['message'] ?? 'Connection test failed.'),
        ])->save();

        ConnectionHealthCheck::create([
            'tenant_id' => tenant('id'),
            'connection_id' => $connection->id,
            'status' => $connection->status,
            'health_status' => $connection->health_status,
            'duration_ms' => max(1, (int) round((microtime(true) - $started) * 1000)),
            'error_code' => $code,
            'message' => $result['message'] ?? null,
            'result' => app(SecretRedactor::class)->redact($result),
            'checked_at' => $checkedAt,
        ]);

        if ($ok) {
            $this->circuitBreaker->recordSuccess($connection);
        } elseif ($code !== ConnectorUnavailableException::CODE) {
            // A missing connector is not a provider outage: it must not open the circuit.
            $this->circuitBreaker->recordFailure($connection, $code);
        }

        $this->audit->record('connection.tested', $connection, $actor, $ok ? 'ok' : 'failed', $result['message'] ?? null, ['result' => $result], level: $ok ? 'info' : 'warning');

        return $result;
    }

    /**
     * Only an authentication failure asks the user to reconnect. Before, every
     * failed test did, which sent people to re-enter working credentials when
     * the provider was simply down.
     *
     * @return array{0: ConnectionStatus, 1: ConnectionHealth}
     */
    private function failureState(string $code): array
    {
        if ($code === ConnectorUnavailableException::CODE) {
            return [ConnectionStatus::NeedsAttention, ConnectionHealth::NeedsAttention];
        }

        return match ($this->retryPolicy->classify(errorCode: $code)) {
            ConnectionErrorCategory::Authentication => [ConnectionStatus::AuthenticationRequired, ConnectionHealth::AuthenticationExpired],
            ConnectionErrorCategory::RateLimit => [ConnectionStatus::RateLimited, ConnectionHealth::RateLimited],
            default => [ConnectionStatus::Error, ConnectionHealth::Error],
        };
    }
}
