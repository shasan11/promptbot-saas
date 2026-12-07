<?php

namespace App\Services\Connections;

use App\Enums\Connections\ConnectionErrorCategory;

class RetryPolicyService
{
    /**
     * Settings are optional so the policy can be built without a tenant
     * (unit tests, the circuit breaker); it then uses the workspace default.
     */
    public function __construct(private readonly ?ConnectionSettingsService $settings = null) {}

    public function classify(?int $httpStatus = null, ?string $errorCode = null): ConnectionErrorCategory
    {
        if ($httpStatus === null && $errorCode && preg_match('/^HTTP_(\d{3})$/', $errorCode, $matches)) {
            $httpStatus = (int) $matches[1];
        }

        if ($httpStatus === 401) {
            return ConnectionErrorCategory::Authentication;
        }

        if ($httpStatus === 403) {
            return ConnectionErrorCategory::Authorization;
        }

        if ($httpStatus === 404) {
            return ConnectionErrorCategory::ResourceMissing;
        }

        if ($httpStatus === 408) {
            return ConnectionErrorCategory::Timeout;
        }

        if ($httpStatus === 429) {
            return ConnectionErrorCategory::RateLimit;
        }

        if ($httpStatus && $httpStatus >= 500) {
            return ConnectionErrorCategory::ProviderUnavailable;
        }

        return match ($errorCode) {
            'AUTHENTICATION_REQUIRED', 'AUTHENTICATION', 'TOKEN_EXPIRED' => ConnectionErrorCategory::Authentication,
            'AUTHORIZATION', 'PERMISSION_DENIED' => ConnectionErrorCategory::Authorization,
            'RATE_LIMIT', 'RATE_LIMITED', 'QUOTA_TEMPORARILY_EXCEEDED' => ConnectionErrorCategory::RateLimit,
            'NETWORK_ERROR', 'DNS_FAILURE', 'CONNECTION_RESET' => ConnectionErrorCategory::Network,
            'TIMEOUT', 'REQUEST_TIMEOUT' => ConnectionErrorCategory::Timeout,
            'PROVIDER_UNAVAILABLE', 'SERVICE_UNAVAILABLE', 'CIRCUIT_OPEN' => ConnectionErrorCategory::ProviderUnavailable,
            'SQLSTATE', 'DATABASE_ERROR' => ConnectionErrorCategory::DatabaseError,
            'SCHEMA_CHANGED' => ConnectionErrorCategory::SchemaChanged,
            // A tool or API that answered with an error is working, so these never open the circuit.
            'VALIDATION_ERROR', 'TOOL_ERROR', 'RESPONSE_TOO_LARGE' => ConnectionErrorCategory::ValidationError,
            'CONNECTOR_UNAVAILABLE', 'INVALID_CONFIGURATION', 'URL_BLOCKED', 'REDIRECT_BLOCKED', 'TOO_MANY_REDIRECTS', 'INVALID_REDIRECT', 'NOT_SUPPORTED', 'OAUTH_FAILED', 'TOKEN_REFRESH_FAILED' => ConnectionErrorCategory::InvalidConfiguration,
            'RESOURCE_MISSING', 'NOT_FOUND' => ConnectionErrorCategory::ResourceMissing,
            default => ConnectionErrorCategory::Unknown,
        };
    }

    /**
     * $attempt is the retry about to happen (1 for the first retry), so a
     * limit of N allows retries 1..N and a limit of 0 disables retries.
     */
    public function shouldRetry(ConnectionErrorCategory $category, int $attempt): bool
    {
        return $this->isRetryable($category) && ! $this->limitReached($attempt);
    }

    public function limitReached(int $attempt): bool
    {
        return $attempt > $this->retryLimit();
    }

    public function retryLimit(): int
    {
        if (! tenancy()->initialized) {
            return ConnectionSettingsService::DEFAULTS['max_retry_count'];
        }

        return (int) ($this->settings ?? app(ConnectionSettingsService::class))->value('max_retry_count');
    }

    public function isRetryable(ConnectionErrorCategory $category): bool
    {
        return in_array($category, [
            ConnectionErrorCategory::RateLimit,
            ConnectionErrorCategory::Network,
            ConnectionErrorCategory::Timeout,
            ConnectionErrorCategory::ProviderUnavailable,
        ], true);
    }

    public function backoffSeconds(int $attempt): int
    {
        return min(900, (2 ** max(0, $attempt - 1)) * 30);
    }
}
