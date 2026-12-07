<?php

namespace App\Services\Governance;

use App\Jobs\Governance\ProcessPrivacyRequestJob;
use App\Models\Customer\Contact;
use App\Models\Governance\PrivacyRequest;
use App\Models\User;
use App\Services\Tenancy\TenantStorageService;
use App\Services\Tenant\TenantAuditLogService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Carries out a contact's privacy request once someone approves it.
 *
 * - export: a ZIP of JSON files (profile, contact points, custom fields,
 *   company, tags, lists, conversations with messages, tickets with public
 *   comments, form submissions, CSAT responses, timeline) plus the files
 *   attached to their conversations. Kept for 7 days behind a signed link.
 * - anonymize: the contact's profile, contact points, custom fields, list
 *   and tag memberships, portal and chat sessions, timeline, form
 *   submission details and CSAT comments are removed; their name on
 *   messages becomes "Anonymized contact". Message text is kept.
 * - delete: everything anonymize does, and the text and files of every
 *   message in their conversations, their ticket descriptions and the
 *   conversation metadata are removed, and the contact is archived (soft
 *   deleted).
 *
 * Conversations and tickets themselves stay, pointing at the anonymized
 * contact, so reports still count them. Audit entries name the request,
 * never the personal data.
 */
class PrivacyRequestService
{
    public const EXPORT_DAYS = 7;

    public const ANONYMIZED_NAME = 'Anonymized contact';

    private const REMOVED = '[removed]';

    public function __construct(
        private readonly TenantAuditLogService $audit,
        private readonly TenantStorageService $storage,
    ) {}

    public function approve(PrivacyRequest $request, User $actor): PrivacyRequest
    {
        $this->assertPending($request);
        $request->update(['status' => 'processing', 'handled_by' => $actor->id]);
        $this->record('privacy.request_approved', $request, $actor);

        ProcessPrivacyRequestJob::dispatch($request->id)->afterCommit();

        return $request->refresh();
    }

    public function reject(PrivacyRequest $request, User $actor, ?string $reason): PrivacyRequest
    {
        $this->assertPending($request);
        $request->update([
            'status' => 'rejected',
            'handled_by' => $actor->id,
            'completed_at' => now(),
            'notes' => trim(implode("\n\n", array_filter([$request->notes, $reason ? 'Rejected: '.$reason : null]))) ?: null,
        ]);
        $this->record('privacy.request_rejected', $request, $actor);

        return $request->refresh();
    }

    /**
     * Runs an approved request (from ProcessPrivacyRequestJob).
     */
    public function process(PrivacyRequest $request): PrivacyRequest
    {
        if ($request->status !== 'processing') {
            return $request;
        }

        $contact = Contact::withTrashed()->find($request->contact_id);

        try {
            if (! $contact) {
                throw new RuntimeException('The contact no longer exists.');
            }

            $result = $request->type === 'export' ? $this->export($request, $contact) : $this->erase($contact, $request->type === 'delete');

            $request->update(['status' => 'completed', 'completed_at' => now(), 'result' => $result, 'failure_reason' => null]);
            $this->record('privacy.request_completed', $request, null, $result);
        } catch (Throwable $exception) {
            report($exception);
            // The exception message can quote data; only its type is stored.
            $request->update(['status' => 'failed', 'failure_reason' => 'Processing failed ('.class_basename($exception).'). Check the application log for request '.$request->public_uuid.'.']);
            $this->record('privacy.request_failed', $request);
        }

        return $request->refresh();
    }

    /**
     * Deletes export bundles past their expiry.
     */
    public function purgeExpiredExports(): int
    {
        $purged = 0;

        PrivacyRequest::query()->whereNotNull('export_path')->where('export_expires_at', '<', now())->each(function (PrivacyRequest $request) use (&$purged): void {
            File::delete($request->export_path);
            $request->update(['export_path' => null]);
            $purged++;
        });

        return $purged;
    }

