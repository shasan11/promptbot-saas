<?php

namespace App\Http\Controllers\Tenant\Admin\Quality;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Tenant\Admin\Concerns\ManagesModuleRecords;
use App\Http\Requests\Tenant\Quality\CoachingSessionRequest;
use App\Models\Quality\CoachingSession;
use App\Models\Quality\QaReview;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CoachingController extends Controller
{
    use ManagesModuleRecords;

    public function store(CoachingSessionRequest $request, QaReview $review): RedirectResponse
    {
        return DB::transaction(function () use ($request, $review): RedirectResponse {
            $source = QaReview::lockForUpdate()->findOrFail($review->id);
            $data = $request->validated();
            if (isset($data['scheduled_at'])) {
                $data['scheduled_at'] = CarbonImmutable::parse($data['scheduled_at'])->utc()->toDateTimeString();
            }

            return $this->createRecord(CoachingSession::class, $data + [
                'qa_review_id' => $source->id, 'agent_id' => $source->agent_id, 'coach_id' => $request->user('tenant')->id,
            ], 'qa.coaching_created', 'Coaching session recorded.');
        });
    }

    public function complete(Request $request, CoachingSession $session): RedirectResponse
    {
        abort_unless($request->user('tenant')->can('quality.manage'), 403);

        return DB::transaction(function () use ($session): RedirectResponse {
            $session = CoachingSession::lockForUpdate()->findOrFail($session->id);
            if ($session->completed_at) {
                return back()->with('status', 'Coaching session already completed.');
            }

            return $this->changeRecord($session, ['completed_at' => now()], 'qa.coaching_completed', 'Coaching session completed.');
        });
    }
}
