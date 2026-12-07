<?php

namespace Tests\Feature\Tenant\Management;

use App\Mail\SavedReportMail;
use App\Models\Channel\Channel;
use App\Models\Customer\Contact;
use App\Models\Inbox\Conversation;
use App\Models\Operations\AgentPresence;
use App\Models\Operations\AssignmentRule;
use App\Models\Operations\SupportQueue;
use App\Models\Reporting\SavedReport;
use App\Models\Team;
use App\Models\Workforce\Shift;
use App\Services\Operations\RoutingService;
use App\Services\Tenant\TenantSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

class PhaseSixWorkforceReportingTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    protected function tearDown(): void
    {
        $this->cleanUpTenants();
        parent::tearDown();
    }

    public function test_workforce_schedule_controls_routing_and_notifies_reviewed_requesters(): void
    {
        [$tenant, $domain] = $this->createTenantWithDomain();
        $admin = $this->createTenantUser($tenant, [], 'Tenant Administrator');
        [$onLeave, $onShift, $offShift] = $this->createTenantUsers($tenant, [['role' => null], ['role' => null], ['role' => null]]);
        $this->travelTo(Carbon::parse('2026-12-07 13:30:00', 'UTC'));
        $base = "http://{$domain}/workforce";
        $team = $this->inTenant($tenant, function () use ($onLeave, $onShift, $offShift): Team {
            $onLeave->givePermissionTo('workforce.view');
            $team = Team::create(['name' => 'Support', 'slug' => 'shift-support', 'status' => 'active']);
            foreach ([$onLeave, $onShift, $offShift] as $agent) {
                $team->members()->attach($agent->id);
                AgentPresence::create(['user_id' => $agent->id, 'status' => 'online']);
            }
            SupportQueue::create(['name' => 'Rotation', 'team_id' => $team->id, 'priority' => 1, 'assignment_method' => 'round_robin']);

            return $team;
        });
        $this->actingAs($onLeave, 'tenant')->put("{$base}/routing", ['only_assign_on_shift' => true])->assertForbidden();
        $this->post("{$base}/time-off", ['starts_on' => '2026-12-08', 'ends_on' => '2026-12-08', 'type' => 'vacation'])->assertSessionHasNoErrors()->assertRedirect();
        $leave = $this->inTenant($tenant, fn () => DB::table('time_off_requests')->sole());
        $this->put("{$base}/time-off/{$leave->public_uuid}/approve")->assertForbidden();

        $this->actingAs($admin, 'tenant');
        foreach ([$onLeave, $onShift] as $agent) {
            $this->post("{$base}/shifts", ['user_id' => $agent->id, 'timezone' => 'Pacific/Auckland', 'starts_at' => '2026-12-08T01:00', 'ends_at' => '2026-12-08T05:00'])
                ->assertSessionHasNoErrors()->assertRedirect();
        }
        $leaveShift = $this->inTenant($tenant, fn () => Shift::where('user_id', $onLeave->id)->sole());
        $this->assertSame('2026-12-07 12:00:00', $leaveShift->starts_at);
        $this->put("{$base}/time-off/{$leave->public_uuid}/approve", ['cancel_overlapping_shifts' => false])->assertSessionHasNoErrors()->assertRedirect();
        $this->get($base)->assertInertia(fn (Assert $page) => $page->component('Tenant/Admin/Workforce/Index')->where('timeOff.0.status', 'approved'));
        $this->inTenant($tenant, function () use ($onLeave, $leaveShift, $admin): void {
            $conversation = $this->conversation();
            app(RoutingService::class)->route($conversation);
            $this->assertSame($onLeave->id, $conversation->fresh()->assignee_id);
            $this->assertDatabaseHas('time_off_requests', ['status' => 'approved', 'reviewed_by' => $admin->id]);
            $this->assertDatabaseHas('notifications', ['notifiable_id' => $onLeave->id, 'type' => 'time_off_reviewed']);
            $this->assertSame('scheduled', $leaveShift->fresh()->status);
        });
        $this->put("{$base}/routing", ['only_assign_on_shift' => true])->assertSessionHasNoErrors()->assertRedirect();
        $this->inTenant($tenant, function () use ($onShift, $offShift, $team): void {
            $conversation = $this->conversation();
            app(RoutingService::class)->route($conversation);
            $this->assertSame($onShift->id, $conversation->fresh()->assignee_id);
            AssignmentRule::create(['name' => 'Direct assignment', 'resource_type' => 'conversation', 'priority' => 1,
                'actions' => [['type' => 'assign_user', 'user_id' => $offShift->id]], 'conditions' => []]);
            $direct = $this->conversation(['team_id' => $team->id]);
            app(RoutingService::class)->route($direct);
            $this->assertNull($direct->fresh()->assignee_id);
        });

        $shift = $this->inTenant($tenant, fn () => Shift::where('user_id', $onShift->id)->sole());
        $this->put("{$base}/shifts/{$shift->public_uuid}", ['user_id' => $onShift->id, 'timezone' => 'Pacific/Auckland',
            'starts_at' => '2026-12-08T01:30', 'ends_at' => '2026-12-08T06:00'])->assertSessionHasNoErrors()->assertRedirect();
        $this->post("{$base}/shifts/copy-week", ['week_start' => '2026-12-07'])->assertSessionHas('status', '2 shifts copied to the following week.');
        $this->post("{$base}/shifts/copy-week", ['week_start' => '2026-12-07'])->assertSessionHas('status', '0 shifts copied to the following week.');
        $this->delete("{$base}/shifts/{$shift->public_uuid}")->assertSessionHasNoErrors()->assertRedirect();
        $this->actingAs($onLeave, 'tenant')->post("{$base}/time-off", ['starts_on' => '2026-12-15', 'ends_on' => '2026-12-15', 'type' => 'vacation'])->assertSessionHasNoErrors();
        $future = $this->inTenant($tenant, fn () => DB::table('time_off_requests')->where('starts_on', '2026-12-15')->sole());
        $this->actingAs($admin, 'tenant')->put("{$base}/time-off/{$future->public_uuid}/approve", ['cancel_overlapping_shifts' => true])->assertSessionHasNoErrors();
        $this->actingAs($onLeave, 'tenant')->post("{$base}/time-off", ['starts_on' => '2026-12-16', 'ends_on' => '2026-12-16', 'type' => 'personal'])->assertSessionHasNoErrors();
        $toReject = $this->inTenant($tenant, fn () => DB::table('time_off_requests')->where('starts_on', '2026-12-16')->sole());
        $this->actingAs($admin, 'tenant')->put("{$base}/time-off/{$toReject->public_uuid}/reject")->assertSessionHasNoErrors();
        $this->inTenant($tenant, function () use ($onLeave, $shift): void {
            $this->assertDatabaseHas('workforce_shifts', ['id' => $shift->id, 'status' => 'canceled']);
            $this->assertDatabaseHas('workforce_shifts', ['user_id' => $onLeave->id, 'starts_at' => '2026-12-14 12:00:00', 'status' => 'canceled']);
            $this->assertDatabaseHas('time_off_requests', ['starts_on' => '2026-12-16', 'status' => 'rejected']);
            $this->assertDatabaseCount('notifications', 3);
            $this->assertDatabaseHas('activity_logs', ['event' => 'workforce.shift_updated']);
            $this->assertDatabaseHas('activity_logs', ['event' => 'workforce.time_off_approved']);
        });
    }

    public function test_saved_reports_store_the_view_and_email_csv_once_per_due_period(): void
    {
        [$tenant, $domain] = $this->createTenantWithDomain();
        $admin = $this->createTenantUser($tenant, [], 'Tenant Administrator');
        $viewer = $this->createTenantUser($tenant, [], null);
        $this->travelTo(Carbon::parse('2026-12-07 03:45:00', 'UTC'));
        $this->inTenant($tenant, function () use ($viewer): void {
            $viewer->givePermissionTo('reports.view');
            app(TenantSettingsService::class)->set('localization.default_timezone', 'Asia/Dubai');
            $conversation = $this->conversation(['priority' => 'urgent']);
            $conversation->forceFill(['created_at' => '2026-12-07 03:00:00'])->save();
        });
        Mail::fake();
        $base = "http://{$domain}/reports";
        $data = ['name' => 'Morning support', 'filters' => ['from' => '2026-12-07', 'to' => '2026-12-07'],
            'columns' => ['status', 'priority'], 'schedule' => 'daily', 'recipients' => ['ops@example.test', 'second@example.test']];
        $this->actingAs($viewer, 'tenant')->post("{$base}/saved", $data)->assertForbidden();
        $this->actingAs($admin, 'tenant')->post("{$base}/saved", $data)->assertSessionHasNoErrors()->assertRedirect();
        $this->post("{$base}/saved", array_replace($data, ['name' => 'Weekly support', 'schedule' => 'weekly', 'recipients' => ['weekly@example.test']]))
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->get($base)->assertInertia(fn (Assert $page) => $page->has('savedReports', 2)->where('reportTimezone', 'Asia/Dubai'));
        $this->artisan('reports:send-saved', ['--tenant' => [$tenant->id]])->assertSuccessful();
        Mail::assertNothingSent();
        $this->travelTo(Carbon::parse('2026-12-07 04:15:00', 'UTC'));
        $this->artisan('reports:send-saved', ['--tenant' => [$tenant->id]])->assertSuccessful();
        $this->artisan('reports:send-saved', ['--tenant' => [$tenant->id]])->assertSuccessful();
        Mail::assertSentCount(3);
        Mail::assertSent(SavedReportMail::class, fn ($mail) => $mail->hasTo('ops@example.test')
            && $mail->filename === 'morning-support-2026-12-07.csv' && $mail->csv === "Status,Priority\nopen,urgent\n");
        $this->travelTo(Carbon::parse('2026-12-08 04:15:00', 'UTC'));
        $this->artisan('reports:send-saved', ['--tenant' => [$tenant->id]])->assertSuccessful();
        Mail::assertSentCount(5);
        $report = $this->inTenant($tenant, fn () => SavedReport::where('name', 'Morning support')->sole());
        $this->put("{$base}/saved/{$report->public_uuid}", array_replace($data, ['schedule' => null]))->assertSessionHasNoErrors();
        $this->delete("{$base}/saved/{$report->public_uuid}")->assertSessionHasNoErrors()->assertRedirect();
        $this->inTenant($tenant, function (): void {
            $this->assertDatabaseHas('activity_logs', ['event' => 'saved_report.sent']);
            $this->assertDatabaseHas('activity_logs', ['event' => 'saved_report.updated']);
            $this->assertDatabaseHas('activity_logs', ['event' => 'saved_report.deleted']);
        });
    }

    private function conversation(array $attributes = []): Conversation
    {
        $channel = Channel::firstOrCreate(['type' => 'web_chat', 'name' => 'Support channel'], ['status' => 'active']);
        $contact = Contact::create(['display_name' => 'Contact']);

        return Conversation::create($attributes + ['channel_id' => $channel->id, 'contact_id' => $contact->id, 'status' => 'open', 'priority' => 'normal']);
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
