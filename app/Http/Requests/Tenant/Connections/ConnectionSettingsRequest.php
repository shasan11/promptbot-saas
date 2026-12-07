<?php

namespace App\Http\Requests\Tenant\Connections;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ConnectionSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user('tenant')?->can('connections.settings.manage');
    }

    public function rules(): array
    {
        return [
            'default_sync_interval' => ['required', Rule::in(['manual', 'hourly', 'every_6_hours', 'daily', 'weekly'])],
            'max_retry_count' => ['required', 'integer', 'min:0', 'max:10'],
            'request_timeout_seconds' => ['required', 'integer', 'min:5', 'max:120'],
            'default_visibility' => ['required', Rule::in(['workspace', 'owner_only'])],
            'ai_tool_mode' => ['required', Rule::in(['disabled', 'read_only', 'approval_required'])],
            'database_read_only_default' => ['required', 'boolean'],
            'dangerous_action_approval' => ['required', 'boolean'],
            'secret_redaction' => ['required', 'boolean'],
            'webhook_signature_required' => ['required', 'boolean'],
            'logging_level' => ['required', Rule::in(['minimal', 'standard', 'verbose'])],
            'log_retention_days' => ['required', 'integer', 'min:30', 'max:3650'],
            'webhook_payload_retention_days' => ['required', 'integer', 'min:1', 'max:365'],
            'api_response_retention_days' => ['required', 'integer', 'min:1', 'max:365'],
            'raw_payload_retention_days' => ['required', 'integer', 'min:1', 'max:90'],
            'resource_metadata_retention_days' => ['required', 'integer', 'min:30', 'max:3650'],
            'provider_quota_warning_percent' => ['required', 'integer', 'min:50', 'max:95'],
            'action_rate_limit_per_hour' => ['required', 'integer', 'min:1', 'max:10000'],
        ];
    }
}
