<?php

namespace App\Http\Controllers\Tenant\Admin\Experience;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\Experience\SurveyRequest;
use App\Models\Channel\Channel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class SurveyController extends Controller
{
    use ManagesExperienceRecords;

    public function store(SurveyRequest $request): RedirectResponse
    {
        $this->save($request, (string) Str::uuid(), true);

        return back()->with('status', 'CSAT survey created.');
    }

    public function edit(Request $request, string $survey): Response
    {
        abort_unless($request->user('tenant')->can('experience.manage'), 403);
        $record = DB::table('csat_surveys')->where('public_uuid', $survey)->first();
        abort_unless($record, 404);
        $record->channel_uuids = $record->channel_uuids === null ? null : json_decode($record->channel_uuids, true);

        return Inertia::render('Tenant/Admin/Experience/SurveyEdit', [
            'survey' => $record,
            'channels' => Channel::orderBy('name')->get(['public_uuid', 'name']),
        ]);
    }

    public function update(SurveyRequest $request, string $survey): RedirectResponse
    {
        $this->save($request, $survey, false);

        return back()->with('status', 'CSAT survey saved.');
    }

    public function toggle(Request $request, string $survey): RedirectResponse
    {
        return $this->toggleExperience($request, 'csat_surveys', $survey, 'csat.survey');
    }

    public function destroy(Request $request, string $survey): RedirectResponse
    {
        return $this->deleteExperience($request, 'csat_surveys', $survey, 'csat.survey');
    }

    private function save(SurveyRequest $request, string $uuid, bool $creating): void
    {
        $data = $request->validated();
        if (isset($data['channel_uuids'])) {
            $data['channel_uuids'] = json_encode($data['channel_uuids'], JSON_THROW_ON_ERROR);
        }
        DB::transaction(function () use ($data, $uuid, $creating): void {
            $query = DB::table('csat_surveys');
            if ($creating) {
                $query->insert($data + ['public_uuid' => $uuid, 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
                $this->auditExperience('csat', 'survey_created', $uuid, new: $data);
            } else {
                $query->where('public_uuid', $uuid);
                $before = (clone $query)->lockForUpdate()->first();
                abort_unless($before, 404);
                $query->update($data + ['updated_at' => now()]);
                $this->auditExperience('csat', 'survey_updated', $uuid, array_intersect_key((array) $before, $data), $data);
            }
        });
    }
}
