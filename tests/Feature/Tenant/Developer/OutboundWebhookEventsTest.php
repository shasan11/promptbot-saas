<?php

namespace Tests\Feature\Tenant\Developer;

use App\Models\Customer\Contact;
use App\Models\Ticket\Ticket;
use App\Models\Ticket\TicketStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

/**
 * `ticket.updated` and `csat.received` could be subscribed to on the
 * Developer page but were never sent.
 */
class OutboundWebhookEventsTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    protected function tearDown(): void
    {
        $this->cleanUpTenants();
        parent::tearDown();
    }

    public function test_ticket_updates_and_csat_answers_send_their_webhooks(): void
    {
        [$tenant, $domain] = $this->createTenantWithDomain();
        $admin = $this->createTenantUser($tenant, ['name' => 'Webhook Admin'], 'Tenant Administrator');

        tenancy()->initialize($tenant);

        try {
            DB::table('outbound_webhooks')->insert([
                'public_uuid' => (string) Str::uuid(),
                'name' => 'Ticket and CSAT listener',
                'url' => 'https://example.com/hooks',
                'events' => json_encode(['ticket.updated', 'csat.received']),
                'secret_encrypted' => encrypt('whsec_test'),
                'active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $contact = Contact::create(['display_name' => 'Webhook Customer', 'email' => 'webhook@example.test', 'status' => 'active', 'source' => 'manual']);
            $status = TicketStatus::where('is_default', true)->firstOrFail();

            // Created through the model: the HTTP store action also runs AI
            // analysis, which is not what this test is about.
            $created = Ticket::create([
                'ticket_number' => 'TKT-WEBHOOK-1', 'subject' => 'Printer on fire', 'description' => 'Details',
                'contact_id' => $contact->id, 'priority' => 'normal', 'status_id' => $status->id,
                'source' => 'manual', 'created_by' => $admin->id,
            ]);

            // Routing assigns the new ticket in the same request: part of creation, not an update.
            $created->update(['assignee_id' => $admin->id]);
            $this->assertSame(0, $this->deliveries('ticket.updated'), 'Creating a ticket is not an update.');

            $ticket = Ticket::query()->findOrFail($created->id);

            // A change a subscriber cares about (here, as automation would make it).
            $ticket->update(['priority' => 'urgent']);
            $this->assertSame(1, $this->deliveries('ticket.updated'));

            $payload = json_decode(DB::table('outbound_webhook_deliveries')->where('event', 'ticket.updated')->value('payload'), true);
            $this->assertSame(['priority'], $payload['changed_fields']);
            $this->assertSame($ticket->ticket_number, $payload['ticket_number']);

            // SLA bookkeeping alone is not sent.
            $ticket->update(['resolution_due_at' => now()->addDay()]);
            $this->assertSame(1, $this->deliveries('ticket.updated'));

            $surveyUuid = (string) Str::uuid();
            DB::table('csat_surveys')->insert([
                'public_uuid' => $surveyUuid, 'name' => 'Ticket CSAT', 'question' => 'How did we do?',
                'resource_type' => 'ticket', 'scale' => 5, 'active' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $ticketId = $ticket->id;
        } finally {
            tenancy()->end();
        }

        // The signature covers the host, so sign the URL for the tenant's own domain.
        URL::forceRootUrl("http://{$domain}");
        $signedUrl = URL::signedRoute('tenant.csat.submit', ['survey' => $surveyUuid, 'resourceType' => 'ticket', 'resourceId' => $ticketId]);
        URL::forceRootUrl(null);

        $this->post($signedUrl, ['rating' => 4, 'comment' => 'Quick fix'])->assertRedirect();

        tenancy()->initialize($tenant);

        try {
            $this->assertSame(1, $this->deliveries('csat.received'));
            $payload = json_decode(DB::table('outbound_webhook_deliveries')->where('event', 'csat.received')->value('payload'), true);
            $this->assertSame(4, $payload['rating']);
            $this->assertSame('Quick fix', $payload['comment']);
        } finally {
            tenancy()->end();
        }
    }

    private function deliveries(string $event): int
    {
        return DB::table('outbound_webhook_deliveries')->where('event', $event)->count();
    }
}
