<?php

namespace App\Services\Sla;

use App\Models\Inbox\Conversation;
use App\Models\Sla\SlaInstance;
use App\Models\Sla\SlaPolicy;
use App\Models\Ticket\Ticket;
use App\Services\Automation\ConditionEvaluator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class SlaService
{
    public function __construct(private readonly BusinessTimeCalculator $time, private readonly ConditionEvaluator $conditions) {}

    public function start(Model $resource): ?SlaInstance
    {
        if (! $resource instanceof Conversation && ! $resource instanceof Ticket) {
            return null;
        }

        return DB::transaction(function () use ($resource): ?SlaInstance {
            $identity = ['resource_type' => $this->type($resource), 'resource_id' => $resource->id];
            $existing = SlaInstance::where($identity)->first();
            if ($existing) {
                return $existing;
            }

            $priority = $resource->priority ?? 'normal';
            $context = [
                'resource' => ['type' => $identity['resource_type'], 'priority' => $priority, 'channel_id' => $resource->channel_id, 'team_id' => $resource->team_id],
                'customer' => ['id' => $resource->contact?->id, 'status' => $resource->contact?->status, 'company_id' => $resource->company_id],
            ];
            $policy = SlaPolicy::where('active', true)->orderBy('priority')->orderBy('id')->get()
                ->first(fn (SlaPolicy $candidate) => $this->conditions->matches($candidate->conditions ?? [], $context));
            if (! $policy) {
                return null;
            }
            $policy = SlaPolicy::whereKey($policy->id)->where('active', true)->lockForUpdate()->first();
            if (! $policy || ! $this->conditions->matches($policy->conditions ?? [], $context)) {
                return null;
            }

            $targets = $policy->targets[$priority] ?? $policy->targets['normal'] ?? [];
            $calendar = $policy->calendar_mode === 'business_hours' ? $policy->businessHours : null;
            $now = now();
            $deadline = fn (string $target) => isset($targets[$target]) ? $this->time->addMinutes($now, (int) $targets[$target], $calendar) : null;

            return SlaInstance::firstOrCreate($identity, [
                'sla_policy_id' => $policy->id, 'priority' => $priority, 'state' => 'healthy', 'started_at' => $now,
                'first_response_due_at' => $deadline('first_response'), 'next_response_due_at' => $deadline('next_response'),
                'resolution_due_at' => $deadline('resolution'),
                'policy_settings' => ['pause_statuses' => $policy->pause_statuses ?? [], 'approaching_percentage' => $policy->approaching_percentage],
            ]);
        }, 3);
    }

    public function fulfillFirstResponse(Model $resource): void
    {
        SlaInstance::where('resource_type', $this->type($resource))->where('resource_id', $resource->id)
            ->whereNull('first_response_fulfilled_at')->update(['first_response_fulfilled_at' => now()]);
    }

    public function fulfillResolution(Model $resource): void
    {
        SlaInstance::where('resource_type', $this->type($resource))->where('resource_id', $resource->id)
            ->update(['resolution_fulfilled_at' => now(), 'state' => 'fulfilled']);
    }

    public function evaluate(): int
    {
        $changed = 0;
        SlaInstance::with('policy')->whereNotIn('state', ['fulfilled'])->eachById(function (SlaInstance $instance) use (&$changed): void {
            $resource = $instance->resource_type === 'conversation'
                ? Conversation::find($instance->resource_id) : Ticket::find($instance->resource_id);
            if (! $resource) {
                return;
            }

            $settings = $instance->policy_settings ?? [
                'pause_statuses' => $instance->policy?->pause_statuses ?? [],
                'approaching_percentage' => $instance->policy?->approaching_percentage ?? 80,
            ];
            $status = $resource instanceof Ticket ? $resource->status?->category : $resource->status;
            $pause = in_array($status, $settings['pause_statuses'], true);
            if ($pause && ! $instance->paused_at) {
                $instance->update(['paused_at' => now()]);
                $changed++;

                return;
            }
            if (! $pause && $instance->paused_at) {
                $seconds = $instance->paused_at->diffInSeconds(now());
                $instance->update([
                    'paused_seconds' => $instance->paused_seconds + $seconds, 'paused_at' => null,
                    'first_response_due_at' => $instance->first_response_due_at?->addSeconds($seconds),
                    'next_response_due_at' => $instance->next_response_due_at?->addSeconds($seconds),
                    'resolution_due_at' => $instance->resolution_due_at?->addSeconds($seconds),
                ]);
                $changed++;
            }
            if ($instance->paused_at) {
                return;
            }

            $nearest = collect([
                $instance->first_response_fulfilled_at ? null : $instance->first_response_due_at,
                $instance->resolution_fulfilled_at ? null : $instance->resolution_due_at,
            ])->filter()->sort()->first();
            if (! $nearest) {
                if ($instance->resolution_fulfilled_at) {
                    $instance->update(['state' => 'fulfilled']);
                }

                return;
            }
            if (now()->gte($nearest)) {
                $instance->update(['state' => 'breached', 'breached_at' => $instance->breached_at ?? now()]);
                $changed++;

                return;
            }

            $total = max(1, $instance->started_at->diffInSeconds($nearest));
            $elapsed = $instance->started_at->diffInSeconds(now());
            $state = ($elapsed / $total * 100) >= $settings['approaching_percentage'] ? 'approaching' : 'healthy';
            if ($state !== $instance->state) {
                $instance->update(['state' => $state]);
                $changed++;
            }
        }, 200);

        return $changed;
    }

    private function type(Model $resource): string
    {
        return $resource instanceof Conversation ? 'conversation' : 'ticket';
    }
}
