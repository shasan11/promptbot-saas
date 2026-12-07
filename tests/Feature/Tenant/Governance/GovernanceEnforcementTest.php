<?php

namespace Tests\Feature\Tenant\Governance;

use App\Models\Channel\Channel;
use App\Models\Customer\Contact;
use App\Models\Governance\PrivacyRequest;
use App\Models\Inbox\Conversation;
use App\Models\Inbox\Message;
use App\Services\Tenancy\TenantStorageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;
use ZipArchive;

/**
 * Retention policies remove or anonymize only old records, and privacy
 * requests export or erase a contact end to end. One workspace for both,
 * as each takes a while to provision.
 */
class GovernanceEnforcementTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    protected function tearDown(): void
    {
        $this->cleanUpTenants();
        parent::tearDown();
    }

    public function test_retention_policies_and_privacy_requests_take_effect(): void
    {
        [$tenant, $domain] = $this->createTenantWithDomain();
        $admin = $this->createTenantUser($tenant, ['name' => 'Privacy Admin'], 'Tenant Administrator');
        $old = now()->subDays(400);

        $ids = $this->inTenant($tenant, function () use ($old) {
            $channel = Channel::create(['type' => 'web_chat', 'name' => 'Widget', 'status' => 'active']);
            $contact = Contact::create(['display_name' => 'Jane Roe', 'first_name' => 'Jane', 'email' => 'jane@example.test', 'phone' => '+15550100', 'status' => 'active', 'source' => 'web_chat']);
            $closed = Conversation::create(['contact_id' => $contact->id, 'channel_id' => $channel->id, 'status' => 'closed', 'priority' => 'normal']);
            $open = Conversation::create(['contact_id' => $contact->id, 'channel_id' => $channel->id, 'status' => 'open', 'priority' => 'normal']);

            $oldClosed = $this->message($closed, 'Old closed message', $old);
            $newClosed = $this->message($closed, 'Recent closed message', now());
            $oldOpen = $this->message($open, 'Old open message', $old);
            $oldFile = $this->attachment($oldClosed, $old);
            $newFile = $this->attachment($newClosed, now());

            DB::table('api_request_logs')->insert([
                ['method' => 'GET', 'path' => '/api/old', 'status_code' => 200, 'duration_ms' => 5, 'ip_hash' => 'a', 'created_at' => $old],
                ['method' => 'GET', 'path' => '/api/new', 'status_code' => 200, 'duration_ms' => 5, 'ip_hash' => 'b', 'created_at' => now()],
            ]);
            $hook = DB::table('outbound_webhooks')->insertGetId(['public_uuid' => (string) Str::uuid(), 'name' => 'Hook', 'url' => 'https://example.test/hook', 'events' => '[]', 'secret_encrypted' => 'x', 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
            foreach ([['old-done', 'delivered', $old], ['old-pending', 'pending', $old], ['new-done', 'delivered', now()]] as [$eventId, $status, $at]) {
                DB::table('outbound_webhook_deliveries')->insert(['public_uuid' => (string) Str::uuid(), 'outbound_webhook_id' => $hook, 'event' => 'ticket.created', 'event_id' => $eventId, 'payload' => json_encode(['email' => 'jane@example.test']), 'status' => $status, 'response_excerpt' => 'ok', 'created_at' => $at, 'updated_at' => $at]);
            }
            DB::table('activity_logs')->insert(['event' => 'old.event', 'ip_address' => '10.0.0.1', 'user_agent' => 'UA', 'created_at' => $old, 'updated_at' => $old]);

            DB::table('ticket_statuses')->insertOrIgnore(['public_uuid' => (string) Str::uuid(), 'name' => 'Open', 'slug' => 'open-test', 'category' => 'open', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('tickets')->insert(['public_uuid' => (string) Str::uuid(), 'ticket_number' => 'T-1', 'subject' => 'Refund', 'description' => 'My card ends 4242, call me on +15550100', 'contact_id' => $contact->id, 'status_id' => DB::table('ticket_statuses')->value('id'), 'priority' => 'normal', 'source' => 'manual', 'created_at' => now(), 'updated_at' => now()]);

            foreach ([['messages', 365, 'anonymize', true], ['attachments', 365, 'delete', true], ['api_logs', 365, 'delete', true], ['webhook_logs', 365, 'anonymize', true], ['audit_logs', 365, 'delete', false]] as [$resource, $days, $action, $active]) {
                DB::table('data_retention_policies')->insert(['resource_type' => $resource, 'retain_days' => $days, 'action' => $action, 'active' => $active, 'created_at' => now(), 'updated_at' => now()]);
            }

            return compact('contact', 'oldClosed', 'newClosed', 'oldOpen', 'oldFile', 'newFile') + ['contactId' => $contact->id];
        });

        // Dry run: counts, changes nothing.
        $this->actingAs($admin, 'tenant')->post("http://{$domain}/developer/retention/preview")->assertRedirect()
            ->assertSessionHas('retention_preview', fn ($preview) => $preview['messages']['affected'] === 1
                && $preview['attachments']['affected'] === 1
                && $preview['api_logs']['affected'] === 1
                && $preview['webhook_logs']['affected'] === 1
                && ! isset($preview['audit_logs']));
        $this->inTenant($tenant, fn () => $this->assertSame('Old closed message', Message::find($ids['oldClosed']->id)->body));

        $this->artisan('governance:apply-retention', ['--tenant' => [$tenant->id]])->assertSuccessful();

        $this->inTenant($tenant, function () use ($ids) {
            // Messages: only the old one in a closed conversation.
            $this->assertSame('[removed]', Message::find($ids['oldClosed']->id)->body);
            $this->assertNull(Message::find($ids['oldClosed']->id)->sender_name);
            $this->assertSame('Recent closed message', Message::find($ids['newClosed']->id)->body);
            $this->assertSame('Old open message', Message::find($ids['oldOpen']->id)->body);

            // Attachments: the old file and row are gone, the new one stays.
            $this->assertFalse(File::exists($ids['oldFile']['path']));
            $this->assertTrue(File::exists($ids['newFile']['path']));
            $this->assertSame(1, DB::table('conversation_attachments')->count());

            $this->assertSame(['/api/new'], DB::table('api_request_logs')->pluck('path')->all());

            $deliveries = DB::table('outbound_webhook_deliveries')->get()->keyBy('event_id');
            $this->assertSame('{}', $deliveries['old-done']->payload);
            $this->assertNull($deliveries['old-done']->response_excerpt);
            $this->assertStringContainsString('jane@example.test', $deliveries['old-pending']->payload);
            $this->assertStringContainsString('jane@example.test', $deliveries['new-done']->payload);

            // The inactive audit policy changed nothing.
            $this->assertSame('10.0.0.1', DB::table('activity_logs')->where('event', 'old.event')->value('ip_address'));
            $this->assertSame(1, (int) DB::table('data_retention_policies')->where('resource_type', 'messages')->value('last_affected'));
            $this->assertTrue(DB::table('activity_logs')->where('event', 'governance.retention_applied')->exists());

            // A second run finds nothing new to anonymize.
            $this->assertSame(0, app(\App\Services\Governance\DataRetentionService::class)->apply()['messages']['affected']);
        });

        // Export: approve, then download the bundle.
        $this->actingAs($admin, 'tenant')->post("http://{$domain}/developer/privacy", ['contact_id' => $ids['contactId'], 'type' => 'export'])->assertSessionHasNoErrors();
        $export = $this->inTenant($tenant, fn () => PrivacyRequest::query()->where('type', 'export')->sole());
        $this->assertSame('pending', $export->status);

        $this->actingAs($admin, 'tenant')->post("http://{$domain}/developer/privacy/{$export->public_uuid}/approve")->assertSessionHasNoErrors();
        $export = $this->inTenant($tenant, fn () => $export->fresh());
        $this->assertSame('completed', $export->status, (string) $export->failure_reason);
        $this->assertSame(1, $export->result['tickets']);
        $this->assertSame(1, $export->result['attachments']);

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($export->export_path));
        $this->assertStringContainsString('jane@example.test', $zip->getFromName('contact.json'));
        $this->assertStringContainsString('Recent closed message', $zip->getFromName('conversations.json'));
        $this->assertStringContainsString('My card ends 4242', $zip->getFromName('tickets.json'));
        $this->assertSame(1, collect(range(0, $zip->numFiles - 1))->filter(fn ($i) => str_starts_with($zip->getNameIndex($i), 'attachments/'))->count());
        $zip->close();

        $download = $this->inTenant($tenant, fn () => \Illuminate\Support\Facades\URL::temporarySignedRoute('tenant.admin.governance.privacy.download', now()->addMinutes(5), $export));
        $this->actingAs($admin, 'tenant')->get(str_replace(parse_url($download, PHP_URL_HOST), $domain, $download))->assertOk()->assertHeader('content-type', 'application/zip');
        $this->actingAs($admin, 'tenant')->get("http://{$domain}/developer/privacy/{$export->public_uuid}/download")->assertForbidden();

        // Delete: needs ERASE, then removes personal data but keeps the ticket.
        $this->actingAs($admin, 'tenant')->post("http://{$domain}/developer/privacy", ['contact_id' => $ids['contactId'], 'type' => 'delete']);
        $erase = $this->inTenant($tenant, fn () => PrivacyRequest::query()->where('type', 'delete')->sole());
        $this->actingAs($admin, 'tenant')->post("http://{$domain}/developer/privacy/{$erase->public_uuid}/approve", ['confirmation' => 'yes'])->assertSessionHasErrors('confirmation');
        $this->assertSame('pending', $this->inTenant($tenant, fn () => $erase->fresh()->status));
        $this->actingAs($admin, 'tenant')->post("http://{$domain}/developer/privacy/{$erase->public_uuid}/approve", ['confirmation' => 'ERASE'])->assertSessionHasNoErrors();

        $this->inTenant($tenant, function () use ($ids, $erase) {
            $this->assertSame('completed', $erase->fresh()->status, (string) $erase->fresh()->failure_reason);
            $contact = Contact::withTrashed()->find($ids['contactId']);
            $this->assertTrue($contact->trashed());
            $this->assertSame(['Anonymized contact', null, null, null], [$contact->display_name, $contact->first_name, $contact->email, $contact->phone]);
            $this->assertSame(0, DB::table('messages')->where('body', '!=', '[removed]')->count());
            $this->assertSame(0, DB::table('conversation_attachments')->count());
            $this->assertFalse(File::exists($ids['newFile']['path']));
            $this->assertSame(1, DB::table('tickets')->where('contact_id', $ids['contactId'])->count());
            $this->assertSame('[removed]', DB::table('tickets')->value('description'));
            $this->assertSame(2, DB::table('conversations')->where('contact_id', $ids['contactId'])->count());

            // The audit trail names the requests, never the contact's data.
            $privacyAudit = DB::table('activity_logs')->where('event', 'like', 'privacy.%')->get();
            $this->assertContains('privacy.request_completed', $privacyAudit->pluck('event')->all());
            $this->assertStringNotContainsString('jane@example.test', $privacyAudit->toJson());
            $this->assertStringNotContainsString('Jane', $privacyAudit->toJson());
        });
    }

    private function message(Conversation $conversation, string $body, $at): Message
    {
        $message = $conversation->messages()->create(['sender_type' => 'contact', 'sender_id' => $conversation->contact_id, 'sender_name' => 'Jane Roe', 'direction' => 'inbound', 'body' => $body, 'status' => 'received']);
        DB::table('messages')->where('id', $message->id)->update(['created_at' => $at, 'updated_at' => $at]);

        return $message;
    }

    private function attachment(Message $message, $at): array
    {
        $directory = app(TenantStorageService::class)->path('conversation-attachments/'.$message->conversation_id);
        File::ensureDirectoryExists($directory);
        $path = $directory.DIRECTORY_SEPARATOR.Str::uuid().'.txt';
        File::put($path, 'file for '.$message->body);
        $id = $message->attachments()->create(['original_filename' => 'note.txt', 'stored_filename' => basename($path), 'mime_type' => 'text/plain', 'file_size' => 10, 'storage_disk' => 'tenant_private', 'storage_path' => $path, 'checksum' => hash('sha256', 'x')])->id;
        DB::table('conversation_attachments')->where('id', $id)->update(['created_at' => $at]);

        return ['id' => $id, 'path' => $path];
    }

    private function inTenant($tenant, callable $callback): mixed
    {
        tenancy()->initialize($tenant);

        try {
            return $callback();
        } finally {
            tenancy()->end();
        }
    }
}
