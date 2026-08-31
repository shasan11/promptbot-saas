<?php

namespace Tests\Feature\Tenant\Widget;

use App\Models\Channel\Channel;
use App\Models\Channel\WebChatWidget;
use App\Models\Inbox\Conversation;
use App\Models\Inbox\Message;
use App\Models\Inbox\WebChatVisitor;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

/**
 * A widget session used to be authorized by contact match: `poll()`,
 * `messages()`, and `rate()` all resolved "the contact's latest conversation"
 * from whichever Contact record matched the email the visitor typed in. Since
 * email is not proof of identity, anyone who knew or guessed a real
 * customer's email could open a brand new session, get matched to that
 * customer's existing Contact row, and read or post into their live
 * conversation. These tests pin the fix: a session is authorized only for the
 * conversation it itself created, never for another conversation reachable
 * only through a shared contact.
 */
class WebChatConversationIsolationTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    protected function tearDown(): void
    {
        $this->cleanUpTenants();
        parent::tearDown();
    }

    private function createWidget(string $domain): array
    {
        tenancy()->initialize(Tenant::find($this->currentTenantId));
        $channel = Channel::create(['type' => 'web_chat', 'name' => 'Site Chat', 'status' => 'active']);
        $widget = WebChatWidget::create(['channel_id' => $channel->id, 'public_key' => Str::random(48), 'widget_name' => 'Support']);
        $key = $widget->public_key;
        tenancy()->end();

        return [$key, $channel->id];
    }

    private string $currentTenantId;

    private function setUpTenant(): string
    {
        [$tenant, $domain] = $this->createTenantWithDomain();
        $this->currentTenantId = $tenant->id;

        return $domain;
    }

    public function test_attacker_using_victim_email_cannot_read_victim_conversation_history(): void
    {
        $domain = $this->setUpTenant();
        [$key] = $this->createWidget($domain);

        // Victim opens the widget for real and has a real, private exchange.
        $victimSession = $this->postJson("http://{$domain}/widget/api/{$key}/session", [
            'name' => 'Victim', 'email' => 'victim@example.test',
        ])->assertCreated()->json();

        $this->postJson("http://{$domain}/widget/api/{$key}/messages", [
            'body' => 'My account number is 555-secret, please help.',
            'client_id' => (string) Str::uuid(),
        ], ['Authorization' => 'Bearer '.$victimSession['token']])->assertCreated();

        // Attacker knows (or guesses) the victim's email and opens their own
        // session with it.
        $attackerSession = $this->postJson("http://{$domain}/widget/api/{$key}/session", [
            'name' => 'Attacker', 'email' => 'victim@example.test',
        ])->assertCreated()->json();

        $poll = $this->getJson("http://{$domain}/widget/api/{$key}/messages", [
            'Authorization' => 'Bearer '.$attackerSession['token'],
        ])->assertOk()->json();

        $this->assertSame([], $poll['messages'], 'Attacker session must not see any of the victim\'s message history.');

        // The attacker's own contact record was matched to the victim's (that
        // is the accepted CRM trade-off), but their session must still be a
        // fresh, empty, distinct conversation.
        $this->assertSame(
            $victimSession['visitor'],
            $attackerSession['visitor'],
            'Sanity check: both sessions really did resolve to the same contact.',
        );
    }

    public function test_attacker_using_victim_email_cannot_send_into_victim_conversation(): void
    {
        $domain = $this->setUpTenant();
        [$key, $channelId] = $this->createWidget($domain);

        $victimSession = $this->postJson("http://{$domain}/widget/api/{$key}/session", [
            'name' => 'Victim', 'email' => 'victim2@example.test',
        ])->assertCreated()->json();

        $victimMessage = $this->postJson("http://{$domain}/widget/api/{$key}/messages", [
            'body' => 'Victim first message',
            'client_id' => (string) Str::uuid(),
        ], ['Authorization' => 'Bearer '.$victimSession['token']])->assertCreated()->json();

        $attackerSession = $this->postJson("http://{$domain}/widget/api/{$key}/session", [
            'name' => 'Attacker', 'email' => 'victim2@example.test',
        ])->assertCreated()->json();

        $attackerMessage = $this->postJson("http://{$domain}/widget/api/{$key}/messages", [
            'body' => 'Attacker injected message',
            'client_id' => (string) Str::uuid(),
        ], ['Authorization' => 'Bearer '.$attackerSession['token']])->assertCreated()->json();

        tenancy()->initialize(Tenant::find($this->currentTenantId));
        $victimConversationId = Message::query()->where('id', $victimMessage['message']['id'])->value('conversation_id');
        $attackerConversationId = Message::query()->where('id', $attackerMessage['message']['id'])->value('conversation_id');
        tenancy()->end();

        $this->assertNotSame(
            $victimConversationId,
            $attackerConversationId,
            'The attacker\'s message must land in its own conversation, never the victim\'s.',
        );
    }

    public function test_attacker_cannot_rate_victim_conversation(): void
    {
        $domain = $this->setUpTenant();
        [$key] = $this->createWidget($domain);

        $victimSession = $this->postJson("http://{$domain}/widget/api/{$key}/session", [
            'name' => 'Victim', 'email' => 'victim3@example.test',
        ])->assertCreated()->json();

        $this->postJson("http://{$domain}/widget/api/{$key}/messages", [
            'body' => 'Victim message',
            'client_id' => (string) Str::uuid(),
        ], ['Authorization' => 'Bearer '.$victimSession['token']])->assertCreated();

        $attackerSession = $this->postJson("http://{$domain}/widget/api/{$key}/session", [
            'name' => 'Attacker', 'email' => 'victim3@example.test',
        ])->assertCreated()->json();

        // Attacker has sent nothing, so their session owns no conversation yet
        // — rating must be refused rather than falling back to the contact's
        // (the victim's) conversation.
        $this->postJson("http://{$domain}/widget/api/{$key}/rate", [
            'score' => 1, 'comment' => 'sabotage',
        ], ['Authorization' => 'Bearer '.$attackerSession['token']])->assertStatus(404);

        tenancy()->initialize(Tenant::find($this->currentTenantId));
        $this->assertDatabaseMissing('conversation_ratings', ['score' => 1, 'comment' => 'sabotage']);
        tenancy()->end();
    }

    public function test_visitor_a_cannot_access_visitor_b_conversation_with_different_emails(): void
    {
        $domain = $this->setUpTenant();
        [$key] = $this->createWidget($domain);

        $a = $this->postJson("http://{$domain}/widget/api/{$key}/session", ['name' => 'A', 'email' => 'a@example.test'])->assertCreated()->json();
        $b = $this->postJson("http://{$domain}/widget/api/{$key}/session", ['name' => 'B', 'email' => 'b@example.test'])->assertCreated()->json();

        $this->postJson("http://{$domain}/widget/api/{$key}/messages", [
            'body' => 'A private message', 'client_id' => (string) Str::uuid(),
        ], ['Authorization' => 'Bearer '.$a['token']])->assertCreated();

        $bPoll = $this->getJson("http://{$domain}/widget/api/{$key}/messages", ['Authorization' => 'Bearer '.$b['token']])->assertOk()->json();

        $this->assertSame([], $bPoll['messages']);
    }

    public function test_widget_a_session_token_is_rejected_on_widget_b(): void
    {
        $domain = $this->setUpTenant();
        [$keyA] = $this->createWidget($domain);

        tenancy()->initialize(Tenant::find($this->currentTenantId));
        $channelB = Channel::create(['type' => 'web_chat', 'name' => 'Second Widget', 'status' => 'active']);
        $widgetB = WebChatWidget::create(['channel_id' => $channelB->id, 'public_key' => Str::random(48), 'widget_name' => 'Support B']);
        $keyB = $widgetB->public_key;
        tenancy()->end();

        $sessionA = $this->postJson("http://{$domain}/widget/api/{$keyA}/session", ['name' => 'A', 'email' => 'x@example.test'])->assertCreated()->json();

        $this->getJson("http://{$domain}/widget/api/{$keyB}/messages", [
            'Authorization' => 'Bearer '.$sessionA['token'],
        ])->assertStatus(404);
    }

    public function test_expired_token_is_rejected(): void
    {
        $domain = $this->setUpTenant();
        [$key] = $this->createWidget($domain);

        $session = $this->postJson("http://{$domain}/widget/api/{$key}/session", ['name' => 'A', 'email' => 'exp@example.test'])->assertCreated()->json();

        tenancy()->initialize(Tenant::find($this->currentTenantId));
        WebChatVisitor::query()->update(['expires_at' => now()->subMinute()]);
        tenancy()->end();

        $this->getJson("http://{$domain}/widget/api/{$key}/messages", [
            'Authorization' => 'Bearer '.$session['token'],
        ])->assertStatus(404);
    }

    public function test_invalid_token_is_rejected(): void
    {
        $domain = $this->setUpTenant();
        [$key] = $this->createWidget($domain);

        $this->getJson("http://{$domain}/widget/api/{$key}/messages", [
            'Authorization' => 'Bearer '.Str::random(64),
        ])->assertStatus(404);
    }

    public function test_modified_token_is_rejected(): void
    {
        $domain = $this->setUpTenant();
        [$key] = $this->createWidget($domain);

        $session = $this->postJson("http://{$domain}/widget/api/{$key}/session", ['name' => 'A', 'email' => 'mod@example.test'])->assertCreated()->json();
        $tampered = substr($session['token'], 0, -1).(substr($session['token'], -1) === 'a' ? 'b' : 'a');

        $this->getJson("http://{$domain}/widget/api/{$key}/messages", [
            'Authorization' => 'Bearer '.$tampered,
        ])->assertStatus(404);
    }

    public function test_missing_token_is_rejected(): void
    {
        $domain = $this->setUpTenant();
        [$key] = $this->createWidget($domain);

        $this->getJson("http://{$domain}/widget/api/{$key}/messages")->assertStatus(401);
    }

    public function test_tenant_a_widget_key_is_invalid_on_tenant_b(): void
    {
        $domainA = $this->setUpTenant();
        [$keyA] = $this->createWidget($domainA);

        [$tenantB, $domainB] = $this->createTenantWithDomain();

        // The same public_key string, scoped to tenant A's database, must not
        // resolve to anything on tenant B's domain — separate databases, not
        // merely separate rows, but this proves the routing/tenancy boundary
        // actually holds for this endpoint.
        $this->postJson("http://{$domainB}/widget/api/{$keyA}/session", [
            'name' => 'Cross tenant', 'email' => 'cross@example.test',
        ])->assertStatus(404);
    }
}
