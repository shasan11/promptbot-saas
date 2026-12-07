<?php

namespace App\Services\Experience;

use App\Models\Customer\Contact;
use App\Models\Team;
use App\Models\Ticket\Ticket;
use App\Models\Ticket\TicketStatus;
use App\Services\Automation\AutomationExecutionService;
use App\Services\Developer\OutboundWebhookService;
use App\Services\Operations\RoutingService;
use App\Services\Sla\SlaService;
use App\Services\Tenancy\TenantStorageService;
use App\Services\Tenant\TenantAuditLogService;
use App\Services\Ticket\TicketActivityService;
use App\Services\Ticket\TicketNumberService;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

class SupportFormService
{
    public const TYPES = ['text', 'textarea', 'email', 'select', 'checkbox', 'date', 'file'];

    public const MAPPINGS = [
        'contact.email' => 'Contact email',
        'contact.phone' => 'Contact phone',
        'contact.first_name' => 'Contact first name',
        'contact.last_name' => 'Contact last name',
        'contact.display_name' => 'Contact display name',
        'contact.preferred_language' => 'Contact preferred language',
        'contact.country' => 'Contact country',
        'ticket.subject' => 'Ticket subject',
        'ticket.description' => 'Ticket description',
        'ticket.priority' => 'Ticket priority',
    ];

    public const DEFAULT_FIELDS = [
        ['key' => 'email', 'label' => 'Email', 'type' => 'email', 'required' => true, 'mapping' => 'contact.email'],
        ['key' => 'subject', 'label' => 'Subject', 'type' => 'text', 'required' => true, 'mapping' => 'ticket.subject'],
        ['key' => 'message', 'label' => 'How can we help?', 'type' => 'textarea', 'required' => true, 'mapping' => 'ticket.description'],
    ];

    public function fields(int $formId): Collection
    {
        return DB::table('support_form_fields')->where('support_form_id', $formId)->orderBy('display_order')
            ->get(['key', 'label', 'type', 'required', 'options', 'help_text', 'mapping'])
            ->map(function ($field) {
                $field->options = json_decode($field->options ?? '[]', true) ?? [];
                $field->required = (bool) $field->required;

                return $field;
            });
    }

    public function submit(Request $request, string $slug): string
    {
        $storedPaths = [];
        try {
            return DB::transaction(function () use ($request, $slug, &$storedPaths): string {
                $form = DB::table('support_forms')->where('slug', $slug)->where('active', true)->lockForUpdate()->first();
                abort_unless($form, 404);
                $fields = $this->fields($form->id);
                $rules = $fields->mapWithKeys(fn ($field) => [$field->key => $this->rules($field)])->all();
                $labels = $fields->pluck('label', 'key')->all();
                $data = $request->validate($rules, attributes: $labels);
                $mapped = [];
                foreach ($fields as $field) {
                    if ($field->type === 'checkbox' && isset($data[$field->key])) {
                        $data[$field->key] = filter_var($data[$field->key], FILTER_VALIDATE_BOOLEAN);
                    }
                    if ($field->mapping && isset($data[$field->key])) {
                        Arr::set($mapped, $field->mapping, $data[$field->key]);
                    }
                }

                $status = TicketStatus::where('active', true)->whereNotIn('category', ['resolved', 'closed'])
                    ->orderByDesc('is_default')->orderBy('display_order')->firstOrFail();
                $number = app(TicketNumberService::class)->next();
                $contact = $this->saveContact($mapped['contact'] ?? []);
                $team = Team::whereKey($form->default_team_id)->where('status', 'active')->value('id');
                $ticket = Ticket::create([
                    'ticket_number' => $number,
                    'subject' => $mapped['ticket']['subject'] ?? Str::limit($form->name, 255, ''),
                    'description' => $mapped['ticket']['description'] ?? null,
                    'priority' => $mapped['ticket']['priority'] ?? 'normal',
                    'contact_id' => $contact->id,
                    'company_id' => $contact->company_id,
                    'team_id' => $team,
                    'status_id' => $status->id,
                    'source' => 'form',
                ]);
                $uuid = (string) Str::uuid();
                $submission = DB::table('support_form_submissions')->insertGetId([
                    'public_uuid' => $uuid,
                    'support_form_id' => $form->id,
                    'contact_id' => $contact->id,
                    'ticket_id' => $ticket->id,
                    'payload' => '{}',
                    'status' => 'received',
                    'ip_hash' => hash_hmac('sha256', (string) $request->ip(), config('app.key')),
                    'submitted_at' => now(), 'created_at' => now(), 'updated_at' => now(),
                ]);
                foreach ($data as $key => $value) {
                    if ($value instanceof UploadedFile) {
                        $data[$key] = $this->storeAttachment($value, $submission, $storedPaths);
                    }
                }
                DB::table('support_form_submissions')->where('id', $submission)->update(['payload' => json_encode((object) $data, JSON_THROW_ON_ERROR)]);
                $this->recordTicket($ticket, $uuid, $form->public_uuid, $team !== null);

                return (json_decode($form->settings ?? '{}', true) ?? [])['success_message'] ?? 'Your request has been received.';
            });
        } catch (Throwable $exception) {
            File::delete($storedPaths);
            throw $exception;
        }
    }

