<?php

namespace Tests\Feature\Tenant\Experience;

use App\Models\Channel\Channel;
use App\Models\Customer\Contact;
use App\Models\Customer\CustomField;
use App\Models\Customer\Tag;
use App\Models\Inbox\Conversation;
use App\Models\Team;
use App\Services\Automation\AutomationExecutionService;
use App\Services\Operations\RoutingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

class CustomerExperienceTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    protected function tearDown(): void
    {
        $this->cleanUpTenants();
        parent::tearDown();
    }

    public function test_segments_power_contact_results_csv_counts_automation_and_routing(): void
    {
        [$tenant, $domain] = $this->createTenantWithDomain();
        $admin = $this->createTenantUser($tenant);
        $base = "http://{$domain}";
        [$matching, $excluded, $tag, $team] = $this->inTenant($tenant, function (): array {
            $matching = Contact::create(['display_name' => 'Matching contact', 'email' => 'match@example.test', 'country' => 'AE', 'status' => 'vip']);
            $excluded = Contact::create(['display_name' => 'Excluded contact', 'country' => 'AE', 'status' => 'active']);
            $tag = Tag::create(['name' => 'Priority support', 'slug' => 'priority-support', 'status' => 'active', 'color' => '#334455']);
            $matching->tags()->attach($tag->id);
            $field = CustomField::create(['key' => 'tier', 'label' => 'Tier', 'resource_type' => 'contact', 'field_type' => 'multi_select']);
            $matching->customFieldValues()->create(['resource_type' => 'contact', 'custom_field_id' => $field->id, 'value' => ['Gold', 'Pilot']]);
            DB::table('contact_segments')->insert([
                'name' => 'Legacy rule', 'public_uuid' => (string) Str::uuid(),
                'conditions' => json_encode(['field' => 'status', 'operator' => 'equals', 'value' => 'vip']),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $team = Team::create(['name' => 'Priority team', 'slug' => 'priority-team', 'status' => 'active']);

            return [$matching, $excluded, $tag, $team];
        });
        $conditions = ['operator' => 'and', 'rules' => [
            ['field' => 'country', 'operator' => 'equals', 'value' => 'AE'],
            ['operator' => 'or', 'rules' => [
                ['field' => 'tag', 'operator' => 'equals', 'value' => $tag->public_uuid],
                ['field' => 'custom_field', 'key' => 'tier', 'operator' => 'equals', 'value' => 'Gold'],
            ]],
        ]];
        $this->actingAs($admin, 'tenant')->post("{$base}/experience/segments", ['name' => 'Gulf priority', 'conditions' => $conditions])
            ->assertSessionHasNoErrors()->assertRedirect();
        $record = $this->inTenant($tenant, fn () => DB::table('contact_segments')->where('name', 'Gulf priority')->first());
        $this->assertSame(1, (int) $record->cached_count);
        $url = "{$base}/experience/segments/{$record->public_uuid}";
        $this->get($url)->assertInertia(fn (Assert $page) => $page->component('Tenant/Admin/Experience/SegmentShow')
            ->where('contacts.total', 1)->where('contacts.data.0.public_uuid', $matching->public_uuid));
        $csv = $this->get("{$url}/export")->assertOk()->streamedContent();
        $this->assertStringContainsString('match@example.test', $csv);
        $this->assertStringNotContainsString('Excluded contact', $csv);
        $this->put($url, ['name' => 'Gulf priority', 'conditions' => $conditions])->assertSessionHasNoErrors()->assertRedirect();

        $this->post("{$base}/automation/rules", [
            'name' => 'Prioritize members', 'trigger' => 'conversation.created', 'resource_type' => 'conversation',
            'priority' => 10, 'field' => 'customer.segment', 'operator' => 'equals',
            'condition_value' => $record->public_uuid, 'action_type' => 'set_priority', 'action_value' => 'urgent',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->post("{$base}/operations/rules", [
            'name' => 'Route members', 'resource_type' => 'conversation', 'priority' => 10,
            'field' => 'customer.segment', 'operator' => 'equals', 'value' => $record->public_uuid,
            'action_type' => 'assign_team', 'action_value' => $team->id,
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->inTenant($tenant, function () use ($matching, $excluded, $tag, $team): void {
            $channel = Channel::create(['type' => 'web_chat', 'name' => 'Segment chat', 'status' => 'active']);
            $matching->tags()->detach($tag->id);
            foreach ([$matching, $excluded] as $contact) {
                $thread = Conversation::create(['contact_id' => $contact->id, 'channel_id' => $channel->id, 'status' => 'open']);
                app(RoutingService::class)->route($thread);
                app(AutomationExecutionService::class)->dispatch('conversation.created', $thread);
                $this->assertSame($contact->is($matching) ? $team->id : null, $thread->fresh()->team_id);
                $this->assertSame($contact->is($matching) ? 'urgent' : 'normal', $thread->fresh()->priority);
            }
            $excluded->update(['status' => 'vip']);
            DB::table('contact_segments')->update(['cached_count' => 0]);
        });
        $this->artisan('customers:refresh-segments', ['--tenant' => [$tenant->id]])->assertSuccessful();
        $this->inTenant($tenant, function (): void {
            $this->assertEquals(2, DB::table('contact_segments')->where('name', 'Legacy rule')->value('cached_count'));
            $this->assertEquals(1, DB::table('contact_segments')->where('name', 'Gulf priority')->value('cached_count'));
        });
    }

    public function test_contact_lists_support_single_bulk_segment_and_csv_membership_changes(): void
    {
        [$tenant, $domain] = $this->createTenantWithDomain();
        $admin = $this->createTenantUser($tenant);
        $base = "http://{$domain}";
        [$first, $second, $segment] = $this->inTenant($tenant, function (): array {
            $first = Contact::create(['display_name' => 'First member', 'email' => 'first@example.test', 'status' => 'active']);
            $second = Contact::create(['display_name' => 'Second member', 'email' => 'second@example.test', 'status' => 'vip']);
            $segment = (string) Str::uuid();
            DB::table('contact_segments')->insert([
                'public_uuid' => $segment, 'name' => 'VIP members',
                'conditions' => json_encode(['field' => 'status', 'operator' => 'equals', 'value' => 'vip']),
                'created_at' => now(), 'updated_at' => now(),
            ]);

            return [$first, $second, $segment];
        });
        $this->actingAs($admin, 'tenant')->post("{$base}/experience/lists", ['name' => 'Members'])->assertSessionHasNoErrors()->assertRedirect();
        $list = $this->inTenant($tenant, fn () => DB::table('contact_lists')->where('name', 'Members')->value('public_uuid'));
        $url = "{$base}/experience/lists/{$list}";
        $contactUrl = "{$base}/customers/contacts/{$first->public_uuid}";
        $this->post("{$contactUrl}/lists", ['list' => $list, 'action' => 'add'])->assertRedirect();
        $this->get($contactUrl)->assertInertia(fn (Assert $page) => $page->where('contactLists.0.member', true));
        $this->post("{$contactUrl}/lists", ['list' => $list, 'action' => 'remove'])->assertRedirect();
        $this->post("{$base}/customers/contacts/bulk", ['ids' => [$first->public_uuid, $second->public_uuid], 'action' => 'add_list', 'value' => $list])->assertRedirect();
        $this->post("{$base}/customers/contacts/bulk", ['ids' => [$second->public_uuid], 'action' => 'remove_list', 'value' => $list])->assertRedirect();
        $this->get($url)->assertInertia(fn (Assert $page) => $page->where('contacts.total', 1));
        $this->post("{$url}/segment", ['segment' => $segment])->assertSessionHasNoErrors()->assertRedirect();
        $file = UploadedFile::fake()->createWithContent('members.csv', "display_name,email\nThird member,third@example.test\nSecond member,second@example.test\n");
        $this->post("{$url}/import", ['file' => $file])->assertSessionHasNoErrors()->assertRedirect();
        $this->get($url)->assertInertia(fn (Assert $page) => $page->component('Tenant/Admin/Experience/ListShow')->where('contacts.total', 3));
        $this->assertStringContainsString('third@example.test', $this->get("{$url}/export")->assertOk()->streamedContent());
        $this->inTenant($tenant, function (): void {
            $this->assertDatabaseHas('customer_imports', ['status' => 'completed', 'total_rows' => 2]);
            $this->assertDatabaseHas('activity_logs', ['event' => 'contact_list.import_completed']);
            File::delete(DB::table('customer_imports')->pluck('storage_path')->all());
        });
    }

    public function test_edited_forms_validate_submissions_create_tickets_and_keep_attachments_private(): void
    {
        [$tenant, $domain] = $this->createTenantWithDomain();
        $admin = $this->createTenantUser($tenant);
        $base = "http://{$domain}";
        [$team, $contact] = $this->inTenant($tenant, fn () => [
            Team::create(['name' => 'Form support', 'slug' => 'form-support', 'status' => 'active']),
            Contact::create(['display_name' => 'Original name', 'email' => 'person@example.test', 'status' => 'vip']),
        ]);
        $this->actingAs($admin, 'tenant')->post("{$base}/experience/forms", ['name' => 'Intake', 'slug' => 'intake'])->assertSessionHasNoErrors()->assertRedirect();
        $form = $this->inTenant($tenant, fn () => DB::table('support_forms')->where('slug', 'intake')->first());
        $url = "{$base}/experience/forms/{$form->public_uuid}";
        $this->get("{$url}/edit")->assertInertia(fn (Assert $page) => $page->where('fields.0.mapping', 'contact.email'));
        $fields = [
            ['key' => 'subject', 'label' => 'Inquiry', 'type' => 'text', 'required' => true, 'mapping' => 'ticket.subject', 'help_text' => 'Summarize your question.'],
            ['key' => 'reply_to', 'label' => 'Reply email', 'type' => 'email', 'required' => true, 'mapping' => 'contact.email'],
            ['key' => 'sender_name', 'label' => 'Name', 'type' => 'text', 'required' => true, 'mapping' => 'contact.display_name'],
            ['key' => 'severity', 'label' => 'Severity', 'type' => 'select', 'required' => true, 'options' => ['normal', 'urgent'], 'mapping' => 'ticket.priority'],
            ['key' => 'agreed', 'label' => 'Consent', 'type' => 'checkbox', 'required' => true],
            ['key' => 'occurred', 'label' => 'Date', 'type' => 'date', 'required' => false],
            ['key' => 'evidence', 'label' => 'Attachment', 'type' => 'file', 'required' => true],
        ];
        $settings = ['name' => 'Intake', 'active' => true, 'default_team_id' => $team->id, 'success_message' => 'We received the report.', 'fields' => $fields];
        $this->put($url, $settings)->assertSessionHasNoErrors()->assertRedirect();
        $public = "{$base}/forms/intake";
        $this->get($public)->assertInertia(fn (Assert $page) => $page->component('Tenant/Public/SupportForm')->has('fields', 7)
            ->where('fields.0.key', 'subject')->where('fields.0.help_text', 'Summarize your question.')->missing('fields.0.mapping'));
        $this->post($public, ['subject' => 'Example', 'severity' => 'other', 'agreed' => false, 'occurred' => 'yesterday'])
            ->assertSessionHasErrors(['reply_to', 'severity', 'agreed', 'occurred', 'evidence']);
        $this->post($public, [
            'subject' => 'Example request', 'reply_to' => 'PERSON@example.test', 'sender_name' => 'Updated name',
            'severity' => 'urgent', 'agreed' => true, 'occurred' => '2026-12-07',
            'evidence' => UploadedFile::fake()->createWithContent('report.txt', 'private contents'),
            'unconfigured' => 'ignore this',
        ])->assertSessionHasNoErrors()->assertSessionHas('status', 'We received the report.');
        $attachment = $this->inTenant($tenant, function () use ($contact, $team) {
            $this->assertDatabaseHas('contacts', ['id' => $contact->id, 'display_name' => 'Updated name', 'status' => 'vip']);
            $this->assertDatabaseHas('tickets', ['contact_id' => $contact->id, 'team_id' => $team->id, 'subject' => 'Example request', 'priority' => 'urgent', 'source' => 'form']);
            $this->assertSame(1, DB::table('support_form_submissions')->count());
            $this->assertArrayNotHasKey('unconfigured', json_decode(DB::table('support_form_submissions')->value('payload'), true));
            $this->assertDatabaseHas('activity_logs', ['event' => 'support_form.submitted']);

            return DB::table('support_form_attachments')->first();
        });
        try {
            $this->get("{$url}/submissions")->assertInertia(fn (Assert $page) => $page->component('Tenant/Admin/Experience/FormSubmissions')
                ->where('submissions.total', 1)->where('submissions.data.0.payload.evidence.file', $attachment->public_uuid));
            $download = "{$url}/attachments/{$attachment->public_uuid}";
            $this->get($download)->assertDownload('report.txt');
            $this->put($url, array_replace($settings, ['active' => false]))->assertSessionHasNoErrors()->assertRedirect();
            $this->get($public)->assertNotFound();
            $this->post($public)->assertNotFound();
            $this->app['auth']->guard('tenant')->forgetUser();
            $this->flushSession();
            $this->get($download)->assertRedirect();
        } finally {
            File::delete($attachment->storage_path);
        }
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