    /**
     * @return array<string, int>
     */
    private function export(PrivacyRequest $request, Contact $contact): array
    {
        $conversations = DB::table('conversations')->where('contact_id', $contact->id)->orderBy('id')->get();
        $messages = DB::table('messages')->whereIn('conversation_id', $conversations->pluck('id'))->where('direction', '!=', 'internal')->orderBy('id')->get();
        $attachments = DB::table('conversation_attachments')->whereIn('message_id', $messages->pluck('id'))->get();
        $tickets = DB::table('tickets')->where('contact_id', $contact->id)->orderBy('id')->get();

        $files = [
            'contact.json' => [
                'profile' => $contact->only(['public_uuid', 'first_name', 'last_name', 'display_name', 'email', 'secondary_email', 'phone', 'secondary_phone', 'country', 'timezone', 'preferred_language', 'status', 'source', 'external_id', 'last_contacted_at', 'last_seen_at', 'metadata', 'created_at', 'updated_at']),
                'contact_points' => DB::table('contact_points')->where('contact_id', $contact->id)->get(['type', 'label', 'value', 'is_primary', 'is_verified', 'created_at']),
                'custom_fields' => $this->customFields($contact),
                'company' => $contact->company_id ? DB::table('companies')->where('id', $contact->company_id)->first(['name', 'domain', 'website', 'phone', 'address', 'city', 'region', 'country']) : null,
                'tags' => DB::table('taggables')->join('tags', 'tags.id', '=', 'taggables.tag_id')->where('taggable_type', Contact::class)->where('taggable_id', $contact->id)->pluck('tags.name'),
                'lists' => DB::table('contact_list_members')->join('contact_lists', 'contact_lists.id', '=', 'contact_list_members.contact_list_id')->where('contact_list_members.contact_id', $contact->id)->pluck('contact_lists.name'),
            ],
            'conversations.json' => $conversations->map(fn ($conversation) => [
                'id' => $conversation->public_uuid,
                'subject' => $conversation->subject,
                'status' => $conversation->status,
                'created_at' => $conversation->created_at,
                'messages' => $messages->where('conversation_id', $conversation->id)->values()->map(fn ($message) => [
                    'id' => $message->public_uuid,
                    'from' => $message->direction === 'inbound' ? 'you' : ($message->sender_name ?: 'support'),
                    'direction' => $message->direction,
                    'body' => $message->body,
                    'sent_at' => $message->sent_at ?? $message->created_at,
                    'attachments' => $attachments->where('message_id', $message->id)->pluck('original_filename')->values(),
                ]),
            ]),
            'tickets.json' => $tickets->map(fn ($ticket) => [
                'number' => $ticket->ticket_number,
                'subject' => $ticket->subject,
                'description' => $ticket->description,
                'created_at' => $ticket->created_at,
                'resolved_at' => $ticket->resolved_at,
                'comments' => DB::table('ticket_comments')->where('ticket_id', $ticket->id)->where('internal', false)->orderBy('id')->get(['author_name', 'body', 'created_at']),
            ]),
            'form_submissions.json' => DB::table('support_form_submissions')->where('contact_id', $contact->id)->get(['public_uuid', 'payload', 'status', 'submitted_at'])
                ->map(fn ($row) => [...(array) $row, 'payload' => json_decode((string) $row->payload, true)]),
            'csat_responses.json' => DB::table('csat_responses')->where('contact_id', $contact->id)->get(['rating', 'comment', 'submitted_at']),
            'activity.json' => DB::table('customer_activities')->where('contact_id', $contact->id)->orderBy('occurred_at')->get(['event_type', 'description', 'occurred_at']),
        ];

        $directory = $this->storage->path('privacy-exports');
        File::ensureDirectoryExists($directory);
        $path = $directory.DIRECTORY_SEPARATOR.$request->public_uuid.'.zip';

        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not create the export file.');
        }

        foreach ($files as $name => $data) {
            $zip->addFromString($name, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }

        $added = 0;

        foreach ($attachments as $attachment) {
            if ($this->isStoredFile($attachment->storage_path)) {
                $message = $messages->firstWhere('id', $attachment->message_id);
                $zip->addFile($attachment->storage_path, 'attachments/'.$message?->public_uuid.'-'.basename((string) $attachment->original_filename));
                $added++;
            }
        }
        foreach ($this->formAttachments($contact)->get() as $attachment) {
            if ($this->isStoredFile($attachment->storage_path)) {
                $zip->addFile($attachment->storage_path, 'form-attachments/'.$attachment->public_uuid.'-'.basename($attachment->original_filename));
                $added++;
            }
        }

        $zip->close();

        $request->update(['export_path' => $path, 'export_expires_at' => now()->addDays(self::EXPORT_DAYS)]);

        return [
            'conversations' => $conversations->count(),
            'messages' => $messages->count(),
            'tickets' => $tickets->count(),
            'attachments' => $added,
        ];
    }

