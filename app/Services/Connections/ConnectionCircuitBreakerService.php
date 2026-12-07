<?php

namespace App\Services\Connections;

use App\Enums\Connections\ConnectionErrorCategory;
use App\Enums\Connections\ConnectionHealth;
use App\Enums\Connections\ConnectionStatus;
use App\Models\Connections\Connection;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

class ConnectionCircuitBreakerService
{
    public function __construct(
        private readonly RetryPolicyService $retryPolicy,
        private readonly int $failureThreshold = 20,
        private readonly int $windowSeconds = 900,
        private readonly int $cooldownSeconds = 900,
    ) {}

    public function assertAllowsCall(Connection $connection): void
    {
        $openUntil = $this->openUntil($connection);

        if ($openUntil?->isFuture()) {
            throw new InvalidArgumentException('This connection is temporarily paused after repeated provider failures. It will be probed again after '.$openUntil->toDateTimeString().'.');
        }
    }

    public function isOpen(Connection $connection): bool
    {
        return (bool) $this->openUntil($connection)?->isFuture();
    }

    public function openUntil(Connection $connection): ?CarbonImmutable
    {
        $value = $this->circuitConfig($connection)['open_until'] ?? null;

        return $value ? CarbonImmutable::parse($value) : null;
    }

    public function recordFailure(Connection $connection, ?string $errorCode = null): void
    {
        $category = $this->retryPolicy->classify(errorCode: $errorCode);

        if (! $this->countsTowardCircuit($category)) {
            return;
        }

        $configuration = $connection->configuration ?: [];
        $configuration['circuit_breaker'] = $this->stateAfterFailure($configuration['circuit_breaker'] ?? []);
        $open = ! empty($configuration['circuit_breaker']['open_until']);

        $connection->forceFill([
            'configuration' => $configuration,
            'status' => $open ? ConnectionStatus::Degraded : $connection->status,
            'health_status' => $open ? ConnectionHealth::Degraded : $connection->health_status,
        ])->save();
    }

    public function recordSuccess(Connection $connection): void
    {
        $configuration = $connection->configuration ?: [];

        if (! array_key_exists('circuit_breaker', $configuration)) {
            return;
        }

        unset($configuration['circuit_breaker']);
        $connection->forceFill(['configuration' => $configuration])->save();
    }

    public function stateAfterFailure(array $state, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $cutoff = $now->subSeconds($this->windowSeconds);
        $failures = collect($state['failures'] ?? [])
            ->filter(fn ($timestamp): bool => CarbonImmutable::parse($timestamp)->greaterThanOrEqualTo($cutoff))
            ->push($now->toIso8601String())
            ->values()
            ->all();

        $next = [
            'failures' => $failures,
            'threshold' => $this->failureThreshold,
            'window_seconds' => $this->windowSeconds,
            'cooldown_seconds' => $this->cooldownSeconds,
        ];

        if (count($failures) >= $this->failureThreshold) {
            $next['open_until'] = $now->addSeconds($this->cooldownSeconds)->toIso8601String();
        } elseif (! empty($state['open_until']) && CarbonImmutable::parse($state['open_until'])->isFuture()) {
            $next['open_until'] = $state['open_until'];
        }

        return $next;
    }

    private function circuitConfig(Connection $connection): array
    {
        return $connection->configuration['circuit_breaker'] ?? [];
    }

    private function countsTowardCircuit(ConnectionErrorCategory $category): bool
    {
        return in_array($category, [
            ConnectionErrorCategory::RateLimit,
            ConnectionErrorCategory::Network,
            ConnectionErrorCategory::Timeout,
            ConnectionErrorCategory::ProviderUnavailable,
            ConnectionErrorCategory::Unknown,
        ], true);
    }
}
