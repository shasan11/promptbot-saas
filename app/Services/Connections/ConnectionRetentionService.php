<?php

namespace App\Services\Connections;

use Illuminate\Support\Facades\DB;

class ConnectionRetentionService
{
    public function __construct(private readonly ConnectionSettingsService $settings) {}

    public function prune(): array
    {
        $settings = $this->settings->current();

        $logCutoff = now()->subDays($settings['log_retention_days']);
        $webhookPayloadCutoff = now()->subDays($settings['webhook_payload_retention_days']);
        $apiResponseCutoff = now()->subDays($settings['api_response_retention_days']);
        $rawPayloadCutoff = now()->subDays($settings['raw_payload_retention_days']);
        $resourceMetadataCutoff = now()->subDays($settings['resource_metadata_retention_days']);

        return [
            'connection_logs_deleted' => DB::table('connection_logs')
                ->where('created_at', '<', $logCutoff)
                ->delete(),
            'sync_runs_deleted' => DB::table('sync_runs')
                ->whereNotNull('completed_at')
                ->where('completed_at', '<', $logCutoff)
                ->delete(),
            'health_checks_deleted' => DB::table('connection_health_checks')
                ->where('checked_at', '<', $logCutoff)
                ->delete(),
            'webhook_payloads_redacted' => DB::table('webhook_events')
                ->whereNotNull('payload')
                ->where('received_at', '<', $webhookPayloadCutoff)
                ->update([
                    'headers' => null,
                    'payload' => null,
                    'signature' => null,
                    'updated_at' => now(),
                ]),
            'action_outputs_redacted' => DB::table('connection_action_executions')
                ->whereNotNull('output')
                ->where('created_at', '<', $apiResponseCutoff)
                ->update([
                    'output' => null,
                    'updated_at' => now(),
                ]),
            'action_inputs_redacted' => DB::table('connection_action_executions')
                ->whereNotNull('input')
                ->where('created_at', '<', $rawPayloadCutoff)
                ->update([
                    'input' => null,
                    'updated_at' => now(),
                ]),
            'sync_item_metadata_redacted' => DB::table('sync_run_items')
                ->whereNotNull('metadata')
                ->where('created_at', '<', $rawPayloadCutoff)
                ->update([
                    'metadata' => null,
                    'updated_at' => now(),
                ]),
            'usage_metadata_redacted' => DB::table('connection_usage_records')
                ->whereNotNull('metadata')
                ->where('created_at', '<', $apiResponseCutoff)
                ->update([
                    'metadata' => null,
                ]),
            'resource_metadata_redacted' => DB::table('connection_resources')
                ->whereNotNull('metadata')
                ->where('updated_at', '<', $resourceMetadataCutoff)
                ->update([
                    'metadata' => null,
                    'updated_at' => now(),
                ]),
        ];
    }
}
