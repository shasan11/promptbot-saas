<?php

namespace App\Http\Controllers\Tenant\Admin\Workforce;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Tenant\Admin\Concerns\ManagesModuleRecords;
use App\Http\Requests\Tenant\Workforce\ShiftRequest;
use App\Models\Setting;
use App\Models\Workforce\Shift;
use App\Services\Tenant\TenantAuditLogService;
use App\Services\Workforce\WorkforceSchedule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ShiftController extends Controller
{
    use ManagesModuleRecords;

    public function store(ShiftRequest $request): RedirectResponse
    {
        return $this->createRecord(Shift::class, $request->payload() + [
            'created_by' => $request->user('tenant')->id, 'status' => 'scheduled',
        ], 'workforce.shift_created', 'Shift scheduled.');
    }

    public function update(ShiftRequest $request, Shift $shift): RedirectResponse
    {
        return DB::transaction(function () use ($request, $shift): RedirectResponse {
            $locked = Shift::lockForUpdate()->findOrFail($shift->id);
            if ($locked->status !== 'scheduled') {
                throw ValidationException::withMessages(['resource' => 'A canceled shift cannot be edited.']);
            }

            return $this->changeRecord($locked, $request->payload(), 'workforce.shift_updated', 'Shift saved.');
        });
    }

    public function destroy(Request $request, Shift $shift): RedirectResponse
    {
        abort_unless($request->user('tenant')->can('workforce.manage'), 403);

        return $this->changeRecord($shift, ['status' => 'canceled'], 'workforce.shift_canceled', 'Shift canceled.');
    }

    public function copyWeek(Request $request, WorkforceSchedule $schedule): RedirectResponse
    {
        $actor = $request->user('tenant');
        abort_unless($actor->can('workforce.manage'), 403);
        $data = $request->validate(['week_start' => ['required', 'date_format:Y-m-d']]);
        $count = DB::transaction(function () use ($data, $actor, $schedule): int {
            $count = $schedule->copyWeek($data['week_start'], $actor->id);
            app(TenantAuditLogService::class)->record('workforce.week_copied', $actor, 'Workforce shifts copied to the following week.',
                metadata: ['week_start' => $data['week_start'], 'count' => $count]);

            return $count;
        }, 3);

        return back()->with('status', "{$count} shifts copied to the following week.");
    }

    public function updateRouting(Request $request): RedirectResponse
    {
        $actor = $request->user('tenant');
        abort_unless($actor->can('workforce.manage'), 403);
        $data = $request->validate(['only_assign_on_shift' => ['required', 'boolean']]);
        DB::transaction(function () use ($actor, $data): void {
            $setting = Setting::firstOrCreate(['key' => WorkforceSchedule::ROUTING_SETTING], ['value' => ['only_assign_on_shift' => false]]);
            $setting = Setting::lockForUpdate()->findOrFail($setting->id);
            $before = $setting->value;
            $setting->update(['value' => $data]);
            app(TenantAuditLogService::class)->record('workforce.routing_updated', $actor, 'Workforce routing settings saved.', $setting,
                oldValues: $before, newValues: $data);
        });

        return back()->with('status', 'Shift routing settings saved.');
    }
}
