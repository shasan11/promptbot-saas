<?php

namespace App\Services\Workforce;

use App\Models\Setting;
use App\Models\Workforce\Shift;
use App\Models\Workforce\TimeOffRequest;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class WorkforceSchedule
{
    public const ROUTING_SETTING = 'workforce_routing';

    public function requiresShift(): bool
    {
        return (bool) (Setting::where('key', self::ROUTING_SETTING)->value('value')['only_assign_on_shift'] ?? false);
    }

    public function availableIds(array $agents): array
    {
        if ($agents === []) {
            return [];
        }
        $now = CarbonImmutable::now('UTC');
        $shifts = Shift::whereIn('user_id', $agents)->where('status', 'scheduled')
            ->where('starts_at', '<=', $now)->where('ends_at', '>', $now)->get();
        $leave = TimeOffRequest::whereIn('user_id', $agents)->where('status', 'approved')
            ->whereDate('starts_on', '<=', $now->addDay()->toDateString())
            ->whereDate('ends_on', '>=', $now->subDay()->toDateString())->get()->groupBy('user_id');

        return $shifts->reject(function (Shift $shift) use ($leave, $now): bool {
            $today = $now->setTimezone($shift->timezone)->toDateString();

            return $leave->get($shift->user_id, collect())->contains(
                fn (TimeOffRequest $request) => $request->starts_on <= $today && $request->ends_on >= $today,
            );
        })->pluck('user_id')->unique()->values()->all();
    }

    public function cancelOverlaps(TimeOffRequest $leave): int
    {
        $start = CarbonImmutable::parse($leave->starts_on, 'UTC');
        $end = CarbonImmutable::parse($leave->ends_on, 'UTC')->addDay();
        $canceled = 0;
        Shift::where('user_id', $leave->user_id)->where('status', 'scheduled')
            ->where('starts_at', '<', $end->addDay())->where('ends_at', '>', $start->subDay())
            ->lockForUpdate()->eachById(function (Shift $shift) use ($leave, &$canceled): void {
                $starts = CarbonImmutable::parse($leave->starts_on, $shift->timezone)->startOfDay()->utc();
                $ends = CarbonImmutable::parse($leave->ends_on, $shift->timezone)->addDay()->startOfDay()->utc();
                if (CarbonImmutable::parse($shift->starts_at, 'UTC')->lt($ends) && CarbonImmutable::parse($shift->ends_at, 'UTC')->gt($starts)) {
                    $shift->update(['status' => 'canceled']);
                    $canceled++;
                }
            });

        return $canceled;
    }

    public function copyWeek(string $date, int $actor): int
    {
        $first = CarbonImmutable::parse($date, 'UTC')->startOfWeek(CarbonInterface::MONDAY);
        $last = $first->addWeek();

        return DB::transaction(function () use ($first, $last, $actor): int {
            Setting::firstOrCreate(['key' => self::ROUTING_SETTING], ['value' => ['only_assign_on_shift' => false]]);
            Setting::where('key', self::ROUTING_SETTING)->lockForUpdate()->first();
            $copied = 0;
            Shift::where('status', 'scheduled')->where('starts_at', '>=', $first->subDay())
                ->where('starts_at', '<', $last->addDay())->eachById(function (Shift $shift) use ($first, $last, $actor, &$copied): void {
                    $from = CarbonImmutable::parse($shift->starts_at, 'UTC')->setTimezone($shift->timezone);
                    if ($from->toDateString() < $first->toDateString() || $from->toDateString() >= $last->toDateString()) {
                        return;
                    }
                    $until = CarbonImmutable::parse($shift->ends_at, 'UTC')->setTimezone($shift->timezone);
                    $identity = [
                        'user_id' => $shift->user_id, 'timezone' => $shift->timezone,
                        'starts_at' => $from->addWeek()->utc()->toDateTimeString(), 'ends_at' => $until->addWeek()->utc()->toDateTimeString(),
                    ];
                    if (! Shift::where($identity)->where('status', 'scheduled')->exists()) {
                        Shift::create($identity + ['notes' => $shift->notes, 'status' => 'scheduled', 'created_by' => $actor]);
                        $copied++;
                    }
                });

            return $copied;
        }, 3);
    }
}
