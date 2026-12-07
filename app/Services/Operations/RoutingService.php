<?php

namespace App\Services\Operations;

use App\Models\Inbox\Conversation;
use App\Models\Operations\AssignmentRule;
use App\Models\Operations\SupportQueue;
use App\Models\Ticket\Ticket;
use App\Models\User;
use App\Services\Automation\ConditionEvaluator;
use App\Services\Workforce\WorkforceSchedule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class RoutingService
{
    public function __construct(private readonly ConditionEvaluator $conditions, private readonly WorkforceSchedule $schedule) {}

    public function route(Model $resource): void
    {
        if (! $resource instanceof Conversation && ! $resource instanceof Ticket) {
            return;
        }
        DB::transaction(function () use ($resource): void {
            $type = $resource instanceof Conversation ? 'conversation' : 'ticket';
            $context = $this->context($resource, $type);
            $requiresShift = $this->schedule->requiresShift();
            $rules = AssignmentRule::where('resource_type', $type)->where('active', true)->orderBy('priority')->orderBy('id')->get();
            foreach ($rules as $rule) {
                if (! $this->conditions->matches($rule->conditions ?? [], $context)) {
                    continue;
                }
                foreach ($rule->actions ?? [] as $action) {
                    $this->apply($resource, $action, $type, $requiresShift);
                }
                $resource->save();
                if ($rule->stop_processing) {
                    break;
                }
            }
            if ($resource->team_id || $resource->support_queue_id) {
                return;
            }

            $queue = SupportQueue::where('active', true)->orderBy('priority')->orderBy('id')->get()->first(
                fn (SupportQueue $item) => $this->acceptsChannel($item, $resource)
                    && $this->conditions->matches($item->conditions ?? [], $context),
            );
            if ($queue && $this->assignQueue($resource, $queue->id, $type, $requiresShift)) {
                $resource->save();
            }
        }, 3);
    }

    private function apply(Conversation|Ticket $resource, array $action, string $type, bool $requiresShift): void
    {
        switch ($action['type'] ?? null) {
            case 'assign_team':
                $team = $action['team_id'] ?? null;
                if ((int) $team !== (int) $resource->team_id) {
                    $resource->support_queue_id = null;
                }
                $resource->team_id = $team;
                break;
            case 'assign_user':
                $id = (int) ($action['user_id'] ?? 0);
                $resource->assignee_id = $id && (! $requiresShift || $this->schedule->availableIds([$id])) ? $id : null;
                break;
            case 'set_priority':
                $resource->priority = $action['priority'] ?? $resource->priority;
                break;
            case 'assign_queue':
                $this->assignQueue($resource, (int) ($action['queue_id'] ?? 0), $type, $requiresShift);
                break;
        }
    }

    private function assignQueue(Conversation|Ticket $resource, int $id, string $type, bool $requiresShift): bool
    {
        $queue = SupportQueue::whereKey($id)->where('active', true)->lockForUpdate()->first();
        if (! $queue || ! $this->acceptsChannel($queue, $resource)) {
            return false;
        }
        $resource->support_queue_id = $queue->id;
        $resource->team_id = $queue->team_id;
        $resource->assignee_id = $this->selectAgent($queue, $type, $requiresShift);

        return true;
    }

    private function acceptsChannel(SupportQueue $queue, Conversation|Ticket $resource): bool
    {
        return empty($queue->channel_scope) || in_array((int) $resource->channel_id, array_map('intval', $queue->channel_scope), true);
    }

    private function selectAgent(SupportQueue $queue, string $type, bool $requiresShift): ?int
    {
        if ($queue->assignment_method === 'manual' || ! $queue->team_id) {
            return null;
        }
        $agents = User::whereHas('teams', fn ($teams) => $teams->whereKey($queue->team_id))->where('status', 'active')
            ->whereHas('presence', fn ($presence) => $presence->whereIn('status', ['online', 'away']))
            ->orderBy('id')->pluck('id');
        if ($requiresShift) {
            $agents = $agents->intersect($this->schedule->availableIds($agents->all()))->values();
        }
        if ($agents->isEmpty()) {
            return null;
        }
        if ($queue->assignment_method === 'round_robin') {
            $previous = $agents->search(fn ($id) => (int) $id === (int) $queue->last_assigned_user_id);
            $agent = $agents[($previous === false ? 0 : $previous + 1) % $agents->count()];
            $queue->update(['last_assigned_user_id' => $agent]);

            return $agent;
        }
        $load = $agents->mapWithKeys(fn ($id) => [$id => $type === 'conversation'
            ? Conversation::where('assignee_id', $id)->whereIn('status', ['open', 'pending', 'waiting_on_customer'])->count()
            : Ticket::where('assignee_id', $id)->whereHas('status', fn ($status) => $status->whereNotIn('category', ['resolved', 'closed']))->count()]);

        return $load->sort()->keys()->first();
    }

    private function context(Conversation|Ticket $resource, string $type): array
    {
        return [
            'resource' => [
                'type' => $type, 'priority' => $resource->priority, 'status' => $resource instanceof Ticket ? $resource->status?->category : $resource->status,
                'channel_id' => $resource->channel_id, 'team_id' => $resource->team_id, 'assignee_id' => $resource->assignee_id,
            ],
            'customer' => [
                'id' => $resource->contact?->id, 'status' => $resource->contact?->status, 'language' => $resource->contact?->preferred_language,
                'country' => $resource->contact?->country, 'company_id' => $resource->company_id,
            ],
            'channel' => ['type' => $resource->channel?->type],
        ];
    }
}
