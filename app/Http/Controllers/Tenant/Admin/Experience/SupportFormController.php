<?php

namespace App\Http\Controllers\Tenant\Admin\Experience;

use App\Http\Controllers\Controller;
use App\Models\Team;
use App\Services\Experience\SupportFormService;
use App\Services\Tenancy\TenantStorageService;
use App\Services\Tenant\TenantAuditLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class SupportFormController extends Controller
{
    use ManagesExperienceRecords;

    public function __construct(private SupportFormService $forms, private TenantAuditLogService $audit) {}

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeManagement($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'alpha_dash:ascii', 'max:100', 'unique:support_forms,slug'],
            'description' => ['nullable', 'string'],
        ]);
        $uuid = (string) Str::uuid();
        DB::transaction(function () use ($request, $data, $uuid): void {
            $id = DB::table('support_forms')->insertGetId($data + [
                'public_uuid' => $uuid, 'created_by' => $request->user('tenant')->id, 'active' => true,
                'settings' => json_encode(['success_message' => 'Thanks. Your request has been received.']),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->saveFields($id, SupportFormService::DEFAULT_FIELDS);
            $this->audit->record('support_form.created', description: 'Support form created.', subjectType: 'support_form', subjectLabel: $uuid);
        });

        return back()->with('status', 'Support form created.');
    }

    public function edit(Request $request, string $form): Response
    {
        $this->authorizeManagement($request);
        $record = $this->find($form);
        $settings = json_decode($record->settings ?? '{}', true) ?? [];

        return Inertia::render('Tenant/Admin/Experience/FormEdit', [
            'form' => [
                'public_uuid' => $record->public_uuid, 'name' => $record->name, 'slug' => $record->slug,
                'description' => $record->description, 'active' => (bool) $record->active,
                'success_message' => $settings['success_message'] ?? 'Your request has been received.',
                'default_team_id' => $record->default_team_id,
            ],
            'fields' => $this->forms->fields($record->id),
            'teams' => Team::where('status', 'active')->orderBy('name')->get(['id', 'name']),
            'mappings' => SupportFormService::MAPPINGS,
            'types' => SupportFormService::TYPES,
        ]);
    }

    public function update(Request $request, string $form): RedirectResponse
    {
        $this->authorizeManagement($request);
        $record = $this->find($form);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'active' => ['required', 'boolean'],
            'default_team_id' => ['nullable', 'integer', Rule::exists('teams', 'id')->where('status', 'active')],
            'success_message' => ['required', 'string', 'max:2000'],
            'fields' => ['present', 'array', 'list', 'max:40'],
            'fields.*.key' => ['required', 'string', 'distinct', 'max:80', 'regex:/^[a-z][a-z0-9_-]*$/', 'not_in:constructor,prototype'],
            'fields.*.label' => ['required', 'string', 'max:255'],
            'fields.*.type' => ['required', Rule::in([...SupportFormService::TYPES, 'number'])],
            'fields.*.required' => ['required', 'boolean'],
            'fields.*.options' => ['required_if:fields.*.type,select', 'nullable', 'array', 'list', 'max:100'],
            'fields.*.options.*' => ['required', 'string', 'max:255'],
            'fields.*.help_text' => ['nullable', 'string', 'max:2000'],
            'fields.*.mapping' => ['nullable', Rule::in(array_keys(SupportFormService::MAPPINGS))],
        ]);

        $used = [];
        foreach ($data['fields'] as $index => $field) {
            $mapping = $field['mapping'] ?? null;
            if (! $mapping) {
                continue;
            }
            if (isset($used[$mapping]) || in_array($field['type'], ['checkbox', 'file', 'date', 'number'], true)) {
                throw ValidationException::withMessages(["fields.{$index}.mapping" => 'Choose an unused mapping for a text, email, or select field.']);
            }
            $used[$mapping] = true;
        }

        DB::transaction(function () use ($record, $data): void {
            $table = DB::table('support_forms')->where('id', $record->id);
            $current = (clone $table)->lockForUpdate()->first();
            $settings = json_decode($current->settings ?? '{}', true) ?? [];
            $settings['success_message'] = $data['success_message'];
            $updates = [
                'name' => $data['name'], 'description' => $data['description'] ?? null,
                'active' => $data['active'], 'default_team_id' => $data['default_team_id'] ?? null,
                'settings' => json_encode($settings, JSON_THROW_ON_ERROR), 'updated_at' => now(),
            ];
            $table->update($updates);
            $before = $this->forms->fields($record->id)->all();
            $removed = $this->saveFields($record->id, $data['fields']);
            $this->auditExperience('support_form', 'updated', $record->public_uuid,
                array_intersect_key((array) $current, $updates) + ['fields' => array_map(fn ($field) => (array) $field, $before)],
                $updates + ['fields' => $data['fields']], ['field_count' => count($data['fields']), 'removed_count' => $removed]);
        });

        return back()->with('status', 'Support form saved.');
    }

    public function toggle(Request $request, string $form): RedirectResponse
    {
        return $this->toggleExperience($request, 'support_forms', $form, 'support_form');
    }

    public function destroy(Request $request, string $form, TenantStorageService $storage): RedirectResponse
    {
        $this->authorizeManagement($request);
        $confirmed = $request->validate(['confirm_submissions' => ['sometimes', 'boolean']]);
        $paused = DB::transaction(function () use ($form, $confirmed, $storage): bool {
            $query = DB::table('support_forms')->where('public_uuid', $form);
            $record = (clone $query)->lockForUpdate()->first();
            abort_unless($record, 404);
            $submissions = DB::table('support_form_submissions')->where('support_form_id', $record->id);
            $count = (clone $submissions)->count();
            if ($count && ! ($confirmed['confirm_submissions'] ?? false)) {
                $query->update(['active' => false, 'updated_at' => now()]);
                $this->auditExperience('support_form', 'paused', $form, ['active' => (bool) $record->active], ['active' => false], ['submissions' => $count]);

                return true;
            }
            $directory = $storage->path('support-form-attachments');
            $files = DB::table('support_form_attachments')->whereIn('support_form_submission_id', $submissions->select('id'))->pluck('public_uuid');
            $query->delete();
            $this->auditExperience('support_form', 'deleted', $form, metadata: ['submissions' => $count]);
            DB::afterCommit(function () use ($files, $directory): void {
                File::delete($files->filter(fn ($uuid) => Str::isUuid($uuid))->map(fn ($uuid) => $directory.DIRECTORY_SEPARATOR.$uuid)->all());
            });

            return false;
        });

        return back()->with('status', $paused ? 'Form paused. Confirm permanent deletion to remove its submissions.' : 'Form deleted.');
    }

    public function submissions(Request $request, string $form): Response
    {
        $this->authorizeSubmissions($request);
        $record = $this->find($form);
        $submissions = DB::table('support_form_submissions as submissions')
            ->leftJoin('tickets', 'tickets.id', '=', 'submissions.ticket_id')
            ->leftJoin('contacts', 'contacts.id', '=', 'submissions.contact_id')
            ->where('submissions.support_form_id', $record->id)
            ->orderByDesc('submissions.submitted_at')->orderByDesc('submissions.id')
            ->paginate(25, [
                'submissions.public_uuid', 'submissions.status', 'submissions.submitted_at', 'submissions.payload',
                'tickets.public_uuid as ticket_uuid', 'tickets.ticket_number',
                'contacts.public_uuid as contact_uuid', 'contacts.display_name as contact_name',
            ])->through(function ($submission) {
                $submission->payload = json_decode($submission->payload, true) ?? [];

                return $submission;
            });

        return Inertia::render('Tenant/Admin/Experience/FormSubmissions', [
            'form' => ['public_uuid' => $record->public_uuid, 'name' => $record->name],
            'labels' => $this->forms->fields($record->id)->pluck('label', 'key'),
            'submissions' => $submissions,
        ]);
    }

    public function download(Request $request, string $form, string $attachment, TenantStorageService $storage): BinaryFileResponse
    {
        $this->authorizeSubmissions($request);
        $record = $this->find($form);
        $file = DB::table('support_form_attachments as attachments')
            ->join('support_form_submissions as submissions', 'submissions.id', '=', 'attachments.support_form_submission_id')
            ->where('submissions.support_form_id', $record->id)
            ->where('attachments.public_uuid', $attachment)->first(['attachments.original_filename']);
        abort_unless($file && Str::isUuid($attachment), 404);
        $path = $storage->path('support-form-attachments/'.$attachment);
        abort_unless(is_file($path), 404);

        return response()->download($path, $file->original_filename, [
            'Content-Type' => 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function saveFields(int $form, array $fields): int
    {
        $rows = [];
        foreach ($fields as $order => $field) {
            $rows[] = [
                'support_form_id' => $form, 'key' => $field['key'], 'label' => $field['label'],
                'type' => $field['type'], 'required' => $field['required'], 'display_order' => $order,
                'options' => $field['type'] === 'select' ? json_encode(array_values(array_unique($field['options'])), JSON_THROW_ON_ERROR) : null,
                'help_text' => $field['help_text'] ?? null, 'mapping' => $field['mapping'] ?? null,
            ];
        }
        $table = DB::table('support_form_fields');
        $removed = (clone $table)->where('support_form_id', $form)->whereNotIn('key', array_column($rows, 'key'))->delete();
        if ($rows) {
            $table->upsert($rows, ['support_form_id', 'key'], ['label', 'type', 'required', 'display_order', 'options', 'help_text', 'mapping']);
        }

        return $removed;
    }

    private function find(string $uuid): object
    {
        $record = DB::table('support_forms')->where('public_uuid', $uuid)->first();
        abort_unless($record, 404);

        return $record;
    }

    private function authorizeManagement(Request $request): void
    {
        abort_unless($request->user('tenant')->can('experience.manage'), 403);
    }

    private function authorizeSubmissions(Request $request): void
    {
        $actor = $request->user('tenant');
        abort_unless($actor->can('experience.view') && $actor->can('tickets.view') && $actor->can('customers.view'), 403);
    }
}
