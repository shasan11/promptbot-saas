<?php

namespace App\Observers;

use App\Models\Ticket\Ticket;
use App\Services\Developer\OutboundWebhookService;

/**
 * Sends the `ticket.updated` outbound webhook.
 *
 * An observer rather than a call in the controller because tickets change
 * from several places: the edit form, automation actions (status, priority,
 * assignment) and merges. Each saved change produces one event.
 *
 * Only changes a subscriber would act on count. SLA bookkeeping fields and
 * metadata are left out so that background updates do not flood endpoints.
 */
class TicketWebhookObserver
{
    public const TRACKED_FIELDS = [
        'subject',
        'description',
        'contact_id',
        'company_id',
        'team_id',
        'assignee_id',
        'priority',
        'status_id',
        'category_id',
        'merged_into_id',
        'resolved_at',
        'closed_at',
    ];

    public function __construct(private readonly OutboundWebhookService $webhooks) {}

    public function updated(Ticket $ticket): void
    {
        // Routing assigns a new ticket on the same model instance in the
        // request that created it. That is part of `ticket.created`, not an
        // update.
        if ($ticket->wasRecentlyCreated) {
            return;
        }

        $changed = array_values(array_intersect(array_keys($ticket->getChanges()), self::TRACKED_FIELDS));

        if ($changed === []) {
            return;
        }

        $this->webhooks->record('ticket.updated', $ticket, [
            'ticket_number' => $ticket->ticket_number,
            'changed_fields' => $changed,
        ]);
    }
}
