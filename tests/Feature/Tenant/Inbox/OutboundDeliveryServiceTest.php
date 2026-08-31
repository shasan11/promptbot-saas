<?php

namespace Tests\Feature\Tenant\Inbox;

use App\Contracts\Channels\ChannelAdapter;
use App\Enums\Inbox\OutboundDeliveryStatus;
use App\Models\Channel\Channel;
use App\Models\Customer\Contact;
use App\Models\Inbox\Conversation;
use App\Models\Inbox\Message;
use App\Models\Inbox\OutboundDelivery;
use App\Services\Channels\ChannelManager;
use App\Services\Channels\Data\OutboundMessage;
use App\Services\Channels\Data\SendResult;
use App\Services\Channels\OutboundDeliveryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

/**
 * `OutboundDeliveryService` is the durable layer every outbound send path
 * (human reply, autonomous AI reply, bot reply) now routes through instead of
 * calling the channel adapter directly. These tests pin the guarantees that
 * make the crash-recovery story true: an already-delivered message is never
 * sent twice, a retryable failure gets a scheduled retry with backoff rather
 * than a dead end, and a non-retryable one (or one that has exhausted its
 * attempts) is marked failed rather than retried forever.
 */
class OutboundDeliveryServiceTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    protected function tearDown(): void
    {
        // try/finally: Mockery::close() throws when an expectation was not
        // met, and if that happened before cleanUpTenants()/parent::tearDown()
        // ran, this test's tenant database and RefreshDatabase's transaction
        // on the central connection would both leak into the next test —
        // which is exactly what turned one mock-count mistake into a cascade
        // of unrelated "transaction within a transaction" failures.
        try {
            Mockery::close();
        } finally {
            $this->cleanUpTenants();
            parent::tearDown();
        }
    }

    /** @return array{0: Channel, 1: Message} */
    private function makeChannelAndMessage(): array
    {
        $contact = Contact::create(['display_name' => 'Test Visitor', 'status' => 'active', 'source' => 'web_chat']);
        $channel = Channel::create(['type' => 'email', 'name' => 'Support Inbox', 'status' => 'active']);
        $conversation = Conversation::create(['contact_id' => $contact->id, 'channel_id' => $channel->id, 'status' => 'open', 'first_message_at' => now(), 'last_message_at' => now()]);
        $message = $conversation->messages()->create(['sender_type' => 'user', 'direction' => 'outbound', 'message_type' => 'email', 'body' => 'Hello there', 'status' => 'pending', 'sent_at' => now()]);

        return [$channel, $message];
    }

    private function payload(): OutboundMessage
    {
        return new OutboundMessage('customer@example.test', 'Support conversation', 'Hello there');
    }

    /** Binds a fake adapter that returns each of the given results in order, one per call. */
    private function fakeAdapter(array $results): ChannelAdapter
    {
        $adapter = Mockery::mock(ChannelAdapter::class);
        $expectation = $adapter->shouldReceive('send')->times(count($results));
        foreach ($results as $result) {
            $expectation->andReturn($result);
        }

        $manager = Mockery::mock(ChannelManager::class);
        $manager->shouldReceive('adapter')->with('email')->andReturn($adapter);
        $this->app->instance(ChannelManager::class, $manager);

        return $adapter;
    }

    public function test_successful_send_creates_a_delivered_delivery_record(): void
    {
        [$tenant] = $this->createTenantWithDomain();
        tenancy()->initialize($tenant);

        [$channel, $message] = $this->makeChannelAndMessage();
        $this->fakeAdapter([SendResult::sent('provider-msg-1')]);

        $result = app(OutboundDeliveryService::class)->send($message, $channel, $this->payload());

        $this->assertTrue($result->successful);
        $delivery = OutboundDelivery::query()->where('message_id', $message->id)->sole();
        $this->assertSame(OutboundDeliveryStatus::Delivered, $delivery->status);
        $this->assertSame('provider-msg-1', $delivery->provider_message_id);
        $this->assertSame(1, $delivery->attempt_count);

        tenancy()->end();
    }

    public function test_sending_the_same_message_twice_never_calls_the_adapter_a_second_time(): void
    {
        [$tenant] = $this->createTenantWithDomain();
        tenancy()->initialize($tenant);

        [$channel, $message] = $this->makeChannelAndMessage();
        // Only one result queued — a second adapter call from the duplicate
        // send() below would fail the mock's `times(1)` expectation.
        $this->fakeAdapter([SendResult::sent('provider-msg-2')]);

        $service = app(OutboundDeliveryService::class);
        $first = $service->send($message, $channel, $this->payload());
        $second = $service->send($message, $channel, $this->payload());

        $this->assertTrue($first->successful);
        $this->assertTrue($second->successful);
        $this->assertSame('provider-msg-2', $second->providerMessageId);
        $this->assertSame(1, OutboundDelivery::query()->count());

        tenancy()->end();
    }

    public function test_retryable_failure_schedules_a_future_retry_instead_of_failing(): void
    {
        [$tenant] = $this->createTenantWithDomain();
        tenancy()->initialize($tenant);

        [$channel, $message] = $this->makeChannelAndMessage();
        $this->fakeAdapter([SendResult::failed('Timed out.', 'timeout', retryable: true)]);

        $result = app(OutboundDeliveryService::class)->send($message, $channel, $this->payload());

        $this->assertFalse($result->successful);
        $this->assertTrue($result->retryable);
        $delivery = OutboundDelivery::query()->where('message_id', $message->id)->sole();
        $this->assertSame(OutboundDeliveryStatus::RetryScheduled, $delivery->status);
        $this->assertNotNull($delivery->next_attempt_at);
        $this->assertTrue($delivery->next_attempt_at->isFuture());
        $this->assertSame('timeout', $delivery->last_error_code);

        tenancy()->end();
    }

    public function test_non_retryable_failure_is_marked_failed_immediately(): void
    {
        [$tenant] = $this->createTenantWithDomain();
        tenancy()->initialize($tenant);

        [$channel, $message] = $this->makeChannelAndMessage();
        $this->fakeAdapter([SendResult::failed('Invalid recipient address.', 'invalid_recipient', retryable: false)]);

        $result = app(OutboundDeliveryService::class)->send($message, $channel, $this->payload());

        $this->assertFalse($result->successful);
        $this->assertFalse($result->retryable);
        $delivery = OutboundDelivery::query()->where('message_id', $message->id)->sole();
        $this->assertSame(OutboundDeliveryStatus::Failed, $delivery->status);
        $this->assertNotNull($delivery->failed_at);

        tenancy()->end();
    }

    public function test_retry_after_exhausting_max_attempts_marks_failed_not_retry_scheduled(): void
    {
        [$tenant] = $this->createTenantWithDomain();
        tenancy()->initialize($tenant);

        [$channel, $message] = $this->makeChannelAndMessage();
        // Both attempts queued on the one mock up front: `app()` resolves
        // OutboundDeliveryService's ChannelManager dependency once, at
        // construction, so rebinding the container again after that point
        // would never reach the already-built instance.
        $this->fakeAdapter([
            SendResult::failed('Down.', 'network', retryable: true),
            SendResult::failed('Still down.', 'network', retryable: true),
        ]);

        $service = app(OutboundDeliveryService::class);
        $service->send($message, $channel, $this->payload());
        $delivery = OutboundDelivery::query()->where('message_id', $message->id)->sole();
        $delivery->forceFill(['max_attempts' => 1])->save();

        // Simulate the scheduled retry firing: attempt_count (1) now already
        // equals max_attempts (1).
        $result = $service->retry($delivery->fresh());

        $this->assertFalse($result->successful);
        $delivery->refresh();
        $this->assertSame(OutboundDeliveryStatus::Failed, $delivery->status);

        tenancy()->end();
    }

    public function test_retry_of_an_already_delivered_row_does_not_call_the_adapter_again(): void
    {
        [$tenant] = $this->createTenantWithDomain();
        tenancy()->initialize($tenant);

        [$channel, $message] = $this->makeChannelAndMessage();
        $this->fakeAdapter([SendResult::sent('provider-msg-3')]);

        $service = app(OutboundDeliveryService::class);
        $service->send($message, $channel, $this->payload());
        $delivered = OutboundDelivery::query()->where('message_id', $message->id)->sole();

        // No adapter bound at all this time — a second `send` call reaching
        // the adapter would throw a container-resolution error, not merely
        // fail an assertion, since ChannelManager itself is unmocked here.
        $result = $service->retry($delivered);

        $this->assertTrue($result->successful);
        $this->assertSame('provider-msg-3', $result->providerMessageId);

        tenancy()->end();
    }

    public function test_recovery_command_finishes_a_delivery_stuck_processing_since_a_crash(): void
    {
        [$tenant] = $this->createTenantWithDomain();
        tenancy()->initialize($tenant);

        [$channel, $message] = $this->makeChannelAndMessage();
        // Manually simulate the crash: a delivery that entered `processing`
        // and never got a result recorded, well past the staleness window.
        $delivery = OutboundDelivery::create([
            'message_id' => $message->id, 'channel_id' => $channel->id, 'provider' => 'email',
            'idempotency_key' => 'message:'.$message->id, 'status' => OutboundDeliveryStatus::Processing,
            'attempt_count' => 1, 'max_attempts' => 5, 'started_at' => now()->subMinutes(30),
            'payload' => ['recipient' => 'customer@example.test', 'subject' => 'Support conversation', 'text' => 'Hello there', 'html' => null, 'cc' => [], 'bcc' => [], 'headers' => [], 'attachments' => []],
        ]);
        $this->fakeAdapter([SendResult::sent('provider-msg-4')]);
        $tenantId = $tenant->id;
        tenancy()->end();

        $this->artisan('messages:recover-pending', ['--tenant' => [$tenantId], '--stuck-after' => 15])->assertSuccessful();

        tenancy()->initialize($tenant);
        $delivery->refresh();
        $message->refresh();
        $this->assertSame(OutboundDeliveryStatus::Delivered, $delivery->status);
        $this->assertSame('sent', $message->status);
        tenancy()->end();
    }

    public function test_recovery_command_leaves_a_fresh_in_flight_delivery_alone(): void
    {
        [$tenant] = $this->createTenantWithDomain();
        tenancy()->initialize($tenant);

        [$channel, $message] = $this->makeChannelAndMessage();
        OutboundDelivery::create([
            'message_id' => $message->id, 'channel_id' => $channel->id, 'provider' => 'email',
            'idempotency_key' => 'message:'.$message->id, 'status' => OutboundDeliveryStatus::Processing,
            'attempt_count' => 1, 'max_attempts' => 5, 'started_at' => now()->subMinute(),
            'payload' => ['recipient' => 'customer@example.test', 'subject' => 'x', 'text' => 'x', 'html' => null, 'cc' => [], 'bcc' => [], 'headers' => [], 'attachments' => []],
        ]);
        // No adapter bound — if the command touched this delivery it would
        // throw resolving ChannelManager's real adapter, failing the test.
        $tenantId = $tenant->id;
        tenancy()->end();

        $this->artisan('messages:recover-pending', ['--tenant' => [$tenantId], '--stuck-after' => 15])->assertSuccessful();

        tenancy()->initialize($tenant);
        $this->assertSame(OutboundDeliveryStatus::Processing, OutboundDelivery::first()->status);
        tenancy()->end();
    }
}
