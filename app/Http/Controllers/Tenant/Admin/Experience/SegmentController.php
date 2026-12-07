<?php

namespace App\Http\Controllers\Tenant\Admin\Experience;

use App\Http\Controllers\Controller;
use App\Models\Customer\Company;
use App\Models\Customer\CustomField;
use App\Models\Customer\Tag;
use App\Services\Customer\ContactCsvExport;
use App\Services\Customer\SegmentEvaluator;
use App\Services\Tenant\TenantAuditLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SegmentController extends Controller
{
    use ManagesExperienceRecords;

    public function __construct(private SegmentEvaluator $segments, private TenantAuditLogService $audit) {}

    public function store(Request $request): RedirectResponse
    {
        $this->save($request);

        return back()->with('status', 'Dynamic segment created.');
    }

    public function update(Request $request, string $segment): RedirectResponse
    {
        $this->save($request, $segment);

        return back()->with('status', 'Segment saved.');
    }

    public function toggle(Request $request, string $segment): RedirectResponse
    {
        return $this->toggleExperience($request, 'contact_segments', $segment, 'segment');
    }

    public function destroy(Request $request, string $segment): RedirectResponse
    {
        return $this->deleteExperience($request, 'contact_segments', $segment, 'segment');
    }

    public function show(Request $request, string $segment): Response
    {
        $actor = $request->user('tenant');
        abort_unless($actor->can('experience.view') && $actor->can('customers.view'), 403);
        $record = $this->find($segment);
        $record->conditions = json_decode($record->conditions, true);
        $contacts = $this->segments->query($record->conditions ?? []);

        return Inertia::render('Tenant/Admin/Experience/SegmentShow', [
            'segment' => $record,
            'contacts' => $contacts->orderBy('display_name')->orderBy('id')->paginate(25, ['public_uuid', 'display_name', 'email', 'status']),
            'ruleOptions' => $actor->can('experience.manage') ? self::ruleOptions() : [],
        ]);
    }

    public function export(Request $request, string $segment, ContactCsvExport $csv): StreamedResponse
    {
        $actor = $request->user('tenant');
        abort_unless($actor->can('experience.view') && $actor->can('customers.view') && $actor->can('customers.export'), 403);
        $record = $this->find($segment);

        return $csv->download($this->segments->query(json_decode($record->conditions, true) ?? []), "segment-{$segment}.csv");
    }

    public static function ruleOptions(): array
    {
        return [
            'companies' => Company::orderBy('name')->get(['public_uuid', 'name']),
            'tags' => Tag::orderBy('name')->get(['public_uuid', 'name']),
            'customFields' => CustomField::where('resource_type', 'contact')->where('active', true)->orderBy('label')->get(['key', 'label']),
        ];
    }

    private function save(Request $request, ?string $uuid = null): void
    {
        $actor = $request->user('tenant');
        abort_unless($actor->can('experience.manage'), 403);
        if ($uuid !== null) {
            $this->find($uuid);
        }
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'conditions' => ['sometimes', 'array'],
        ]);
        $conditions = $data['conditions'] ?? $request->only('field', 'operator', 'value');
        if (isset($conditions['field'], $conditions['value']) && is_numeric($conditions['value'])) {
            $conditions['value'] = (string) $conditions['value'];
        }
        $conditions = $this->segments->validate($conditions);
        $data['conditions'] = json_encode($conditions, JSON_THROW_ON_ERROR);

        DB::transaction(function () use ($uuid, $data, $conditions, $actor): void {
            $table = DB::table('contact_segments');
            $data['cached_count'] = $this->segments->query($conditions)->count();
            $data['updated_at'] = now();
            $publicId = $uuid ?? (string) Str::uuid();
            if ($uuid === null) {
                $table->insert($data + ['public_uuid' => $publicId, 'created_by' => $actor->id, 'created_at' => now()]);
                $this->audit->record('segment.created', $actor, 'Segment created.', subjectType: 'contact_segment', subjectLabel: $publicId);
            } else {
                $table->where('public_uuid', $uuid);
                $before = (clone $table)->lockForUpdate()->first();
                abort_unless($before, 404);
                $table->update($data);
                $old = array_intersect_key((array) $before, $data);
                $this->audit->record('segment.updated', $actor, 'Segment updated.', oldValues: $old, newValues: $data, subjectType: 'contact_segment', subjectLabel: $publicId);
            }
        });
    }

    private function find(string $uuid): object
    {
        $record = DB::table('contact_segments')->where('public_uuid', $uuid)->first();
        abort_unless($record, 404);

        return $record;
    }
}
