<?php

namespace App\Http\Controllers\Tenant\Admin\Workforce;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Tenant\Admin\Concerns\ManagesModuleRecords;
use App\Http\Requests\Tenant\Workforce\TimeOffSubmissionRequest;
use App\Models\User;
use App\Models\Workforce\TimeOffRequest;
use App\Services\Workforce\WorkforceSchedule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TimeOffController extends Controller
{
    use ManagesModuleRecords;

    public function store(TimeOffSubmissionRequest $request): RedirectResponse
    {
        DB::transaction(function () use ($request): void {
            $leave = TimeOffRequest::create($request->validated() + ['user_id' => $request->user('tenant')->id, 'status' => 'pending']);
            $this->recordChange($leave, 'workforce.time_off_requested', 'Time off requested.', new: $leave->only(['starts_on', 'ends_on', 'status']));
        });

        return back()->with('status', 'Time off request submitted.');
    }

    public function approve(Request $request, TimeOffRequest $leave, WorkforceSchedule $schedule): RedirectResponse
    {
        return $this->review($request, $leave, 'approved', $schedule);
    }

    public function reject(Request $request, TimeOffRequest $leave, WorkforceSchedule $schedule): RedirectResponse
    {
        return $this->review($request, $leave, 'rejected', $schedule);
    }

    private function review(Request $request, TimeOffRequest $leave, string $decision, WorkforceSchedule $schedule): RedirectResponse
    {
        $actor = $request->user('tenant');
        abort_unless($actor->can('workforce.manage'), 403);
        $data = $request->validate(['cancel_overlapping_shifts' => ['sometimes', 'boolean']]);
        DB::transaction(function () use ($leave, $actor, $decision, $schedule, $data): void {
            $record = TimeOffRequest::lockForUpdate()->findOrFail($leave->id);
            if ($record->status !== 'pending') {
                throw ValidationException::withMessages(['resource' => 'This request has already been reviewed.']);
            }
            $old = $record->only(['status', 'reviewed_by', 'reviewed_at']);
            $record->update(['status' => $decision, 'reviewed_by' => $actor->id, 'reviewed_at' => now()]);
            $canceled = $decision === 'approved' && ($data['cancel_overlapping_shifts'] ?? false) ? $schedule->cancelOverlaps($record) : 0;
            DB::table('notifications')->insert([
                'id' => (string) Str::uuid(), 'type' => 'time_off_reviewed',
                'notifiable_type' => User::class, 'notifiable_id' => $record->user_id,
                'data' => json_encode([
                    'title' => 'Time off '.$decision,
                    'message' => "Your time-off request for {$record->starts_on} to {$record->ends_on} was {$decision}.",
                    'url' => route('tenant.admin.workforce.index', absolute: false),
                    'time_off' => $record->public_uuid,
                ], JSON_THROW_ON_ERROR),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->recordChange($record, "workforce.time_off_{$decision}", "Time off {$decision}.", $old,
                $record->only(['status', 'reviewed_by', 'reviewed_at']), ['canceled_shifts' => $canceled]);
        }, 3);

        return back()->with('status', "Time off {$decision}.");
    }
}
