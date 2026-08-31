<?php

namespace Tests\Feature\Tenant\Administration;

use App\Enums\AI\ProviderStatus;
use App\Enums\Inbox\OutboundDeliveryStatus;
use App\Enums\Knowledge\KnowledgeBaseStatus;
use App\Enums\Knowledge\KnowledgeVisibility;
use App\Enums\Knowledge\SourceStatus;
use App\Enums\Knowledge\SourceType;
use App\Models\AI\ApprovalRequest;
use App\Models\AI\ProviderConfig;
use App\Models\AI\Run;
use App\Models\AI\ToolCall;
use App\Models\Channel\Channel;
use App\Models\Customer\Contact;
use App\Models\Inbox\Conversation;
use App\Models\Inbox\OutboundDelivery;
use App\Models\Knowledge\KnowledgeBase;
use App\Models\Knowledge\KnowledgeChunk;
use App\Models\Knowledge\KnowledgeSource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

/**
 * PromptBot isolates tenants by database, not by a `tenant_id` column and a
 * global scope — so unlike a shared-database multi-tenant app, there is no
 * single scope class whose removal silently reopens every table at once.
 * The corresponding risk here is different: a resource created while the
 * wrong database happens to be the active connection. These prove that for
 * every resource type §6 of the hardening request names that did not already
 * have a dedicated cross-tenant test — provider configs, knowledge chunks,
 * this session's new outbound_deliveries table, AI tool calls, and AI
 * approvals — a row created in one tenant's database is genuinely absent
 * from another's, not merely unreachable through a particular controller.
 *
 * Contacts/conversations/messages are exercised indirectly by
 * WebChatConversationIsolationTest; AI agents by
 * AIPlatformHardeningTest::test_tenant_a_cannot_see_tenant_b_ai_agents.
 * "Analytics" from that same list has no dedicated test because it is not a
 * standalone stored resource in this codebase — every report is computed
 * from tables already covered here, so there is nothing extra to isolate.
 */
class CrossTenantResourceIsolationTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    protected function tearDown(): void
    {
        $this->cleanUpTenants();
        parent::tearDown();
    }

    public function test_ai_provider_config_created_in_tenant_a_is_absent_from_tenant_b(): void
    {
        [$tenantA] = $this->createTenantWithDomain();
        [$tenantB] = $this->createTenantWithDomain();

        tenancy()->initialize($tenantA);
        $provider = ProviderConfig::create([
            'name' => 'Tenant A OpenAI', 'provider' => 'openai', 'enabled' => true,
            'status' => ProviderStatus::Healthy, 'default_chat_model' => 'gpt-4o-mini',
            'credentials_encrypted' => ['api_key' => 'sk-tenant-a-secret'],
        ]);
        $providerUuid = $provider->public_uuid;
        tenancy()->end();

        tenancy()->initialize($tenantB);
        $this->assertNull(ProviderConfig::query()->where('public_uuid', $providerUuid)->first(), 'Tenant B\'s database must not contain tenant A\'s provider credentials.');
        $this->assertSame(0, ProviderConfig::query()->count(), 'A freshly provisioned tenant must start with zero provider configs, not inherit tenant A\'s.');
        tenancy()->end();
    }

    public function test_knowledge_chunk_created_in_tenant_a_is_absent_from_tenant_b(): void
    {
        [$tenantA] = $this->createTenantWithDomain();
        [$tenantB] = $this->createTenantWithDomain();

        tenancy()->initialize($tenantA);
        $base = KnowledgeBase::create([
            'name' => 'Tenant A Handbook', 'slug' => 'tenant-a-handbook', 'status' => KnowledgeBaseStatus::Active->value,
            'visibility' => KnowledgeVisibility::Workspace->value, 'default_language' => 'en', 'supported_languages' => ['en'],
            'embedding_provider' => 'local', 'embedding_model' => 'local-hash-embedding', 'embedding_dimensions' => 256, 'embedding_version' => 1,
        ]);
        $source = KnowledgeSource::create(['knowledge_base_id' => $base->id, 'source_type' => SourceType::ManualText->value, 'name' => 'Confidential', 'status' => SourceStatus::Ready->value]);
        $chunk = KnowledgeChunk::create([
            'knowledge_base_id' => $base->id, 'knowledge_source_id' => $source->id, 'owner_key' => 'manual-test:'.$base->id,
            'chunk_index' => 0, 'content' => 'Tenant A confidential refund threshold is $10,000.', 'content_hash' => hash('sha256', 'a'),
            'token_count' => 12, 'character_count' => 40, 'language' => 'en', 'source_type' => SourceType::ManualText->value, 'is_retrievable' => true,
        ]);
        $chunkUuid = $chunk->uuid;
        tenancy()->end();

        tenancy()->initialize($tenantB);
        $this->assertNull(KnowledgeChunk::query()->where('uuid', $chunkUuid)->first(), 'Tenant B must not be able to retrieve tenant A\'s knowledge content.');
        $this->assertSame(0, KnowledgeChunk::query()->count());
        $this->assertSame(0, KnowledgeBase::query()->count());
        tenancy()->end();
    }

    public function test_outbound_delivery_created_in_tenant_a_is_absent_from_tenant_b(): void
    {
        [$tenantA] = $this->createTenantWithDomain();
        [$tenantB] = $this->createTenantWithDomain();

        tenancy()->initialize($tenantA);
        $contact = Contact::create(['display_name' => 'A Customer', 'status' => 'active', 'source' => 'email']);
        $channel = Channel::create(['type' => 'email', 'name' => 'Support', 'status' => 'active']);
        $conversation = Conversation::create(['contact_id' => $contact->id, 'channel_id' => $channel->id, 'status' => 'open', 'first_message_at' => now(), 'last_message_at' => now()]);
        $message = $conversation->messages()->create(['sender_type' => 'user', 'direction' => 'outbound', 'message_type' => 'email', 'body' => 'Tenant A reply', 'status' => 'pending', 'sent_at' => now()]);
        $delivery = OutboundDelivery::create([
            'message_id' => $message->id, 'channel_id' => $channel->id, 'provider' => 'email', 'idempotency_key' => 'message:'.$message->id,
            'status' => OutboundDeliveryStatus::Delivered, 'attempt_count' => 1, 'max_attempts' => 5,
            'payload' => ['recipient' => 'a@example.test', 'subject' => 'x', 'text' => 'x', 'html' => null, 'cc' => [], 'bcc' => [], 'headers' => [], 'attachments' => []],
        ]);
        $deliveryUuid = $delivery->public_uuid;
        tenancy()->end();

        tenancy()->initialize($tenantB);
        $this->assertNull(OutboundDelivery::query()->where('public_uuid', $deliveryUuid)->first(), 'Tenant B must not see tenant A\'s outbound delivery records.');
        $this->assertSame(0, OutboundDelivery::query()->count());
        tenancy()->end();
    }

    public function test_ai_tool_call_created_in_tenant_a_is_absent_from_tenant_b(): void
    {
        [$tenantA] = $this->createTenantWithDomain();
        [$tenantB] = $this->createTenantWithDomain();

        tenancy()->initialize($tenantA);
        $run = Run::create(['feature' => 'inbox_copilot', 'operation' => 'draft']);
        $toolCall = ToolCall::create([
            'ai_run_id' => $run->id, 'tool_key' => 'refund.issue', 'risk_level' => 'high',
            // Arguments are redacted before storage — the raw amount/account
            // here stands in for whatever a real high-risk tool call carries.
            'arguments_redacted' => ['amount' => '[redacted]'], 'argument_hash' => hash('sha256', 'tenant-a-args'),
            'requires_approval' => true, 'idempotency_key_hash' => hash('sha256', 'tenant-a-tool-call'), 'status' => 'waiting_for_approval',
        ]);
        $toolCallUuid = $toolCall->public_uuid;
        tenancy()->end();

        tenancy()->initialize($tenantB);
        $this->assertNull(ToolCall::query()->where('public_uuid', $toolCallUuid)->first(), 'Tenant B must not see tenant A\'s tool call — including its redacted arguments and idempotency key.');
        $this->assertSame(0, ToolCall::query()->count());
        tenancy()->end();
    }

    public function test_ai_approval_request_created_in_tenant_a_is_absent_from_tenant_b(): void
    {
        [$tenantA] = $this->createTenantWithDomain();
        [$tenantB] = $this->createTenantWithDomain();

        tenancy()->initialize($tenantA);
        $run = Run::create(['feature' => 'inbox_copilot', 'operation' => 'draft']);
        $approval = ApprovalRequest::create([
            'ai_run_id' => $run->id, 'risk_level' => 'critical', 'requested_action' => 'Issue a $500 refund to the customer.',
            'status' => 'pending', 'requested_at' => now(), 'expires_at' => now()->addHours(24),
            'resume_token_encrypted' => Str::random(64),
        ]);
        $approvalUuid = $approval->public_uuid;
        tenancy()->end();

        tenancy()->initialize($tenantB);
        $this->assertNull(ApprovalRequest::query()->where('public_uuid', $approvalUuid)->first(), 'Tenant B must not see tenant A\'s pending approval — including its encrypted resume token.');
        $this->assertSame(0, ApprovalRequest::query()->count());
        tenancy()->end();
    }
}
