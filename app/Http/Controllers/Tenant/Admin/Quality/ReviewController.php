<?php

namespace App\Http\Controllers\Tenant\Admin\Quality;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Tenant\Admin\Concerns\ManagesModuleRecords;
use App\Http\Requests\Tenant\Quality\ReviewRequest;
use App\Models\Quality\QaReview;
use App\Models\Quality\QaScorecard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReviewController extends Controller
{
    use ManagesModuleRecords;

    public function store(ReviewRequest $request): RedirectResponse
    {
        $data = $request->payload();

        return DB::transaction(function () use ($data, $request): RedirectResponse {
            if (! QaScorecard::current()->whereKey($data['qa_scorecard_id'])->where('active', true)->lockForUpdate()->first()) {
                throw ValidationException::withMessages(['qa_scorecard_id' => 'Choose an active scorecard.']);
            }

            return $this->createRecord(QaReview::class, $data + [
                'reviewer_id' => $request->user('tenant')->id, 'status' => 'completed', 'reviewed_at' => now(),
            ], 'qa.review_created', 'QA review recorded.');
        });
    }

    public function update(ReviewRequest $request, QaReview $review): RedirectResponse
    {
        $data = Arr::except($request->payload(), ['qa_scorecard_id']);

        return $this->changeRecord($review, $data, 'qa.review_updated', 'QA review saved.');
    }

    public function destroy(Request $request, QaReview $review): RedirectResponse
    {
        return $this->removeRecord($request, $review, 'quality.manage', 'qa.review_deleted', 'QA review deleted.');
    }
}
