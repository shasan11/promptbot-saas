<?php

namespace App\Http\Controllers\Tenant\Admin\Experience;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\Experience\ContactListRequest;
use App\Models\Customer\Contact;
use App\Services\Customer\ContactCsvExport;
use App\Services\Customer\ContactCsvImport;
use App\Services\Customer\ContactListMembership;
use App\Services\Customer\SegmentEvaluator;
use App\Services\Tenant\TenantAuditLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ContactListController extends Controller
{
    use ManagesExperienceRecords;

    public function __construct(private ContactListMembership $memberships, private TenantAuditLogService $audit) {}

    public function store(ContactListRequest $request): RedirectResponse
    {
        $actor = $request->user('tenant');
        $data = $request->validated();
        $uuid = (string) Str::uuid();
        DB::transaction(function () use ($data, $actor, $uuid): void {
            DB::table('contact_lists')->insert($data + ['public_uuid' => $uuid, 'created_by' => $actor->id, 'created_at' => now(), 'updated_at' => now()]);
            $this->audit->record('contact_list.created', $actor, 'Contact list created.', subjectType: 'contact_list', subjectLabel: $uuid);
        });

        return back()->with('status', 'Contact list created.');
    }

    public function update(ContactListRequest $request, string $list): RedirectResponse
    {
        $data = $request->validated() + ['description' => null];
        DB::transaction(function () use ($list, $data): void {
            $query = DB::table('contact_lists')->where('public_uuid', $list);
            $record = (clone $query)->lockForUpdate()->first();
            abort_unless($record, 404);
            $query->update($data + ['updated_at' => now()]);
            $this->auditExperience('contact_list', 'updated', $list, ['name' => $record->name, 'description' => $record->description], $data);
        });

        return back()->with('status', 'Contact list saved.');
    }

    public function toggle(Request $request, string $list): RedirectResponse
    {
        return $this->toggleExperience($request, 'contact_lists', $list, 'contact_list');
    }

    public function destroy(Request $request, string $list): RedirectResponse
    {
        return $this->deleteExperience($request, 'contact_lists', $list, 'contact_list');
    }

    public function show(Request $request, string $list): Response
    {
        $actor = $request->user('tenant');
        abort_unless($actor->can('experience.view') && $actor->can('customers.view'), 403);
        $record = $this->memberships->find($list);

        return Inertia::render('Tenant/Admin/Experience/ListShow', [
            'list' => $record,
            'contacts' => $this->memberships->contacts($record)->orderBy('display_name')->orderBy('id')->paginate(25, ['public_uuid', 'display_name', 'email', 'status']),
            'segments' => $actor->can('experience.manage') && $actor->can('customers.update') ? SegmentEvaluator::activeOptions() : [],
        ]);
    }

    public function export(Request $request, string $list, ContactCsvExport $csv): StreamedResponse
    {
        $actor = $request->user('tenant');
        abort_unless($actor->can('experience.view') && $actor->can('customers.view') && $actor->can('customers.export'), 403);

        return $csv->download($this->memberships->contacts($this->memberships->find($list)), "contact-list-{$list}.csv");
    }

    public function contact(Request $request, Contact $contact): RedirectResponse
    {
        $actor = $request->user('tenant');
        abort_unless($actor->can('experience.manage'), 403);
        Gate::authorize('update', $contact);
        $data = $request->validate(['list' => ['required', 'uuid'], 'action' => ['required', 'in:add,remove']]);
        $record = $this->memberships->find($data['list']);
        $adding = $data['action'] === 'add';
        abort_if($adding && ! $record->active, 422);
        $this->memberships->change($record, Contact::whereKey($contact->id), $adding, $actor);

        return back()->with('status', $adding ? 'Contact added to list.' : 'Contact removed from list.');
    }

    public function addSegment(Request $request, string $list, SegmentEvaluator $segments): RedirectResponse
    {
        $actor = $request->user('tenant');
        abort_unless($actor->can('experience.manage') && $actor->can('customers.update'), 403);
        $data = $request->validate(['segment' => ['required', 'uuid', Rule::exists('contact_segments', 'public_uuid')->where('active', true)]]);
        $record = $this->memberships->find($list);
        abort_unless($record->active, 422);
        $conditions = DB::table('contact_segments')->where('public_uuid', $data['segment'])->where('active', true)->value('conditions');
        abort_unless($conditions, 404);
        $count = $this->memberships->change($record, $segments->query(json_decode($conditions, true) ?? []), true, $actor);

        return back()->with('status', "{$count} contacts added to list.");
    }

    public function import(Request $request, string $list, ContactCsvImport $csv): RedirectResponse
    {
        $actor = $request->user('tenant');
        abort_unless($actor->can('experience.manage') && $actor->can('customers.import') && $actor->can('customers.update'), 403);
        $record = $this->memberships->find($list);
        abort_unless($record->active, 422);
        $request->validate(['file' => ['required', 'file', 'mimes:csv,txt', 'max:10240']]);
        $import = $csv->queue($request->file('file'), $actor, $record->public_uuid);
        $this->audit->record('contact_list.import_queued', $actor, 'Contact list CSV import queued.', subjectType: 'contact_list', subjectLabel: $record->public_uuid, metadata: ['import' => $import->public_uuid]);

        return back()->with('status', 'List import queued for processing.');
    }
}
