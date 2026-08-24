<?php

namespace App\Services\AI\Response;

use App\Enums\AI\CustomerIntent;
use App\Enums\AI\KnowledgePolicy;

/**
 * Everything the runtime needs to know about *this* reply, beyond the Agent.
 *
 * `TenantAgentRuntime::chat()` already carried a long positional signature,
 * and the response policy adds four more concerns to it (behaviour, knowledge
 * policy, intent, whether citations may be shown). Passing them as one
 * optional object keeps every existing caller — the playground, the public
 * API, evaluations, the ticket copilot — working unchanged, while
 * customer-facing callers opt in to the unified policy by supplying one.
 *
 * A null context means "internal operation": the runtime falls back to its
 * pre-existing behaviour, which is correct for summarisation, classification
 * and the smoke-test command. None of those talk to a customer.
 */
final class GenerationContext
{
    private function __construct(
        public readonly BotBehaviorProfile $behavior,
        public readonly KnowledgePolicy $knowledgePolicy,
        public readonly ?CustomerIntent $intent,
        public readonly bool $customerFacing,
    ) {}

    /** A reply that will be sent to a customer. */
    public static function forCustomer(BotBehaviorProfile $behavior, CustomerIntent $intent): self
    {
        return new self($behavior, $behavior->knowledgePolicy, $intent, true);
    }

    /**
     * A preview or draft an agent will review before sending. Uses the same
     * behaviour and knowledge policy — the whole point is that what an admin
     * previews is what a customer would receive — but is not itself delivered.
     */
    public static function forPreview(BotBehaviorProfile $behavior, CustomerIntent $intent): self
    {
        return new self($behavior, $behavior->knowledgePolicy, $intent, false);
    }

    /** Overrides the knowledge policy, e.g. when a channel has no knowledge base attached at all. */
    public function withKnowledgePolicy(KnowledgePolicy $policy): self
    {
        return new self($this->behavior, $policy, $this->intent, $this->customerFacing);
    }
}
