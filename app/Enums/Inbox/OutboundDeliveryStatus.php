<?php

namespace App\Enums\Inbox;

/**
 * Lifecycle of one attempt to hand a message to its channel's transport.
 *
 * A status here is deliberately not the same thing as `messages.status`:
 * this tracks the *delivery attempt* (has the provider been asked, how many
 * times, when to try again), while the message row tracks what the
 * conversation participants should see. `OutboundDeliveryService` is the
 * only writer of this column.
 */
enum OutboundDeliveryStatus: string
{
    /** Created, not yet attempted. */
    case Queued = 'queued';

    /** An attempt is in flight right now — set before the provider call. */
    case Processing = 'processing';

    /** A previous attempt failed with a retryable error; `next_attempt_at` holds when to try again. */
    case RetryScheduled = 'retry_scheduled';

    /** The provider accepted the message. Terminal. */
    case Delivered = 'delivered';

    /** Attempts are exhausted, or the failure was classified non-retryable. Terminal. */
    case Failed = 'failed';

    /** The conversation or message was withdrawn before delivery. Terminal. */
    case Cancelled = 'cancelled';

    public function isTerminal(): bool
    {
        return in_array($this, [self::Delivered, self::Failed, self::Cancelled], true);
    }
}
