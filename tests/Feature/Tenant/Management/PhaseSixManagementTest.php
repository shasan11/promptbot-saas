<?php

namespace Tests\Feature\Tenant\Management;

use App\Models\Channel\Channel;
use App\Models\Customer\Contact;
use App\Models\Inbox\Conversation;
use App\Models\Operations\SupportQueue;
use App\Models\Quality\QaReview;
use App\Models\Quality\QaScorecard;
use App\Models\Sla\SlaPolicy;
use App\Models\User;
use App\Services\Knowledge\Crawler\UrlSafetyGuard;
use App\Services\Operations\RoutingService;
use App\Services\Sla\SlaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

class PhaseSixManagementTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    protected function tearDown(): void
    {
        $this->cleanUpTenants();
        parent::tearDown();
    }

    public function test_operations_updates_pauses_and_guards_open_work_and_existing_sla_targets(): void
    {
        [$tenant, $domain] = $this->createTenantWithDomain();
        [$admin, $viewer] = $this->users($tenant);
        $base = "http://{$domain}/operations";
        $queue = ['name' => 'Intake', 'priority' => 1, 'assignment_method' => 'manual'];
        $policy = [
            'name' => 'Intake SLA', 'priority' => 1, 'calendar_mode' => '24_7', 'approaching_percentage' => 80,
            'targets' => ['normal' => ['first_response' => 15, 'resolution' => 60]], 'pause_statuses' => ['pending'],
        ];
        $this->actingAs($viewer, 'tenant')->post("{$base}/queues", $queue)->assertForbidden();
        $this->actingAs($admin, 'tenant')->post("{$base}/queues", $queue)->assertSessionHasNoErrors()->assertRedirect();
        $this->post("{$base}/queues", array_replace($queue, ['name' => 'Backup', 'priority' => 20]))->assertSessionHasNoErrors()->assertRedirect();
        $this->post("{$base}/sla", $policy)->assertSessionHasNoErrors()->assertRedirect();
        $this->post("{$base}/sla", array_replace($policy, ['name' => 'Backup SLA', 'priority' => 20]))->assertSessionHasNoErrors()->assertRedirect();
        [$source, $target, $sla, $otherSla, $conversation, $instance] = $this->inTenant($tenant, function (): array {
            $conversation = $this->conversation();
            app(RoutingService::class)->route($conversation);
            $sla = SlaPolicy::where('name', 'Intake SLA')->sole();
            $instance = app(SlaService::class)->start($conversation);
            $source = SupportQueue::where('name', 'Intake')->sole();
            $this->assertSame($source->id, $conversation->fresh()->support_queue_id);

            return [$source, SupportQueue::where('name', 'Backup')->sole(), $sla, SlaPolicy::where('name', 'Backup SLA')->sole(), $conversation, $instance];
        });
        $queueUrl = "{$base}/queues/{$source->public_uuid}";
        $slaUrl = "{$base}/sla/{$sla->public_uuid}";
        $this->put($queueUrl, array_replace($queue, ['name' => 'Updated intake']))->assertSessionHasNoErrors()->assertRedirect();
        $this->put($slaUrl, array_replace($policy, [
            'name' => 'Updated SLA', 'approaching_percentage' => 50, 'pause_statuses' => [],
            'targets' => ['normal' => ['first_response' => 5, 'resolution' => 20]],
        ]))->assertSessionHasNoErrors()->assertRedirect();
        $this->delete($queueUrl)->assertSessionHasErrors('resource');
        $this->delete($slaUrl)->assertSessionHasErrors('resource');
        $this->inTenant($tenant, function () use ($conversation, $instance): void {
            $again = app(SlaService::class)->start($conversation);
            $this->assertTrue($again->resolution_due_at->eq($instance->resolution_due_at));
            $this->assertSame(['pending'], $again->policy_settings['pause_statuses']);
            $new = app(SlaService::class)->start($this->conversation());
            $this->assertEqualsWithDelta(20, $new->started_at->diffInMinutes($new->resolution_due_at), 0.1);
        });
        $this->put("{$queueUrl}/toggle", ['active' => false])->assertSessionHasNoErrors()->assertRedirect();
        $this->put("{$slaUrl}/toggle", ['active' => false])->assertSessionHasNoErrors()->assertRedirect();
        $this->put("{$queueUrl}/reassign", ['destination' => $target->public_uuid])->assertSessionHasNoErrors()->assertRedirect();
        $this->put("{$slaUrl}/reassign", ['destination' => $otherSla->public_uuid])->assertSessionHasNoErrors()->assertRedirect();
        $this->delete($queueUrl)->assertSessionHasNoErrors()->assertRedirect();
        $this->delete($slaUrl)->assertSessionHasNoErrors()->assertRedirect();

        $rule = ['name' => 'Routing', 'resource_type' => 'conversation', 'priority' => 30, 'field' => 'resource.priority', 'operator' => 'equals', 'value' => 'normal', 'action_type' => 'set_priority', 'action_value' => 'high'];
        $escalation = ['name' => 'Escalate', 'sla_state' => 'breached', 'action_type' => 'set_priority', 'action_value' => 'urgent', 'cooldown_minutes' => 60];
        foreach (['rules' => ['assignment_rules', $rule], 'escalations' => ['escalation_policies', $escalation]] as $path => [$table, $data]) {
            $this->post("{$base}/{$path}", $data)->assertSessionHasNoErrors()->assertRedirect();
            $uuid = $this->inTenant($tenant, fn () => DB::table($table)->where('name', $data['name'])->value('public_uuid'));
            $this->put("{$base}/{$path}/{$uuid}", array_replace($data, ['name' => 'Edited']))->assertSessionHasNoErrors()->assertRedirect();
            $this->put("{$base}/{$path}/{$uuid}/toggle")->assertSessionHasNoErrors()->assertRedirect();
            $this->delete("{$base}/{$path}/{$uuid}")->assertSessionHasNoErrors()->assertRedirect();
        }
        $this->inTenant($tenant, function () use ($conversation, $instance, $target, $otherSla): void {
            $this->assertSame($target->id, $conversation->fresh()->support_queue_id);
            $this->assertSame($otherSla->id, $instance->fresh()->sla_policy_id);
            $this->assertDatabaseHas('activity_logs', ['event' => 'queue.updated']);
            $this->assertDatabaseHas('activity_logs', ['event' => 'sla.policy.deleted']);
        });
    }

    public function test_experience_module_management_preserves_submissions_until_confirmed(): void
    {
        [$tenant, $domain] = $this->createTenantWithDomain();
        [$admin, $viewer] = $this->users($tenant);
        $base = "http://{$domain}";
        $this->actingAs($viewer, 'tenant')->post("{$base}/experience/lists", ['name' => 'List'])->assertForbidden();
        $this->actingAs($admin, 'tenant');
        $items = [
            'segments' => ['contact_segments', ['name' => 'Segment', 'field' => 'status', 'operator' => 'equals', 'value' => 'active']],
            'lists' => ['contact_lists', ['name' => 'List']],
            'csat' => ['csat_surveys', ['name' => 'Survey', 'question' => 'How was support?', 'resource_type' => 'conversation', 'scale' => 5]],
        ];
        foreach ($items as $path => [$table, $data]) {
            $this->post("{$base}/experience/{$path}", $data)->assertSessionHasNoErrors()->assertRedirect();
            $uuid = $this->inTenant($tenant, fn () => DB::table($table)->sole()->public_uuid);
            $url = "{$base}/experience/{$path}/{$uuid}";
            $this->put($url, array_replace($data, ['name' => 'Edited']))->assertSessionHasNoErrors()->assertRedirect();
            $this->put("{$url}/toggle", ['active' => false])->assertSessionHasNoErrors()->assertRedirect();
            $this->inTenant($tenant, fn () => $this->assertDatabaseHas($table, ['public_uuid' => $uuid, 'name' => 'Edited', 'active' => false]));
            $this->delete($url)->assertSessionHasNoErrors()->assertRedirect();
            $this->inTenant($tenant, fn () => $this->assertDatabaseMissing($table, ['public_uuid' => $uuid]));
        }
        $this->post("{$base}/experience/forms", ['name' => 'Test form', 'slug' => 'test-form'])->assertSessionHasNoErrors()->assertRedirect();
        $this->post("{$base}/forms/test-form", ['email' => 'contact@example.test', 'subject' => 'Question', 'message' => 'Help requested'])->assertSessionHasNoErrors()->assertRedirect();
        $uuid = $this->inTenant($tenant, fn () => DB::table('support_forms')->sole()->public_uuid);
        $url = "{$base}/experience/forms/{$uuid}";
        $this->delete($url)->assertSessionHas('status', 'Form paused. Confirm permanent deletion to remove its submissions.');
        $this->inTenant($tenant, function () use ($uuid): void {
            $this->assertDatabaseHas('support_forms', ['public_uuid' => $uuid, 'active' => false]);
            $this->assertDatabaseCount('support_form_submissions', 1);
        });
        $this->put("{$url}/toggle", ['active' => true])->assertSessionHasNoErrors()->assertRedirect();
        $this->delete($url, ['confirm_submissions' => true])->assertSessionHasNoErrors()->assertRedirect();
        $this->inTenant($tenant, function (): void {
            $this->assertDatabaseCount('support_form_submissions', 0);
            $this->assertDatabaseHas('activity_logs', ['event' => 'support_form.deleted']);
            $this->assertDatabaseHas('activity_logs', ['event' => 'contact_list.updated']);
        });
    }

    public function test_quality_versions_scorecards_and_manages_reviews_and_coaching(): void
    {
        [$tenant, $domain] = $this->createTenantWithDomain();
        [$admin, $viewer] = $this->users($tenant);
        $base = "http://{$domain}/quality";
        $data = ['name' => 'Quality', 'criteria' => "Accuracy\nEmpathy", 'passing_score' => 80];
        $this->actingAs($viewer, 'tenant')->post("{$base}/scorecards", $data)->assertForbidden();
        $this->actingAs($admin, 'tenant')->post("{$base}/scorecards", $data)->assertSessionHasNoErrors()->assertRedirect();
        [$scorecard, $conversation] = $this->inTenant($tenant, fn () => [QaScorecard::sole(), $this->conversation()]);
        $review = ['qa_scorecard_id' => $scorecard->id, 'resource_type' => 'conversation', 'resource_id' => $conversation->public_uuid, 'agent_id' => $viewer->id, 'total_score' => 75];
        $this->post("{$base}/reviews", $review)->assertSessionHasNoErrors()->assertRedirect();
        $this->put("{$base}/scorecards/{$scorecard->public_uuid}", array_replace($data, ['criteria' => 'New criterion']))->assertSessionHasNoErrors()->assertRedirect();
        [$updated, $record] = $this->inTenant($tenant, function () use ($scorecard): array {
            $review = QaReview::sole();
            $this->assertSame($scorecard->id, $review->qa_scorecard_id);
            $this->assertSame('Accuracy', $scorecard->fresh()->criteria[0]['name']);

            return [QaScorecard::current()->sole(), $review];
        });
        $this->assertSame(2, $updated->version);
        $this->put("{$base}/scorecards/{$updated->public_uuid}/toggle", ['active' => false])->assertSessionHasNoErrors()->assertRedirect();
        $this->delete("{$base}/scorecards/{$updated->public_uuid}")->assertSessionHasNoErrors()->assertRedirect();
        $this->put("{$base}/reviews/{$record->public_uuid}", array_replace($review, ['total_score' => 88]))->assertSessionHasNoErrors()->assertRedirect();
        $this->post("{$base}/reviews/{$record->public_uuid}/coaching", ['title' => 'Follow up', 'action_items' => ['Review the checklist']])->assertSessionHasNoErrors()->assertRedirect();
        $session = $this->inTenant($tenant, fn () => DB::table('coaching_sessions')->sole());
        $this->assertSame($viewer->id, $session->agent_id);
        $this->assertSame($record->id, $session->qa_review_id);
        $this->put("{$base}/coaching/{$session->public_uuid}/complete")->assertSessionHasNoErrors()->assertRedirect();
        $this->get($base)->assertOk();
        $this->delete("{$base}/reviews/{$record->public_uuid}")->assertSessionHasNoErrors()->assertRedirect();
        $this->inTenant($tenant, function (): void {
            $this->assertNotNull(DB::table('coaching_sessions')->value('completed_at'));
            $this->assertDatabaseHas('activity_logs', ['event' => 'qa.review_updated']);
            $this->assertDatabaseHas('activity_logs', ['event' => 'qa.scorecard_updated']);
        });
    }

    public function test_webhook_management_rotates_once_and_uses_guarded_delivery_for_tests(): void
    {
        [$tenant, $domain] = $this->createTenantWithDomain();
        [$admin, $viewer] = $this->users($tenant);
        $base = "http://{$domain}/developer/webhooks";
        $data = ['name' => 'Delivery', 'url' => 'https://hooks.example.test/endpoint', 'events' => ['ticket.created']];
        $this->actingAs($viewer, 'tenant')->post($base, $data)->assertForbidden();
        $this->actingAs($admin, 'tenant')->post($base, $data)->assertSessionHas('webhook_secret');
        $hook = $this->inTenant($tenant, fn () => DB::table('outbound_webhooks')->sole());
        $url = "{$base}/{$hook->public_uuid}";
        $data['events'] = ['csat.received'];
        $this->put($url, $data)->assertSessionHasNoErrors()->assertRedirect();
        $this->put("{$url}/rotate")->assertSessionHas('webhook_secret');
        $new = $this->inTenant($tenant, fn () => Crypt::decryptString(DB::table('outbound_webhooks')->value('secret_encrypted')));
        $this->assertNotSame(Crypt::decryptString($hook->secret_encrypted), $new);
        $this->put("{$url}/toggle", ['active' => false])->assertSessionHasNoErrors()->assertRedirect();
        $this->post("{$url}/test")->assertSessionHasErrors('resource');
        $this->put("{$url}/toggle", ['active' => true])->assertSessionHasNoErrors()->assertRedirect();
        $this->post("{$url}/test")->assertSessionHasNoErrors()->assertRedirect();
        $this->partialMock(UrlSafetyGuard::class)->shouldReceive('publicAddresses')->once()->with($data['url'])->andReturn(['93.184.215.14']);
        Http::fake([$data['url'] => Http::response('', 204)]);
        $this->artisan('webhooks:deliver', ['--tenant' => [$tenant->id]])->assertSuccessful();
        Http::assertSent(fn ($request) => $request->hasHeader('X-PromptBot-Event', 'webhook.test')
            && $request->hasHeader('X-PromptBot-Signature', 'sha256='.hash_hmac('sha256', $request->body(), $new)));
        $this->app->forgetInstance(UrlSafetyGuard::class);
        $this->put($url, array_replace($data, ['url' => 'https://127.0.0.1/endpoint']))->assertSessionHasNoErrors()->assertRedirect();
        $this->post("{$url}/test")->assertSessionHasNoErrors()->assertRedirect();
        $this->artisan('webhooks:deliver', ['--tenant' => [$tenant->id]])->assertSuccessful();
        Http::assertSentCount(1);
        $this->inTenant($tenant, function (): void {
            $this->assertDatabaseHas('outbound_webhook_deliveries', ['event' => 'webhook.test', 'status' => 'failed']);
            $this->assertDatabaseHas('activity_logs', ['event' => 'webhook.secret_rotated']);
        });
        $this->delete($url)->assertSessionHasNoErrors()->assertRedirect();
    }

    public function test_automation_rule_management_accepts_grouped_conditions_and_multiple_actions(): void
    {
        [$tenant, $domain] = $this->createTenantWithDomain();
        [$admin, $viewer] = $this->users($tenant);
        $base = "http://{$domain}/automation/rules";
        $data = ['name' => 'Prioritize', 'resource_type' => 'ticket', 'trigger' => 'ticket.created', 'priority' => 10,
            'field' => 'resource.priority', 'operator' => 'equals', 'condition_value' => 'normal', 'action_type' => 'set_priority', 'action_value' => 'urgent'];
        $this->actingAs($viewer, 'tenant')->post($base, $data)->assertForbidden();
        $this->actingAs($admin, 'tenant')->post($base, $data)->assertSessionHasNoErrors()->assertRedirect();
        $uuid = $this->inTenant($tenant, fn () => DB::table('automation_rules')->where('name', 'Prioritize')->value('public_uuid'));
        $this->put("{$base}/{$uuid}", array_replace($data, ['name' => 'Updated',
            'conditions' => ['operator' => 'or', 'rules' => [
                ['field' => 'resource.status', 'operator' => 'equals', 'value' => 'new'],
                ['field' => 'resource.priority', 'operator' => 'equals', 'value' => 'normal'],
            ]],
            'actions' => [['type' => 'set_priority', 'value' => 'high'], ['type' => 'assign_user', 'value' => $viewer->id]],
        ]))->assertSessionHasNoErrors()->assertRedirect();
        $this->put("{$base}/{$uuid}/toggle", ['active' => false])->assertSessionHasNoErrors()->assertRedirect();
        $this->inTenant($tenant, function () use ($uuid): void {
            $record = DB::table('automation_rules')->where('public_uuid', $uuid)->sole();
            $this->assertCount(2, json_decode($record->actions, true));
            $this->assertFalse((bool) $record->active);
            $this->assertDatabaseHas('activity_logs', ['event' => 'automation.rule_updated']);
        });
        $this->delete("{$base}/{$uuid}")->assertSessionHasNoErrors()->assertRedirect();
        $this->inTenant($tenant, fn () => $this->assertDatabaseMissing('automation_rules', ['public_uuid' => $uuid]));
    }

    private function users($tenant): array
    {
        return [
            $this->createTenantUser($tenant, [], 'Tenant Administrator'),
            $this->createTenantUser($tenant, [], null),
        ];
    }

    private function conversation(): Conversation
    {
        $channel = Channel::firstOrCreate(['type' => 'web_chat', 'name' => 'Management chat'], ['status' => 'active']);
        $contact = Contact::create(['display_name' => 'Contact']);

        return Conversation::create(['channel_id' => $channel->id, 'contact_id' => $contact->id, 'status' => 'open', 'priority' => 'normal']);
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
