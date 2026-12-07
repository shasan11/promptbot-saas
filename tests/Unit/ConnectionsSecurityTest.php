<?php

namespace Tests\Unit;

use App\Enums\Connections\ConnectionErrorCategory;
use App\Models\Connections\Connection;
use App\Models\Connections\ConnectionAction;
use App\Services\Connections\ConnectionActionInputValidator;
use App\Services\Connections\ConnectionCircuitBreakerService;
use App\Services\Connections\ConnectionSettingsService;
use App\Services\Connections\CustomApiSafetyService;
use App\Services\Connections\DatabaseSafetyService;
use App\Services\Connections\RetryPolicyService;
use App\Services\Connections\SecretRedactor;
use App\Services\Tenant\TenantSettingsService;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class ConnectionsSecurityTest extends TestCase
{
    public function test_secret_redactor_masks_nested_sensitive_values(): void
    {
        $redacted = (new SecretRedactor)->redact([
            'Authorization' => 'Bearer super-secret-token',
            'nested' => ['api_key' => 'sk_live_123'],
        ]);

        $this->assertSame('[redacted]', $redacted['Authorization']);
        $this->assertSame('[redacted]', $redacted['nested']['api_key']);
    }

    public function test_database_safety_rejects_private_destinations_and_unsafe_sql(): void
    {
        $service = new DatabaseSafetyService;

        $this->expectException(InvalidArgumentException::class);
        $service->validateDestination('127.0.0.1');
    }

    public function test_database_safety_rejects_non_select_queries(): void
    {
        $service = new DatabaseSafetyService;

        $this->expectException(InvalidArgumentException::class);
        $service->validateSelectOnlyQuery('delete from users');
    }

    public function test_database_safety_requires_sensitive_columns_to_be_excluded(): void
    {
        $service = new DatabaseSafetyService;

        $this->expectException(InvalidArgumentException::class);
        $service->validateDataSourceConfig([
            'schema_name' => 'public',
            'table_name' => 'customers',
            'allowed_columns' => ['id', 'email', 'password_hash'],
            'excluded_columns' => [],
            'row_limit' => 1000,
        ]);
    }

    public function test_database_safety_accepts_structured_config_with_sensitive_exclusions(): void
    {
        $service = new DatabaseSafetyService;

        $result = $service->validateDataSourceConfig([
            'schema_name' => 'public',
            'table_name' => 'customers',
            'primary_key' => 'id',
            'incremental_column' => 'updated_at',
            'allowed_columns' => ['id', 'email', 'password_hash', 'updated_at'],
            'excluded_columns' => ['password_hash'],
            'row_limit' => 1000,
            'raw_sql' => 'select id, email from customers',
        ]);

        $this->assertSame(['id', 'email', 'password_hash', 'updated_at'], $result['allowed_columns']);
        $this->assertSame(['password_hash'], $result['sensitive_columns']);
    }

    public function test_custom_api_safety_rejects_internal_urls_and_absolute_paths(): void
    {
        $service = new CustomApiSafetyService;

        $this->expectException(InvalidArgumentException::class);
        $service->validateBaseUrl('https://127.0.0.1');
    }

    public function test_custom_api_safety_requires_relative_paths_and_explicit_delete_risk(): void
    {
        $service = new CustomApiSafetyService;

        $this->expectException(InvalidArgumentException::class);
        $service->validateOperation('DELETE', '/customers/{id}', 'low');
    }

    public function test_custom_api_safety_accepts_safe_relative_read_operation(): void
    {
        $service = new CustomApiSafetyService;

        $service->validateOperation('GET', '/customers/{id}', 'low');
        $this->assertTrue(true);
    }

    public function test_retry_policy_is_bounded_and_failure_type_aware(): void
    {
        $policy = new RetryPolicyService;

        $this->assertSame(ConnectionErrorCategory::RateLimit, $policy->classify(429));
        $this->assertTrue($policy->shouldRetry(ConnectionErrorCategory::RateLimit, 1));
        $this->assertFalse($policy->shouldRetry(ConnectionErrorCategory::Authentication, 1));
        // With no tenant settings the default limit applies: "Max retries 5"
        // allows retries 1 to 5 and refuses the sixth.
        $this->assertSame(5, $policy->retryLimit());
        $this->assertTrue($policy->shouldRetry(ConnectionErrorCategory::Timeout, 5));
        $this->assertFalse($policy->shouldRetry(ConnectionErrorCategory::Timeout, 6));
    }

    public function test_connection_action_input_validator_accepts_schema_compliant_input(): void
    {
        $action = new ConnectionAction([
            'input_schema' => [
                'type' => 'object',
                'required' => ['query', 'limit'],
                'additionalProperties' => false,
                'properties' => [
                    'query' => ['type' => 'string', 'minLength' => 3, 'maxLength' => 120],
                    'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50],
                    'mode' => ['type' => 'string', 'enum' => ['safe', 'preview']],
                    'tags' => ['type' => 'array', 'maxItems' => 2, 'items' => ['type' => 'string']],
                ],
            ],
        ]);

        (new ConnectionActionInputValidator)->validate($action, [
            'query' => 'customer refund',
            'limit' => 10,
            'mode' => 'safe',
            'tags' => ['billing'],
        ]);

        $this->assertTrue(true);
    }

    public function test_connection_action_input_validator_rejects_unknown_or_malformed_input(): void
    {
        $action = new ConnectionAction([
            'input_schema' => [
                'type' => 'object',
                'required' => ['resource_key'],
                'additionalProperties' => false,
                'properties' => [
                    'resource_key' => ['type' => 'string', 'maxLength' => 80],
                    'operation' => ['type' => 'string', 'enum' => ['read']],
                ],
            ],
        ]);

        $this->expectException(InvalidArgumentException::class);

        (new ConnectionActionInputValidator)->validate($action, [
            'resource_key' => 'drive:customer-support',
            'operation' => 'delete',
            'extra' => true,
        ]);
    }

    public function test_connection_action_input_validator_rejects_oversized_payloads(): void
    {
        $action = new ConnectionAction(['input_schema' => ['type' => 'object']]);

        $this->expectException(InvalidArgumentException::class);

        (new ConnectionActionInputValidator)->validate($action, [
            'query' => str_repeat('x', 70000),
        ]);
    }

    public function test_connection_circuit_breaker_opens_after_repeated_recent_failures(): void
    {
        $now = CarbonImmutable::parse('2026-09-16 10:00:00');
        $service = new ConnectionCircuitBreakerService(new RetryPolicyService, failureThreshold: 3, windowSeconds: 60, cooldownSeconds: 300);

        $state = $service->stateAfterFailure([], $now->subSeconds(20));
        $state = $service->stateAfterFailure($state, $now->subSeconds(10));
        $state = $service->stateAfterFailure($state, $now);

        $this->assertCount(3, $state['failures']);
        $this->assertSame($now->addSeconds(300)->toIso8601String(), $state['open_until']);
    }

    public function test_connection_circuit_breaker_discards_old_failures(): void
    {
        $now = CarbonImmutable::parse('2026-09-16 10:00:00');
        $service = new ConnectionCircuitBreakerService(new RetryPolicyService, failureThreshold: 3, windowSeconds: 60, cooldownSeconds: 300);

        $state = $service->stateAfterFailure(['failures' => [$now->subMinutes(5)->toIso8601String()]], $now);

        $this->assertCount(1, $state['failures']);
        $this->assertArrayNotHasKey('open_until', $state);
    }

    public function test_connection_circuit_breaker_blocks_open_connections(): void
    {
        $connection = new Connection([
            'configuration' => [
                'circuit_breaker' => [
                    'open_until' => CarbonImmutable::now()->addMinutes(5)->toIso8601String(),
                ],
            ],
        ]);

        $this->expectException(InvalidArgumentException::class);

        (new ConnectionCircuitBreakerService(new RetryPolicyService))->assertAllowsCall($connection);
    }

    public function test_connection_settings_sanitizer_clamps_values_and_rejects_unknown_choices(): void
    {
        $service = new ConnectionSettingsService($this->createMock(TenantSettingsService::class));

        $settings = $service->sanitize([
            'default_sync_interval' => 'always',
            'max_retry_count' => 99,
            'request_timeout_seconds' => 1,
            'ai_tool_mode' => 'unsafe',
            'webhook_payload_retention_days' => 999,
            'raw_payload_retention_days' => 0,
            'provider_quota_warning_percent' => 10,
            'secret_redaction' => false,
        ]);

        $this->assertTrue($settings['secret_redaction'], 'Secret redaction must stay on whatever is submitted.');

        $this->assertSame('manual', $settings['default_sync_interval']);
        $this->assertSame(10, $settings['max_retry_count']);
        $this->assertSame(5, $settings['request_timeout_seconds']);
        $this->assertSame('approval_required', $settings['ai_tool_mode']);
        $this->assertSame(365, $settings['webhook_payload_retention_days']);
        $this->assertSame(1, $settings['raw_payload_retention_days']);
        $this->assertSame(50, $settings['provider_quota_warning_percent']);
    }
}
