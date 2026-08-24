<?php

namespace App\Enums\AI;

/**
 * What kind of thing the customer just said.
 *
 * Routing on this is what lets the bot answer "thanks!" without a vector
 * search and a model call. Every category here is decided by
 * `CustomerIntentRouter` from the text alone — no extra LLM round trip, which
 * would cost more than the generation it is trying to avoid.
 */
enum CustomerIntent: string
{
    case Greeting = 'greeting';
    case Acknowledgement = 'acknowledgement';
    case Gratitude = 'gratitude';
    case Farewell = 'farewell';
    case HumanHandoffRequest = 'human_handoff_request';
    case Clarification = 'clarification';
    case Conversational = 'conversational';
    case FactualWorkspaceQuestion = 'factual_workspace_question';
    case ActionRequest = 'action_request';
    case Unknown = 'unknown';

    /**
     * True for messages that are purely social — the whole message is the
     * pleasantry, with no question attached. "hi" qualifies; "hi, what does
     * the Pro plan cost?" does not, and the router will not classify it here.
     */
    public function isSmalltalk(): bool
    {
        return in_array($this, [self::Greeting, self::Acknowledgement, self::Gratitude, self::Farewell], true);
    }

    /**
     * True when retrieval is worth attempting for this intent under the
     * Optional policy.
     *
     * Unknown is included deliberately: when the router cannot tell what a
     * message is, looking something up and finding nothing is cheap, whereas
     * skipping the lookup on a real question is a customer-visible failure.
     */
    public function warrantsRetrieval(): bool
    {
        return in_array($this, [self::FactualWorkspaceQuestion, self::ActionRequest, self::Unknown], true);
    }

    /** True when the intent can be answered without any model call at all. */
    public function isDeterministic(): bool
    {
        return $this->isSmalltalk() || $this === self::HumanHandoffRequest;
    }
}
