<?php

namespace App\Enums\AI;

/**
 * The outcome of generating one customer-facing reply.
 *
 * Model text on its own cannot express "I looked and there was nothing" or "I
 * answered but I am not confident" — both arrive as a string, and every
 * consumer had to re-derive the difference from heuristics over that string.
 * Normalising every path into a status is what lets escalation, analytics and
 * quality checks read one field instead of guessing.
 */
enum ResponseStatus: string
{
    /** A customer-facing answer was produced and is safe to send. */
    case Answered = 'answered';

    /** The bot needs more from the customer before it can answer. */
    case NeedsClarification = 'needs_clarification';

    /** Required evidence was unavailable; nothing was invented. */
    case InsufficientKnowledge = 'insufficient_knowledge';

    /** A human should take over. */
    case Handoff = 'handoff';

    /** A tool/action must run (possibly after approval) before answering. */
    case ActionRequired = 'action_required';

    /** Safety or quality validation rejected the generated text. */
    case Blocked = 'blocked';

    /** Generation itself failed — provider error, budget, timeout. */
    case Failed = 'failed';

    /** True when the text on this result is fit to send to a customer. */
    public function isDeliverable(): bool
    {
        return in_array($this, [self::Answered, self::NeedsClarification, self::InsufficientKnowledge, self::Handoff], true);
    }

    /**
     * True when the orchestrator should count this against the bot's failure
     * budget. Answering "I can't confirm that" is an honest answer, not a
     * failure of the bot — but it is a failure of the *workspace's knowledge*,
     * and repeated ones are exactly what "hand off after N" exists for.
     */
    public function countsAsFailure(): bool
    {
        return in_array($this, [self::InsufficientKnowledge, self::Blocked, self::Failed], true);
    }
}
