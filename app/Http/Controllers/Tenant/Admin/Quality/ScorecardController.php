<?php

namespace App\Http\Controllers\Tenant\Admin\Quality;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Tenant\Admin\Concerns\ManagesModuleRecords;
use App\Http\Requests\Tenant\Quality\ScorecardRequest;
use App\Models\Quality\QaScorecard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ScorecardController extends Controller
{
    use ManagesModuleRecords;

    public function store(ScorecardRequest $request): RedirectResponse
    {
        return $this->createRecord(QaScorecard::class, $request->payload(), 'qa.scorecard_created', 'QA scorecard created.');
    }

    public function update(ScorecardRequest $request, QaScorecard $scorecard): RedirectResponse
    {
        $data = $request->payload();
        DB::transaction(function () use ($scorecard, $data): void {
            $old = QaScorecard::lockForUpdate()->findOrFail($scorecard->id);
            $this->authorizeCurrent($old);
            $series = $old->series_uuid ?? $old->public_uuid;
            $new = QaScorecard::create($data + ['series_uuid' => $series, 'version' => $old->version + 1, 'active' => $old->active]);
            $oldValues = $old->only(['name', 'criteria', 'passing_score', 'version']);
            $old->update(['series_uuid' => $series, 'active' => false]);
            $this->recordChange($new, 'qa.scorecard_updated', 'QA scorecard version created.', $oldValues,
                $new->only(['name', 'criteria', 'passing_score', 'version']), ['previous_version' => $old->public_uuid]);
        });

        return back()->with('status', 'New scorecard version saved.');
    }

    public function toggle(Request $request, QaScorecard $scorecard): RedirectResponse
    {
        abort_unless($request->user('tenant')->can('quality.manage'), 403);

        return DB::transaction(function () use ($request, $scorecard): RedirectResponse {
            $locked = QaScorecard::lockForUpdate()->findOrFail($scorecard->id);
            $this->authorizeCurrent($locked);

            return $this->changeActive($request, $locked, 'quality.manage', 'qa.scorecard_toggled');
        });
    }

    public function destroy(Request $request, QaScorecard $scorecard): RedirectResponse
    {
        return $this->removeRecord($request, $scorecard, 'quality.manage', 'qa.scorecard_deleted', 'QA scorecard removed.', $this->authorizeCurrent(...));
    }

    private function authorizeCurrent(QaScorecard $scorecard): void
    {
        if (! QaScorecard::current()->whereKey($scorecard->id)->exists()) {
            throw ValidationException::withMessages(['resource' => 'Open the current scorecard version to manage it.']);
        }
    }
}
