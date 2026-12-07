<?php

namespace App\Services\Governance;

use App\Services\Tenant\TenantAuditLogService;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * Applies the workspace's data retention policies (Developer > Retention):
 * records older than `retain_days` are deleted or anonymized.
 *
 * | resource      | delete                                  | anonymize                               |
 * |---------------|-----------------------------------------|-----------------------------------------|
 * | messages      | messages (and their files) in closed or | body "[removed]", sender name and       |
 * |               | resolved conversations                  | metadata cleared                        |
 * | attachments   | files, then rows (closed or resolved    | same as delete                          |
 * |               | conversations)                          |                                         |
 * | api_logs      | api_request_logs rows                   | IP hash cleared                         |
 * | webhook_logs  | finished outbound webhook deliveries    | payload and response cleared            |
 * | audit_logs    | activity_logs rows                      | IP address and user agent cleared       |
 *
 * Messages and attachments in open conversations are never touched. Rows
 * are processed 500 at a time, and an anonymized row is not counted again.
 */
class DataRetentionService
{
    public const RESOURCES = ['messages', 'attachments', 'api_logs', 'webhook_logs', 'audit_logs'];

    private const CHUNK = 500;

    /** A safety stop: at most this many chunks per policy per run. */
    private const MAX_CHUNKS = 2000;

    private const REMOVED = '[removed]';

    public function __construct(private readonly TenantAuditLogService $audit) {}

    /**
     * Applies every active policy, or with `$dryRun` only counts what each
     * would change.
     *
     * @return array<string, array{action: string, retain_days: int, affected: int}>
     */
    public function apply(bool $dryRun = false): array
    {
        $results = [];

        foreach (DB::table('data_retention_policies')->where('active', true)->whereIn('resource_type', self::RESOURCES)->get() as $policy) {
            $cutoff = now()->subDays(max(30, (int) $policy->retain_days));
            $action = $policy->action === 'delete' ? 'delete' : 'anonymize';
            $affected = $dryRun ? $this->count($policy->resource_type, $action, $cutoff) : $this->run($policy->resource_type, $action, $cutoff);

            $results[$policy->resource_type] = ['action' => $action, 'retain_days' => (int) $policy->retain_days, 'affected' => $affected];

            if (! $dryRun) {
                DB::table('data_retention_policies')->where('id', $policy->id)->update(['last_applied_at' => now(), 'last_affected' => $affected]);
            }
        }

        if (! $dryRun && $results !== []) {
            $this->audit->record('governance.retention_applied', description: 'Data retention policies applied.', subjectType: 'data_retention', metadata: ['results' => $results]);
        }

        return $results;
    }

    public function count(string $resource, string $action, Carbon $cutoff): int
    {
        return $this->candidates($resource, $action, $cutoff)->count();
    }

    private function run(string $resource, string $action, Carbon $cutoff): int
    {
        $total = 0;

        for ($chunk = 0; $chunk < self::MAX_CHUNKS; $chunk++) {
            $ids = $this->candidates($resource, $action, $cutoff)->orderBy($this->table($resource).'.id')->limit(self::CHUNK)->pluck($this->table($resource).'.id')->all();

            if ($ids === []) {
                break;
            }

            DB::transaction(fn () => $this->process($resource, $action, $ids));
            $total += count($ids);

            if (count($ids) < self::CHUNK) {
                break;
            }
        }

        return $total;
    }

