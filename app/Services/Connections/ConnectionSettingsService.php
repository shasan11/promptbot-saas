<?php

namespace App\Services\Connections;

use App\Models\User;
use App\Services\Tenant\TenantSettingsService;

class ConnectionSettingsService
{
    public const KEY = 'connections.settings';

    public const DEFAULTS = [
        'default_sync_interval' => 'manual',
        'max_retry_count' => 5,
        'request_timeout_seconds' => 30,
        'default_visibility' => 'workspace',
        'ai_tool_mode' => 'approval_required',
        'database_read_only_default' => true,
        'dangerous_action_approval' => true,
        'secret_redaction' => true,
        'webhook_signature_required' => true,
        'logging_level' => 'standard',
        'log_retention_days' => 180,
        'webhook_payload_retention_days' => 30,
        'api_response_retention_days' => 14,
        'raw_payload_retention_days' => 7,
        'resource_metadata_retention_days' => 365,
        'provider_quota_warning_percent' => 80,
        'action_rate_limit_per_hour' => 120,
    ];

    /**
     * Settings stored for Phase 2 (live connectors) that nothing can act on yet:
     * the app makes no outbound connector calls and has no connection sync
     * scheduler. The Settings page labels them so nobody expects an effect.
     */
    public const PENDING_LIVE_CONNECTORS = ['default_sync_interval', 'request_timeout_seconds'];

    /**
     * Settings that cannot be switched off. Redaction only masks credential-like
     * fields, so turning it off would write raw tokens and passwords into logs.
     */
    public const LOCKED_ON = ['secret_redaction'];

    public function __construct(private readonly TenantSettingsService $settings) {}

    public function current(): array
    {
        return $this->sanitize((array) $this->settings->get(self::KEY, []));
    }

    public function value(string $key): mixed
    {
        return $this->current()[$key] ?? self::DEFAULTS[$key] ?? null;
    }

    public function update(array $values, ?User $actor = null): array
    {
        $current = $this->current();
        $updated = $this->sanitize(array_merge($current, $values));

        $this->settings->set(self::KEY, $updated, $actor);

        return $updated;
    }

    public function sanitize(array $values): array
    {
        $values = array_merge(self::DEFAULTS, $values);

        return [
            'default_sync_interval' => $this->choice($values['default_sync_interval'], ['manual', 'hourly', 'every_6_hours', 'daily', 'weekly'], self::DEFAULTS['default_sync_interval']),
            'max_retry_count' => $this->intRange($values['max_retry_count'], 0, 10, self::DEFAULTS['max_retry_count']),
            'request_timeout_seconds' => $this->intRange($values['request_timeout_seconds'], 5, 120, self::DEFAULTS['request_timeout_seconds']),
            'default_visibility' => $this->choice($values['default_visibility'], ['workspace', 'owner_only'], self::DEFAULTS['default_visibility']),
            'ai_tool_mode' => $this->choice($values['ai_tool_mode'], ['disabled', 'read_only', 'approval_required'], self::DEFAULTS['ai_tool_mode']),
            'database_read_only_default' => (bool) $values['database_read_only_default'],
            'dangerous_action_approval' => (bool) $values['dangerous_action_approval'],
            'secret_redaction' => true,
            'webhook_signature_required' => (bool) $values['webhook_signature_required'],
            'logging_level' => $this->choice($values['logging_level'], ['minimal', 'standard', 'verbose'], self::DEFAULTS['logging_level']),
            'log_retention_days' => $this->intRange($values['log_retention_days'], 30, 3650, self::DEFAULTS['log_retention_days']),
            'webhook_payload_retention_days' => $this->intRange($values['webhook_payload_retention_days'], 1, 365, self::DEFAULTS['webhook_payload_retention_days']),
            'api_response_retention_days' => $this->intRange($values['api_response_retention_days'], 1, 365, self::DEFAULTS['api_response_retention_days']),
            'raw_payload_retention_days' => $this->intRange($values['raw_payload_retention_days'], 1, 90, self::DEFAULTS['raw_payload_retention_days']),
            'resource_metadata_retention_days' => $this->intRange($values['resource_metadata_retention_days'], 30, 3650, self::DEFAULTS['resource_metadata_retention_days']),
            'provider_quota_warning_percent' => $this->intRange($values['provider_quota_warning_percent'], 50, 95, self::DEFAULTS['provider_quota_warning_percent']),
            'action_rate_limit_per_hour' => $this->intRange($values['action_rate_limit_per_hour'], 1, 10000, self::DEFAULTS['action_rate_limit_per_hour']),
        ];
    }

    private function choice(mixed $value, array $allowed, string $default): string
    {
        return in_array($value, $allowed, true) ? $value : $default;
    }

    private function intRange(mixed $value, int $min, int $max, int $default): int
    {
        $value = filter_var($value, FILTER_VALIDATE_INT);

        if ($value === false) {
            return $default;
        }

        return max($min, min($max, $value));
    }
}
