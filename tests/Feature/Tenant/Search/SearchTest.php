<?php

namespace Tests\Feature\Tenant\Search;

use App\Models\Channel\Channel;
use App\Models\Customer\Contact;
use App\Models\Inbox\Conversation;
use App\Models\Inbox\Message;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

class SearchTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    protected function tearDown(): void
    {
        $this->cleanUpTenants();
        parent::tearDown();
    }

    /**
     * Subject used to be the only thing conversation search matched against.
     * Most chat-originated conversations never have one, which made searching
     * by the customer's own name — the single most natural thing to type —
     * return nothing.
     */
    public function test_search_finds_a_conversation_by_the_contact_name_even_without_a_subject(): void
    {
        [$tenant, $domain] = $this->createTenantWithDomain();
        $admin = $this->createTenantUser($tenant, ['name' => 'Search Admin'], 'Tenant Administrator');

        tenancy()->initialize($tenant);
        $channel = Channel::create(['type' => 'web_chat', 'name' => 'Website Chat', 'status' => 'active']);
        $contact = Contact::create(['display_name' => 'Zephyr Quantum', 'email' => 'zephyr@example.test']);
        $conversation = Conversation::create(['contact_id' => $contact->id, 'channel_id' => $channel->id, 'subject' => null]);
        tenancy()->end();

        $this->actingAs($admin, 'tenant')
            ->get("http://{$domain}/search?q=zephyr")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('conversations.0.public_uuid', $conversation->public_uuid)
                ->where('conversations.0.contact.display_name', 'Zephyr Quantum'));
    }

    /**
     * The other half of the same fix: finding a conversation by what was
     * actually said, via full-text on the message body, not just its subject
     * or its contact.
     */
    public function test_search_finds_a_conversation_by_message_body_content(): void
    {
        [$tenant, $domain] = $this->createTenantWithDomain();
        $admin = $this->createTenantUser($tenant, ['name' => 'Search Admin'], 'Tenant Administrator');

        tenancy()->initialize($tenant);
        $channel = Channel::create(['type' => 'web_chat', 'name' => 'Website Chat', 'status' => 'active']);
        $contact = Contact::create(['display_name' => 'Unrelated Person', 'email' => 'unrelated@example.test']);
        $conversation = Conversation::create(['contact_id' => $contact->id, 'channel_id' => $channel->id, 'subject' => null]);
        Message::create([
            'conversation_id' => $conversation->id,
            'sender_type' => 'contact',
            'direction' => 'inbound',
            'body' => 'Could you help me frobnicate my account settings?',
        ]);
        tenancy()->end();

        $this->actingAs($admin, 'tenant')
            ->get("http://{$domain}/search?q=frobnicate")
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('conversations.0.public_uuid', $conversation->public_uuid));
    }

    /**
     * MySQL full-text ignores tokens under its default 3-character minimum —
     * a short query must degrade gracefully rather than error.
     */
    public function test_search_with_a_short_query_does_not_error(): void
    {
        [$tenant, $domain] = $this->createTenantWithDomain();
        $admin = $this->createTenantUser($tenant, ['name' => 'Search Admin'], 'Tenant Administrator');

        $this->actingAs($admin, 'tenant')
            ->get("http://{$domain}/search?q=ab")
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('conversations', []));
    }
}
