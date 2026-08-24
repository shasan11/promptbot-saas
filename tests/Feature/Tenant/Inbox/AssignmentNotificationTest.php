<?php

namespace Tests\Feature\Tenant\Inbox;

use App\Models\Channel\Channel;
use App\Models\Customer\Contact;
use App\Models\Inbox\Conversation;
use App\Models\NotificationPreference;
use App\Models\User;
use App\Notifications\Tenant\ConversationAssigned;
use App\Services\Inbox\ConversationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

/**
 * Telling a teammate that a conversation is now theirs.
 *
 * The `notifications` table, the `notification_preferences` table, the
 * settings screen and the bell menu all shipped already — but nothing ever
 * sent an assignment notification, and nothing ever *read* a preference. Every
 * checkbox on the notification settings screen was decorative.
 */
class AssignmentNotificationTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    protected function tearDown(): void
    {
        $this->cleanUpTenants();
        parent::tearDown();
    }

    private function makeConversation(): Conversation
    {
        $contact = Contact::create([
            'first_name' => 'Test', 'last_name' => 'Visitor', 'display_name' => 'Test Visitor',
            'email' => 'visitor+'.Str::random(6).'@example.test', 'status' => 'active', 'source' => 'web_chat',
        ]);

        $channel = Channel::create(['type' => 'web_chat', 'name' => 'Web Chat', 'status' => 'active']);

        return Conversation::create([
            'contact_id' => $contact->id, 'channel_id' => $channel->id, 'status' => 'open',
            'subject' => 'Refund question', 'first_message_at' => now(), 'last_message_at' => now(),
        ]);
    }

    public function test_assigning_to_a_teammate_notifies_them_in_app_and_by_email(): void
    {
        [$tenant] = $this->createTenantWithDomain();
        $actor = $this->createTenantUser($tenant, ['name' => 'Dana Agent']);
        $assignee = $this->createTenantUser($tenant, ['name' => 'Sam Support']);

        tenancy()->initialize($tenant);
        Notification::fake();

        $conversation = $this->makeConversation();
        app(ConversationService::class)->assign($conversation, $assignee->id, null, $actor);

        Notification::assertSentTo($assignee, ConversationAssigned::class, function (ConversationAssigned $notification) use ($assignee) {
            // Both channels by default: being handed work is the one event
            // where missing it costs a customer a wait.
            $channels = $notification->via($assignee);
            $this->assertContains('database', $channels);
            $this->assertContains('mail', $channels);

            $payload = $notification->toDatabase($assignee);
            $this->assertSame('assignment', $payload['event']);
            $this->assertStringContainsString('Dana Agent', $payload['message']);
            $this->assertStringContainsString('Refund question', $payload['message']);
            // A notification with nowhere to go is useless — both the bell and
            // a desktop alert click through to this.
            $this->assertNotEmpty($payload['url']);

            return true;
        });

        tenancy()->end();
    }

    /**
     * Picking a conversation up yourself is the most common action in an
     * inbox. Emailing yourself about it would train people to ignore the
     * whole channel.
     */
    public function test_self_assignment_and_unchanged_assignment_notify_nobody(): void
    {
        [$tenant] = $this->createTenantWithDomain();
        $actor = $this->createTenantUser($tenant, ['name' => 'Dana Agent']);
        $other = $this->createTenantUser($tenant, ['name' => 'Sam Support']);

        tenancy()->initialize($tenant);
        Notification::fake();

        $service = app(ConversationService::class);

        // Assigning to yourself.
        $mine = $this->makeConversation();
        $service->assign($mine, $actor->id, null, $actor);

        // Re-saving an assignment that did not change owner.
        $unchanged = $this->makeConversation();
        $unchanged->forceFill(['assignee_id' => $other->id])->save();
        $service->assign($unchanged->fresh(), $other->id, null, $actor);

        // Unassigning — there is nobody to tell.
        $cleared = $this->makeConversation();
        $cleared->forceFill(['assignee_id' => $other->id])->save();
        $service->assign($cleared->fresh(), null, null, $actor);

        Notification::assertNothingSent();

        // Changing only the team still notifies nobody, but must not lose the
        // assignment itself.
        $this->assertNull($cleared->fresh()->assignee_id);

        tenancy()->end();
    }

    /** A teammate who switched the channel off must not receive it there. */
    public function test_preferences_decide_which_channels_are_used(): void
    {
        [$tenant] = $this->createTenantWithDomain();
        $assignee = $this->createTenantUser($tenant, ['name' => 'Sam Support']);

        tenancy()->initialize($tenant);

        DB::table('notification_preferences')->insert([
            'user_id' => $assignee->id, 'event' => 'assignment',
            'in_app' => true, 'email' => false, 'browser' => false,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $channels = NotificationPreference::channelsFor($assignee->id, 'assignment');

        $this->assertSame(['database'], $channels, 'Email was sent despite the preference being off.');

        // Turning everything off means the notification is not sent at all.
        DB::table('notification_preferences')->where('user_id', $assignee->id)->update(['in_app' => false]);
        $this->assertSame([], NotificationPreference::channelsFor($assignee->id, 'assignment'));

        tenancy()->end();
    }

    /**
     * A desktop alert is a rendering of the in-app record, so it cannot be
     * delivered without one. Allowing browser-without-in_app would leave a
     * user with alerts switched on and nothing arriving.
     */
    public function test_enabling_desktop_alerts_implies_the_in_app_record(): void
    {
        [$tenant] = $this->createTenantWithDomain();
        $user = $this->createTenantUser($tenant, ['name' => 'Sam Support']);

        tenancy()->initialize($tenant);

        DB::table('notification_preferences')->insert([
            'user_id' => $user->id, 'event' => 'assignment',
            'in_app' => false, 'email' => false, 'browser' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $resolved = NotificationPreference::resolve($user->id, 'assignment');

        $this->assertTrue($resolved['in_app'], 'Desktop alerts were enabled with no in-app record to render.');
        $this->assertContains('database', NotificationPreference::channelsFor($user->id, 'assignment'));

        tenancy()->end();
    }

    /**
     * The poller drives desktop alerts, so it must filter server-side. A
     * client cannot be trusted to withhold something the user asked not to see.
     */
    public function test_the_feed_returns_only_events_with_desktop_alerts_enabled(): void
    {
        [$tenant, $domain] = $this->createTenantWithDomain();
        $actor = $this->createTenantUser($tenant, ['name' => 'Dana Agent']);
        $assignee = $this->createTenantUser($tenant, ['name' => 'Sam Support'], 'Tenant Administrator');

        tenancy()->initialize($tenant);
        $conversation = $this->makeConversation();
        $assignee->notify(new ConversationAssigned($conversation, 'Dana Agent'));
        $this->assertSame(1, DB::table('notifications')->count());
        tenancy()->end();

        // Defaults give assignment a desktop alert.
        $this->actingAs($assignee, 'tenant')
            ->getJson("http://{$domain}/notifications/feed")
            ->assertOk()
            ->assertJsonPath('unread_count', 1)
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.title', 'A conversation was assigned to you');

        // Switching the desktop channel off removes it from the feed, while
        // the in-app record — and the unread badge — remain.
        tenancy()->initialize($tenant);
        DB::table('notification_preferences')->updateOrInsert(
            ['user_id' => $assignee->id, 'event' => 'assignment'],
            ['in_app' => true, 'email' => false, 'browser' => false, 'created_at' => now(), 'updated_at' => now()],
        );
        tenancy()->end();

        $this->actingAs($assignee, 'tenant')
            ->getJson("http://{$domain}/notifications/feed")
            ->assertOk()
            ->assertJsonPath('unread_count', 1)
            ->assertJsonCount(0, 'items');
    }
}
