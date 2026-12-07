<?php

namespace App\Services\Connections;

use App\Models\Connections\Connection;
use App\Models\Connections\ConnectionLog;
use App\Models\Connections\DataSource;
use App\Models\Connections\SyncRun;
use App\Models\User;
use Illuminate\Support\Str;

class ConnectionAuditService
{
    /**
     * Routine successful events the "minimal" logging level leaves out.
     * Security and configuration events (credentials, permissions, deletion,
     * OAuth, approvals) are always kept, as are warnings and errors.
     */
    public const ROUTINE_EVENTS = [
        'sync.started',
        'sync.completed',
        'action.executed',
        'connection.tested',
        'resources.discovered',
        'mcp_tool.discovered',
    ];

    private const SUMMARY_LIMIT = 2000;

    public function __construct(
        private readonly SecretRedactor $redactor,
        private readonly ?ConnectionSettingsService $settings = null,
    ) {}

    public function record(
        string $event,
        ?Connection $connection = null,
        ?User $actor = null,
        string $status = 'ok',
        ?string $message = null,
        array $context = [],
        ?DataSource $dataSource = null,
        ?SyncRun $syncRun = null,
        string $level = 'info',
    ): ConnectionLog {
        $attributes = [
            'tenant_id' => tenant('id'),
            'connection_id' => $connection?->id,
            'data_source_id' => $dataSource?->id,
            'sync_run_id' => $syncRun?->id,
            'level' => $level,
            'event' => $event,
            'status' => $status,
            'message' => $message,
            'actor_type' => $actor ? User::class : null,
            'actor_id' => $actor?->id,
            'context' => $this->redactor->redact($context),
            'correlation_id' => (string) Str::uuid(),
            'created_at' => now(),
        ];

        // Callers never use the returned log, but the signature promises one:
        // a skipped event returns an unsaved model instead of null.
        if ($this->skips($event, $status, $level)) {
            return new ConnectionLog($attributes);
        }

        return ConnectionLog::create($attributes);
    }

    public function isVerbose(): bool
    {
        return $this->loggingLevel() === 'verbose';
    }

    /**
     * A redacted, size-bounded copy of a payload for verbose logs.
     */
    public function summarize(mixed $value): mixed
    {
        $redacted = $this->redactor->redact($value);
        $json = json_encode($redacted, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        if ($json === false || strlen($json) <= self::SUMMARY_LIMIT) {
            return $redacted;
        }

        return Str::limit($json, self::SUMMARY_LIMIT);
    }

    private function skips(string $event, string $status, string $level): bool
    {
        return $this->loggingLevel() === 'minimal'
            && $level === 'info'
            && $status === 'ok'
            && in_array($event, self::ROUTINE_EVENTS, true);
    }

    private function loggingLevel(): string
    {
        if (! tenancy()->initialized) {
            return 'standard';
        }

        return (string) ($this->settings ?? app(ConnectionSettingsService::class))->value('logging_level');
    }
}
