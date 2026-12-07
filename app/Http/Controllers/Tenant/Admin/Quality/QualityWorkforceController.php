<?php

namespace App\Http\Controllers\Tenant\Admin\Quality;

use App\Http\Controllers\Controller;
use App\Models\Quality\CoachingSession;
use App\Models\Quality\QaScorecard;
use App\Models\User;
use App\Services\Workforce\WorkforceSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class QualityWorkforceController extends Controller
{
    public function quality(Request $request): Response
    {
        abort_unless($request->user('tenant')->can('quality.view'), 403);
        $reviews = DB::table('qa_reviews')
            ->join('qa_scorecards', 'qa_scorecards.id', '=', 'qa_reviews.qa_scorecard_id')
            ->join('users as agents', 'agents.id', '=', 'qa_reviews.agent_id')
            ->join('users as reviewers', 'reviewers.id', '=', 'qa_reviews.reviewer_id')
            ->select('qa_reviews.*', 'agents.name as agent_name', 'reviewers.name as reviewer_name',
                'qa_scorecards.name as scorecard_name', 'qa_scorecards.version as scorecard_version')
            ->latest('reviewed_at')->get();
        $coaching = CoachingSession::join('users as agents', 'agents.id', '=', 'coaching_sessions.agent_id')
            ->latest('coaching_sessions.created_at')->get(['coaching_sessions.*', 'agents.name as agent_name']);

        return Inertia::render('Tenant/Admin/Quality/Index', [
            'scorecards' => QaScorecard::current()->latest()->get(),
            'reviews' => $reviews, 'coaching' => $coaching,
            'users' => $this->agents(),
        ]);
    }

    public function workforce(Request $request, WorkforceSchedule $schedule): Response
    {
        $actor = $request->user('tenant');
        abort_unless($actor->can('workforce.view'), 403);
        $canManage = $actor->can('workforce.manage');
        $shifts = DB::table('workforce_shifts')->join('users', 'users.id', '=', 'workforce_shifts.user_id')
            ->select('workforce_shifts.*', 'users.name as user_name')->orderByDesc('starts_at')->get()
            ->map(function ($shift) {
                $shift->starts_local = CarbonImmutable::parse($shift->starts_at, 'UTC')->setTimezone($shift->timezone)->format('Y-m-d\TH:i');
                $shift->ends_local = CarbonImmutable::parse($shift->ends_at, 'UTC')->setTimezone($shift->timezone)->format('Y-m-d\TH:i');

                return $shift;
            });
        $leave = DB::table('time_off_requests')->join('users', 'users.id', '=', 'time_off_requests.user_id')
            ->when(! $canManage, fn ($items) => $items->where(fn ($query) => $query->where('user_id', $actor->id)->orWhere('time_off_requests.status', 'approved')))
            ->latest('time_off_requests.created_at')->get([
                'time_off_requests.public_uuid', 'user_id', 'users.name as user_name', 'starts_on', 'ends_on', 'type',
                'time_off_requests.status', 'reviewed_by', 'reviewed_at',
            ]);
        foreach ($leave as $request) {
            if (! $canManage && $request->user_id !== $actor->id) {
                $request->type = null;
            }
        }

        return Inertia::render('Tenant/Admin/Workforce/Index', [
            'shifts' => $shifts, 'timeOff' => $leave,
            'users' => $canManage ? $this->agents() : [],
            'onlyAssignOnShift' => $schedule->requiresShift(),
        ]);
    }

    private function agents(): \Illuminate\Support\Collection
    {
        return User::where('status', 'active')->orderBy('name')->get(['id', 'name']);
    }
}