    private function rules(object $field): array
    {
        $rules = match ($field->type) {
            'email' => ['string', 'email:rfc', 'max:255'],
            'select' => ['string', Rule::in($field->options)],
            'checkbox' => $field->required ? ['accepted'] : ['boolean'],
            'date' => ['date_format:Y-m-d'],
            'file' => ['file', 'max:10240'],
            'number' => ['numeric'],
            'textarea' => ['string', 'max:50000'],
            default => ['string', 'max:255'],
        };
        $mappingRules = match ($field->mapping) {
            'contact.email' => ['email:rfc', 'max:255'],
            'contact.phone' => ['max:50'],
            'contact.country' => ['alpha:ascii', 'size:2'],
            'contact.preferred_language' => ['max:12'],
            'contact.first_name', 'contact.last_name' => ['max:120'],
            'contact.display_name', 'ticket.subject' => ['max:255'],
            'ticket.priority' => [Rule::in(['low', 'normal', 'high', 'urgent'])],
            default => [],
        };

        return [$field->required ? 'required' : 'nullable', ...$rules, ...$mappingRules];
    }

    private function saveContact(array $data): Contact
    {
        $data = array_filter($data, fn ($value) => $value !== '');
        if (isset($data['email'])) {
            $data['email'] = Str::lower($data['email']);
        }
        if (isset($data['country'])) {
            $data['country'] = Str::upper($data['country']);
        }
        $identity = isset($data['email']) ? ['email' => $data['email']] : Arr::only($data, ['phone']);
        $contact = $identity ? Contact::where($identity)->orderBy('id')->lockForUpdate()->first() : null;
        if ($contact) {
            $contact->update($data);
        } else {
            $name = trim(($data['first_name'] ?? '').' '.($data['last_name'] ?? ''));
            $contact = Contact::create($data + [
                'display_name' => $name !== '' ? $name : ($data['email'] ?? $data['phone'] ?? 'Form submitter'),
                'status' => 'active', 'source' => 'form',
            ]);
        }

        return $contact;
    }

    private function storeAttachment(UploadedFile $file, int $submission, array &$storedPaths): array
    {
        $uuid = (string) Str::uuid();
        $name = basename(str_replace('\\', '/', $file->getClientOriginalName()));
        $name = Str::limit(trim(preg_replace('/[[:cntrl:]]/', '', $name)), 240, '') ?: 'attachment';
        $directory = app(TenantStorageService::class)->path('support-form-attachments');
        File::ensureDirectoryExists($directory);
        $path = $file->move($directory, $uuid)->getPathname();
        $storedPaths[] = $path;
        DB::table('support_form_attachments')->insert([
            'public_uuid' => $uuid, 'support_form_submission_id' => $submission,
            'original_filename' => $name, 'storage_path' => $path,
        ]);

        return ['file' => $uuid, 'name' => $name];
    }

    private function recordTicket(Ticket $ticket, string $submission, string $form, bool $assignedTeam): void
    {
        app(TicketActivityService::class)->record($ticket, 'ticket.created', 'Ticket created from a support form.');
        if (! $assignedTeam) {
            app(RoutingService::class)->route($ticket);
        }
        app(SlaService::class)->start($ticket);
        app(AutomationExecutionService::class)->dispatch('ticket.created', $ticket->fresh());
        app(OutboundWebhookService::class)->record('ticket.created', $ticket);
        $audit = app(TenantAuditLogService::class);
        $audit->record('ticket.created', description: 'Ticket created from a support form.', subject: $ticket, subjectLabel: $ticket->public_uuid);
        $audit->record('support_form.submitted', description: 'Support form submitted.', subjectType: 'support_form_submission', subjectLabel: $submission, metadata: ['form' => $form]);
    }
}
