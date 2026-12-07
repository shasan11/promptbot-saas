<?php

namespace Tests\Feature\Console;

use App\Enums\Inbox\OutboundDeliveryStatus;
use App\Enums\Knowledge\ProcessingJobStatus;
use App\Enums\TenantStatus;
use App\Models\Channel\Channel;
use App\Models\Customer\Contact;
use App\Models\Inbox\Conversation;
use App\Models\Inbox\OutboundDelivery;
use App\Models\Knowledge\KnowledgeBase;
use App\Models\Knowledge\KnowledgeProcessingJob;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

/**
 * `promptbot:health` exists to answer "is this actually running" for the
 * operational machinery this session built and fixed — the outbound
 * delivery outbox, the IMAP poller, AI maintenance. Two properties matter
 * more than any individual check: it must correctly flag a real stuck
 * condition, and one broken tenant (a database that no longer exists —
 * exactly the state this install's own orphaned `kuberbytes` tenant is in)
 * must not prevent every other tenant's report from being produced.
 */
class PromptbotHealthCommandTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    protected function tearDown(): void
    {
        $this->cleanUpTenants();
        parent::tearDown();
    }

    public function test_healthy_tenant_reports_ok_across_all_checks(): void
    {
        [$tenant] = $this->createTenantWithDomain();

        // The array cache driver used in tests starts empty every run, so
        // without this the central "scheduler" check would fail on its own
        // — correctly, since no heartbeat really has run — but that is not
        // what this test is about; it exists to prove the *tenant* section
        // reports clean when nothing is actually wrong.
        \Illuminate\Support\Facades\Cache::forever('promptbot:scheduler:heartbeat', now()->toIso8601String());

        $this->artisan('promptbot:health', ['--tenant' => [$tenant->id]])
            ->assertSuccessful()
            ->expectsOutputToContain('Tenant: '.$tenant->id);
    }

    public function test_stuck_outbound_delivery_is_reported_and_fails_the_command(): void
    {
        [$tenant] = $this->createTenantWithDomain();

        tenancy()->initialize($tenant);
        $contact = Contact::create(['display_name' => 'Stuck Customer', 'status' => 'active', 'source' => 'email']);
        $channel = Channel::create(['type' => 'email', 'name' => 'Support', 'status' => 'active']);
        $conversation = Conversation::create(['contact_id' => $contact->id, 'channel_id' => $channel->id, 'status' => 'open', 'first_message_at' => now(), 'last_message_at' => now()]);
        $message = $conversation->messages()->create(['sender_type' => 'user', 'direction' => 'outbound', 'message_type' => 'email', 'body' => 'x', 'status' => 'pending', 'sent_at' => now()]);
        OutboundDelivery::create([
            'message_id' => $message->id, 'channel_id' => $channel->id, 'provider' => 'email', 'idempotency_key' => 'message:'.$message->id,
            'status' => OutboundDeliveryStatus::Processing, 'attempt_count' => 1, 'max_attempts' => 5,
            // Well past the 15-minute staleness window a crash-recovery check uses.
            'started_at' => now()->subHour(),
            'payload' => ['recipient' => 'x@example.test', 'subject' => 'x', 'text' => 'x', 'html' => null, 'cc' => [], 'bcc' => [], 'headers' => [], 'attachments' => []],
        ]);
        tenancy()->end();

        $this->artisan('promptbot:health', ['--tenant' => [$tenant->id], '--json' => true])
            ->assertFailed();
    }

    public function test_stuck_knowledge_job_is_reported_and_fails_the_command(): void
    {
        [$tenant] = $this->createTenantWithDomain();

        tenancy()->initialize($tenant);
        $base = KnowledgeBase::create([
            'name' => 'Stuck Base', 'slug' => 'stuck-base-'.Str::lower(Str::random(6)), 'status' => 'active',
            'visibility' => 'workspace', 'default_language' => 'en', 'supported_languages' => ['en'],
            'embedding_provider' => 'local', 'embedding_model' => 'local-hash-embedding', 'embedding_dimensions' => 256, 'embedding_version' => 1,
        ]);
        KnowledgeProcessingJob::create([
            'knowledge_base_id' => $base->id, 'job_type' => KnowledgeProcessingJob::TYPE_EMBEDDING, 'queue' => 'knowledge-embedding',
            'status' => ProcessingJobStatus::Running, 'started_at' => now()->subHours(2),
        ]);
        tenancy()->end();

        $this->artisan('promptbot:health', ['--tenant' => [$tenant->id]])
            ->assertFailed();
    }

    public function test_failing_imap_mailbox_is_reported_by_name_without_its_error_text(): void
    {
        [$tenant] = $this->createTenantWithDomain();
        \Illuminate\Support\Facades\Cache::forever('promptbot:scheduler:heartbeat', now()->toIso8601String());

        tenancy()->initialize($tenant);
        $channel = Channel::create(['type' => 'email', 'name' => 'Billing Mailbox', 'status' => 'active']);
        $channel->emailSettings()->create([
            'inbox_address' => 'billing@example.test', 'incoming_provider' => 'imap', 'outgoing_provider' => 'smtp',
            'imap_mailbox' => 'INBOX', 'imap_last_synced_at' => now(),
            'imap_last_error' => 'Authentication failed for user secret-user@imap.example.test',
        ]);
        tenancy()->end();

        $this->artisan('promptbot:health', ['--tenant' => [$tenant->id], '--json' => true])
            ->assertFailed()
            ->expectsOutputToContain('failing: Billing Mailbox')
            ->doesntExpectOutputToContain('secret-user');
    }

    public function test_a_tenant_whose_database_no_longer_exists_is_reported_unhealthy_without_crashing(): void
    {
        $slug = 'orphaned-'.Str::lower(Str::random(8));

        // Deliberately not using createTenantWithDomain(): that helper
        // always creates the physical database first. This tenant's central
        // record points at one that was never created, replicating this
        // install's own orphaned `kuberbytes` tenant.
        $tenant = Tenant::create([
            'id' => $slug, 'company_name' => 'Orphaned Co', 'slug' => $slug, 'status' => TenantStatus::Active,
            'tenancy_db_connection' => 'tenant_template', 'tenancy_db_name' => 'tenant_'.str_replace('-', '_', $slug).'_does_not_exist',
            'tenancy_db_host' => config('database.connections.tenant_template.host'),
            'tenancy_db_port' => config('database.connections.tenant_template.port'),
            'tenancy_db_username' => config('database.connections.tenant_template.username'),
            'tenancy_db_password' => config('database.connections.tenant_template.password'),
        ]);
        $this->tenantsToCleanUp[] = $slug;

        [$healthyTenant] = $this->createTenantWithDomain();

        $this->artisan('promptbot:health', ['--tenant' => [$tenant->id, $healthyTenant->id], '--json' => true])
            ->assertFailed()
            // The orphaned tenant failing must not have stopped the healthy
            // one's report from being produced.
            ->expectsOutputToContain($healthyTenant->id);
    }
}
