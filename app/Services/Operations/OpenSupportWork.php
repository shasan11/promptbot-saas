<?php

namespace App\Services\Operations;

use App\Models\Inbox\Conversation;
use App\Models\Operations\SupportQueue;
use App\Models\Sla\SlaInstance;
use App\Models\Sla\SlaPolicy;
use App\Models\Ticket\Ticket;
use App\Services\Tenant\TenantAuditLogService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OpenSupportWork
{
    public function ensureQueueUnused(SupportQueue $queue): void
    {
        if ($this->conversationsFor($queue)->exists() || $this->ticketsFor($queue)->exists()) {
            throw ValidationException::withMessages(['resource' => 'Open conversations or tickets still use this queue. Reassign them or pause the queue.']);
        }
    }

    public function ensureSlaUnused(SlaPolicy $policy): void
    {
        if ($this->openInstances($policy)->exists() || $this->openTickets()->where('sla_policy_id', $policy->id)->exists()) {
            throw ValidationException::withMessages(['resource' => 'Open conversations or tickets still use this SLA policy. Reassign them or pause the policy.']);
        }
    }

    public function reassignQueue(SupportQueue $source, string $destination): int
    {
        return DB::transaction(function () use ($source, $destination): int {
            $source = SupportQueue::lockForUpdate()->findOrFail($source->id);
            $target = SupportQueue::where('public_uuid', $destination)->where('active', true)->lockForUpdate()->first();
            if (! $target || $target->is($source)) {
                throw ValidationException::withMessages(['destination' => 'Choose another active queue.']);
            }
            $changes = ['support_queue_id' => $target->id, 'team_id' => $target->team_id, 'assignee_id' => null];
            $count = $this->conversationsFor($source)->update($changes) + $this->ticketsFor($source)->update($changes);
            app(TenantAuditLogService::class)->record('queue.reassigned', description: 'Open support work reassigned.', subject: $source,
                subjectLabel: $source->public_uuid, metadata: ['destination' => $target->public_uuid, 'count' => $count]);

            return $count;
        }, 3);
    }

    public function reassignSla(SlaPolicy $source, string $destination): int
    {
        return DB::transaction(function () use ($source, $destination): int {
            $source = SlaPolicy::lockForUpdate()->findOrFail($source->id);
            $target = SlaPolicy::where('public_uuid', $destination)->where('active', true)->lockForUpdate()->first();
            if (! $target || $target->is($source)) {
                throw ValidationException::withMessages(['destination' => 'Choose another active SLA policy.']);
            }
            $instances = $this->openInstances($source);
            $tickets = $this->openTickets()->where('sla_policy_id', $source->id);
            $untracked = (clone $tickets)->whereNotIn('id', (clone $instances)->where('resource_type', 'ticket')->select('resource_id'))->count();
            $tickets->update(['sla_policy_id' => $target->id]);
            $count = $instances->update(['sla_policy_id' => $target->id]) + $untracked;
            app(TenantAuditLogService::class)->record('sla.policy_reassigned', description: 'Open SLA assignments moved.', subject: $source,
                subjectLabel: $source->public_uuid, metadata: ['destination' => $target->public_uuid, 'count' => $count]);

            return $count;
        }, 3);
    }

    private function conversationsFor(SupportQueue $queue): Builder
    {
        return $this->matchingQueue($this->openConversations(), $queue);
    }

    private function ticketsFor(SupportQueue $queue): Builder
    {
        return $this->matchingQueue($this->openTickets(), $queue);
    }

    private function matchingQueue(Builder $work, SupportQueue $queue): Builder
    {
        return $work->where(function (Builder $query) use ($queue): void {
            $query->where('support_queue_id', $queue->id);
            if ($queue->team_id) {
                $query->orWhere(fn (Builder $legacy) => $legacy->whereNull('support_queue_id')->where('team_id', $queue->team_id));
            }
        });
    }

    private function openInstances(SlaPolicy $policy): Builder
    {
        return $policy->instances()->getQuery()->where(function (Builder $query): void {
            $query->where(fn (Builder $item) => $item->where('resource_type', 'conversation')->whereIn('resource_id', $this->openConversations()->select('id')))
                ->orWhere(fn (Builder $item) => $item->where('resource_type', 'ticket')->whereIn('resource_id', $this->openTickets()->select('id')));
        });
    }

    private function openConversations(): Builder
    {
        return Conversation::query()->whereNotIn('status', ['resolved', 'closed']);
    }

    private function openTickets(): Builder
    {
        return Ticket::query()->whereHas('status', fn (Builder $status) => $status->whereNotIn('category', ['resolved', 'closed']));
    }
}
