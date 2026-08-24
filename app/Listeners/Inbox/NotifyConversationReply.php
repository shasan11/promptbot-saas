<?php

namespace App\Listeners\Inbox;

use App\Events\Inbox\ConversationReceived;
use App\Notifications\Tenant\ConversationReplied;
use Throwable;

/**
 * Alerts the owner of a conversation when the customer writes back.
 *
 * Hangs off `ConversationReceived`, the single event every channel reaches
 * through `ConversationService::receive()`. That is deliberate: a reply
 * arriving on a provider webhook — WhatsApp, Telegram, Meta, email — and one
 * typed into the web chat widget are the same event here, so neither channel
 * can quietly skip the alert.
 *
 * Only the assignee is told. Notifying a whole team on every inbound message
 * turns the bell into noise people stop reading, and an unassigned
 * conversation has nobody to tell — the sidebar's unread count is what surfaces
 * those.
 *
 * Failures are reported and swallowed. The customer's message is already
 * stored by the time this runs; a mail outage must not turn a delivered
 * message into a failed webhook that the provider then retries.
 */
class NotifyConversationReply
{
    public function handle(ConversationReceived $event): void
    {
        // Outbound replies and internal notes also pass through the inbox, and
        // neither is a customer getting back to you.
        if ($event->message->direction !== 'inbound') {
            return;
        }

        $assignee = $event->conversation->assignee;

        if (! $assignee) {
            return;
        }

        try {
            $assignee->notify(new ConversationReplied(
                $event->conversation->loadMissing('contact'),
                $event->message,
            ));
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
