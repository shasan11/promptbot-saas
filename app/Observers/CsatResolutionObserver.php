<?php

namespace App\Observers;

use App\Models\Inbox\Conversation;
use App\Models\Ticket\Ticket;
use App\Models\Ticket\TicketStatus;
use App\Services\Experience\CsatService;

class CsatResolutionObserver
{
    public function updated(Conversation|Ticket $resource): void
    {
        $resolved = $resource instanceof Conversation
            ? $resource->wasChanged('status') && $resource->status === 'resolved'
            : $resource->wasChanged('status_id')
                && TicketStatus::find($resource->status_id)?->category === 'resolved'
                && TicketStatus::find($resource->getOriginal('status_id'))?->category !== 'resolved';

        if ($resolved) {
            app(CsatService::class)->sendFor($resource);
        }
    }
}