    /**
     * @return array<string, int>
     */
    private function erase(Contact $contact, bool $delete): array
    {
        $conversationIds = DB::table('conversations')->where('contact_id', $contact->id)->pluck('id');
        $counts = [];

        DB::transaction(function () use ($contact, &$counts): void {
            $contact->forceFill([
                'first_name' => null, 'last_name' => null, 'display_name' => self::ANONYMIZED_NAME,
                'email' => null, 'secondary_email' => null, 'phone' => null, 'secondary_phone' => null,
                'country' => null, 'timezone' => null, 'preferred_language' => null, 'avatar_path' => null,
                'external_id' => null, 'last_seen_at' => null, 'metadata' => null, 'status' => 'inactive',
            ])->saveQuietly();

            $counts['contact_points'] = DB::table('contact_points')->where('contact_id', $contact->id)->delete();
            $counts['custom_fields'] = DB::table('custom_field_values')->whereIn('resource_type', ['contact', Contact::class])->where('resource_id', $contact->id)->delete();
            $counts['lists'] = DB::table('contact_list_members')->where('contact_id', $contact->id)->delete();
            $counts['tags'] = DB::table('taggables')->where('taggable_type', Contact::class)->where('taggable_id', $contact->id)->delete();
            $counts['sessions'] = DB::table('customer_portal_tokens')->where('contact_id', $contact->id)->delete()
                + DB::table('web_chat_visitors')->where('contact_id', $contact->id)->delete();
            $counts['timeline'] = DB::table('customer_activities')->where('contact_id', $contact->id)->delete();
            $formAttachments = $this->formAttachments($contact);
            foreach ((clone $formAttachments)->get(['storage_path']) as $attachment) {
                if ($this->isStoredFile($attachment->storage_path)) {
                    File::delete($attachment->storage_path);
                }
            }
            $counts['form_attachments'] = $formAttachments->delete();
            $counts['form_submissions'] = DB::table('support_form_submissions')->where('contact_id', $contact->id)->update(['payload' => '{}', 'ip_hash' => null, 'updated_at' => now()]);
            $counts['csat_comments'] = DB::table('csat_responses')->where('contact_id', $contact->id)->whereNotNull('comment')->update(['comment' => null, 'updated_at' => now()]);
        });

        DB::transaction(function () use ($contact, $conversationIds, $delete, &$counts): void {
            $counts['messages_renamed'] = DB::table('messages')->whereIn('conversation_id', $conversationIds)->where('sender_type', 'contact')
                ->update(['sender_name' => self::ANONYMIZED_NAME, 'updated_at' => now()]);

            if (! $delete) {
                return;
            }

            $counts['attachments'] = $this->deleteAttachments(DB::table('conversation_attachments')->whereIn('message_id', DB::table('messages')->select('id')->whereIn('conversation_id', $conversationIds))->get());
            $counts['messages_removed'] = DB::table('messages')->whereIn('conversation_id', $conversationIds)
                ->update(['body' => self::REMOVED, 'body_html' => null, 'metadata' => null, 'updated_at' => now()]);
            DB::table('conversations')->whereIn('id', $conversationIds)->update(['metadata' => null, 'updated_at' => now()]);
            $counts['tickets'] = DB::table('tickets')->where('contact_id', $contact->id)->update(['description' => self::REMOVED, 'metadata' => null, 'updated_at' => now()]);
            $contact->delete();
        });

        return $counts;
    }

    private function formAttachments(Contact $contact): \Illuminate\Database\Query\Builder
    {
        return DB::table('support_form_attachments')->whereIn(
            'support_form_submission_id',
            DB::table('support_form_submissions')->where('contact_id', $contact->id)->select('id'),
        );
    }

    private function deleteAttachments(Collection $attachments): int
    {
        foreach ($attachments as $attachment) {
            if ($this->isStoredFile($attachment->storage_path)) {
                File::delete($attachment->storage_path);
            }
        }

        return DB::table('conversation_attachments')->whereIn('id', $attachments->pluck('id'))->delete();
    }

    /** Only files inside the application's storage folder are read or deleted. */
    private function isStoredFile(?string $path): bool
    {
        $real = $path ? realpath($path) : false;
        $storage = realpath(storage_path()) ?: storage_path();

        return $real !== false && str_starts_with($real, $storage) && File::isFile($real);
    }

    private function customFields(Contact $contact): Collection
    {
        return DB::table('custom_field_values')
            ->join('custom_fields', 'custom_fields.id', '=', 'custom_field_values.custom_field_id')
            ->whereIn('custom_field_values.resource_type', ['contact', Contact::class])
            ->where('custom_field_values.resource_id', $contact->id)
            ->get(['custom_fields.label', 'custom_field_values.value'])
            ->map(fn ($row) => ['field' => $row->label, 'value' => json_decode((string) $row->value, true)]);
    }

    private function assertPending(PrivacyRequest $request): void
    {
        if ($request->status !== 'pending') {
            throw new InvalidArgumentException('Only pending requests can be approved or rejected.');
        }
    }

    private function record(string $event, PrivacyRequest $request, ?User $actor = null, array $counts = []): void
    {
        $this->audit->record($event, $actor, "Privacy request {$request->public_uuid} ({$request->type}).", $request, subjectLabel: "Privacy request {$request->public_uuid}", metadata: array_filter(['type' => $request->type, 'status' => $request->status, 'counts' => $counts ?: null]));
    }
}
