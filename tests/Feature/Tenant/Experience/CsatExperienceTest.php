<?php

namespace Tests\Feature\Tenant\Experience;

use App\Jobs\Experience\SendCsatSurveyJob;
use App\Models\Channel\Channel;
use App\Models\Customer\Contact;
use App\Models\Inbox\Conversation;
use App\Models\Inbox\OutboundDelivery;
use App\Models\Ticket\Ticket;
use App\Models\Ticket\TicketStatus;
use App\Services\Analytics\BotPerformanceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

class CsatExperienceTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    protected function tearDown(): void
    {
        $this->cleanUpTenants();
        parent::tearDown();
    }

    public function test_resolutions_deliver_one_signed_survey_and_collect_one_response(): void
    {
        [$tenant, $domain] = $this->createTenantWithDomain();
        $admin = $this->createTenantUser($tenant);
        $base = "http://{$domain}";
        [$channel, $contact, $conversation, $ticket] = $this->inTenant($tenant, function (): array {
            $channel = Channel::create(['type' => 'web_chat', 'name' => 'Support chat', 'status' => 'active']);
            $contact = Contact::create(['display_name' => 'Survey recipient', 'status' => 'active']);
            $conversation = Conversation::create(['channel_id' => $channel->id, 'contact_id' => $contact->id, 'status' => 'open']);
            $ticket = Ticket::create([
                'ticket_number' => 'CSAT-1', 'subject' => 'Ticket for survey', 'contact_id' => $contact->id,
                'channel_id' => $channel->id, 'conversation_id' => $conversation->id,
                'status_id' => TicketStatus::where('is_default', true)->value('id'),
            ]);
            DB::table('outbound_webhooks')->insert([
                'public_uuid' => (string) Str::uuid(), 'name' => 'Survey events', 'url' => 'https://example.com/hook',
                'events' => json_encode(['csat.received']), 'secret_encrypted' => encrypt('signing-secret'), 'active' => true,
                'created_at' => now(), 'updated_at' => now(),
            ]);

            return [$channel, $contact, $conversation, $ticket];
        });
        $this->actingAs($admin, 'tenant');
        foreach (['conversation', 'ticket'] as $type) {
            $this->post("{$base}/experience/csat", [
                'name' => ucfirst($type).' survey', 'question' => 'How did we do?', 'resource_type' => $type, 'scale' => $type === 'ticket' ? 10 : 5,
            ])->assertSessionHasNoErrors()->assertRedirect();
        }
        $survey = $this->inTenant($tenant, fn () => DB::table('csat_surveys')->where('resource_type', 'conversation')->value('public_uuid'));
        $this->get("{$base}/experience/csat/{$survey}")->assertOk();
        $settings = ['name' => 'Conversation survey', 'question' => 'How did we do?', 'resource_type' => 'conversation', 'scale' => 5, 'active' => true, 'delay_minutes' => 0];
        $this->put("{$base}/experience/csat/{$survey}", $settings + ['channel_uuids' => []])->assertSessionHasNoErrors()->assertRedirect();
        $this->inTenant($tenant, function () use ($conversation): void {
            Conversation::findOrFail($conversation->id)->update(['status' => 'resolved']);
            $this->assertSame(0, OutboundDelivery::count());
            Conversation::findOrFail($conversation->id)->update(['status' => 'open']);
        });
        $this->put("{$base}/experience/csat/{$survey}", $settings + ['channel_uuids' => [$channel->public_uuid]])->assertSessionHasNoErrors()->assertRedirect();
        $this->put("{$base}/inbox/{$conversation->public_uuid}", ['status' => 'resolved'])->assertSessionHasNoErrors()->assertRedirect();

        $links = $this->inTenant($tenant, function () use ($conversation, $ticket) {
            $thread = Conversation::findOrFail($conversation->id);
            $thread->update(['status' => 'open']);
            $thread->update(['status' => 'resolved']);
            Ticket::findOrFail($ticket->id)->update(['status_id' => TicketStatus::where('category', 'resolved')->value('id')]);
            $deliveries = OutboundDelivery::orderBy('id')->get();
            $this->assertCount(2, $deliveries);
            $this->assertSame(2, $thread->messages()->where('status', 'delivered')->count());

            return $deliveries->map(fn ($delivery) => Str::after($delivery->payload['text'], "\n\n"));
        });
        $this->get($links[0])->assertOk()->assertInertia(fn (Assert $page) => $page->component('Tenant/Public/Csat')->where('scale', 5)->where('answered', false));
        $this->post($links[0], ['rating' => 6])->assertSessionHasErrors(['rating']);
        $this->post($links[0], ['rating' => 4, 'comment' => 'Thanks'])->assertSessionHas('status', 'Thank you for your feedback.');
        $this->post($links[0], ['rating' => 2])->assertSessionHas('status', "Thanks, you've already answered");
        $this->post($links[1], ['rating' => 10])->assertSessionHas('status', 'Thank you for your feedback.');
        $this->inTenant($tenant, function () use ($contact): void {
            $this->assertSame(2, DB::table('csat_responses')->where('contact_id', $contact->id)->count());
            $this->assertSame(2, DB::table('outbound_webhook_deliveries')->where('event', 'csat.received')->count());
            $metrics = app(BotPerformanceService::class)->summary(now()->startOfDay(), now()->endOfDay());
            $this->assertSame(['responses' => 2, 'average' => 4.5, 'positive_rate' => 100.0], $metrics['csat']);
        });
        $this->get("{$base}/reports")->assertInertia(fn (Assert $page) => $page->where('metrics.csat', 7));
        $url = clone URL::getFacadeRoot();
        $url->setRequest(\Illuminate\Http\Request::create($base));
        $parameters = ['survey' => $survey, 'resourceType' => 'conversation', 'resourceId' => (string) Str::uuid()];
        $this->get($url->temporarySignedRoute('tenant.csat.show', now()->addDay(), $parameters))->assertNotFound();
        $this->get($url->temporarySignedRoute('tenant.csat.show', now()->subDay(), $parameters))->assertForbidden();

        Queue::fake([SendCsatSurveyJob::class]);
        $this->put("{$base}/experience/csat/{$survey}", array_replace($settings, ['delay_minutes' => 15, 'channel_uuids' => null]))->assertSessionHasNoErrors();
        $this->inTenant($tenant, function () use ($channel, $contact): void {
            $thread = Conversation::create(['contact_id' => $contact->id, 'channel_id' => $channel->id, 'status' => 'open']);
            $thread->update(['status' => 'resolved']);
        });
        Queue::assertPushed(SendCsatSurveyJob::class, fn ($job) => $job->delay->between(now()->addMinutes(14), now()->addMinutes(16)));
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