    private function process(string $resource, string $action, array $ids): void
    {
        match (true) {
            $resource === 'messages' && $action === 'delete' => $this->deleteMessages($ids),
            $resource === 'messages' => DB::table('messages')->whereIn('id', $ids)->update(['body' => self::REMOVED, 'body_html' => null, 'sender_name' => null, 'metadata' => null, 'updated_at' => now()]),
            $resource === 'attachments' => $this->deleteAttachments(DB::table('conversation_attachments')->whereIn('id', $ids)),
            $resource === 'api_logs' && $action === 'delete' => DB::table('api_request_logs')->whereIn('id', $ids)->delete(),
            $resource === 'api_logs' => DB::table('api_request_logs')->whereIn('id', $ids)->update(['ip_hash' => null]),
            $resource === 'webhook_logs' && $action === 'delete' => DB::table('outbound_webhook_deliveries')->whereIn('id', $ids)->delete(),
            $resource === 'webhook_logs' => DB::table('outbound_webhook_deliveries')->whereIn('id', $ids)->update(['payload' => '{}', 'response_excerpt' => null, 'updated_at' => now()]),
            $resource === 'audit_logs' && $action === 'delete' => DB::table('activity_logs')->whereIn('id', $ids)->delete(),
            $resource === 'audit_logs' => DB::table('activity_logs')->whereIn('id', $ids)->update(['ip_address' => null, 'user_agent' => null]),
        };
    }

    /**
     * The rows a policy would change: older than the cutoff, and for
     * anonymize, not anonymized already.
     */
    private function candidates(string $resource, string $action, Carbon $cutoff): Builder
    {
        $anonymize = $action === 'anonymize';

        return match ($resource) {
            'messages' => $this->inFinishedConversations(DB::table('messages'), 'messages.conversation_id')
                ->where('messages.created_at', '<', $cutoff)
                ->when($anonymize, fn (Builder $query) => $query->where(fn (Builder $q) => $q->whereNull('messages.body')->orWhere('messages.body', '!=', self::REMOVED)->orWhereNotNull('messages.sender_name'))),
            'attachments' => $this->inFinishedConversations(
                DB::table('conversation_attachments')->join('messages', 'messages.id', '=', 'conversation_attachments.message_id'),
                'messages.conversation_id',
            )->where('conversation_attachments.created_at', '<', $cutoff),
            'api_logs' => DB::table('api_request_logs')
                ->where('created_at', '<', $cutoff)
                ->when($anonymize, fn (Builder $query) => $query->whereNotNull('ip_hash')),
            // Pending deliveries are still being retried.
            'webhook_logs' => DB::table('outbound_webhook_deliveries')
                ->where('created_at', '<', $cutoff)
                ->where('status', '!=', 'pending')
                ->when($anonymize, fn (Builder $query) => $query->where(fn (Builder $q) => $q->whereNotNull('response_excerpt')->orWhereRaw('LENGTH(payload) > 2'))),
            'audit_logs' => DB::table('activity_logs')
                ->where('created_at', '<', $cutoff)
                ->when($anonymize, fn (Builder $query) => $query->where(fn (Builder $q) => $q->whereNotNull('ip_address')->orWhereNotNull('user_agent'))),
        };
    }

    private function inFinishedConversations(Builder $query, string $column): Builder
    {
        return $query->whereIn($column, DB::table('conversations')->select('id')->whereIn('status', ['closed', 'resolved']));
    }

    private function table(string $resource): string
    {
        return match ($resource) {
            'messages' => 'messages',
            'attachments' => 'conversation_attachments',
            'api_logs' => 'api_request_logs',
            'webhook_logs' => 'outbound_webhook_deliveries',
            'audit_logs' => 'activity_logs',
        };
    }

    private function deleteMessages(array $ids): void
    {
        $this->deleteAttachments(DB::table('conversation_attachments')->whereIn('message_id', $ids));
        DB::table('messages')->whereIn('reply_to_message_id', $ids)->update(['reply_to_message_id' => null]);
        DB::table('messages')->whereIn('id', $ids)->delete();
    }

    /**
     * Deletes the files first, then the rows. Only files inside the
     * application's storage folder are deleted.
     */
    private function deleteAttachments(Builder $query): void
    {
        $storage = realpath(storage_path()) ?: storage_path();
        $rows = (clone $query)->get(['conversation_attachments.id', 'conversation_attachments.storage_path']);

        foreach ($rows as $row) {
            $path = realpath((string) $row->storage_path);

            if ($path && str_starts_with($path, $storage) && File::isFile($path)) {
                File::delete($path);
            }
        }

        DB::table('conversation_attachments')->whereIn('id', $rows->pluck('id'))->delete();
    }
}
