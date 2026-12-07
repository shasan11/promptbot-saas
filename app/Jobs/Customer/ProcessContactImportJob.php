<?php

namespace App\Jobs\Customer;

use App\Jobs\Concerns\TenantAware;
use App\Models\Customer\Company;
use App\Models\Customer\Contact;
use App\Models\Customer\CustomerImport;
use App\Services\Customer\ContactCsvExport;
use App\Services\Customer\CustomerTimelineService;
use App\Services\Tenant\TenantAuditLogService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use SplFileObject;
use Throwable;

class ProcessContactImportJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, TenantAware;

    public int $timeout = 900;
    public int $tries = 2;

    public function __construct(private readonly int $importId, private readonly ?string $listUuid = null)
    {
        $this->captureTenant();
    }

    public function handle(CustomerTimelineService $timeline): void
    {
        $import = CustomerImport::findOrFail($this->importId);
        $list = isset($this->listUuid)
            ? DB::table('contact_lists')->where('public_uuid', $this->listUuid)->where('active', true)->first()
            : null;
        if (isset($this->listUuid) && ! $list) {
            $this->markFailed($import, 'The contact list is no longer available.');

            return;
        }
        $import->update(['status' => 'processing']);
        $file = new SplFileObject($import->storage_path, 'r');
        $file->setCsvControl(',', '"', '');
        $headers = $file->fgetcsv() ?: [];
        if ($headers) {
            $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $headers[0]);
        }
        $headers = array_map(fn ($value) => Str::snake(trim((string) $value)), $headers);
        if (! $headers || array_diff($headers, ContactCsvExport::COLUMNS) || count(array_unique($headers)) !== count($headers)) {
            $this->markFailed($import, 'CSV contains unsupported, duplicate, or missing headers.');

            return;
        }

        $total = $created = $updated = $failed = $added = 0;
        $failures = [];
        $rowNumber = 1;
        while (($values = $file->fgetcsv()) !== false) {
            $rowNumber++;
            if ($values === [null]) {
                continue;
            }
            $total++;
            try {
                $values = array_pad($values, count($headers), null);
                $row = array_map(fn ($value) => filled($value) ? trim($value) : null, array_combine($headers, $values));
                if (isset($row['email'])) {
                    $row['email'] = Str::lower($row['email']);
                }
                validator($row, ['email' => ['nullable', 'email:rfc'], 'status' => ['nullable', 'in:active,inactive,blocked,vip'], 'country' => ['nullable', 'size:2']])->validate();
                if (! array_filter([$row['first_name'] ?? null, $row['last_name'] ?? null, $row['display_name'] ?? null, $row['email'] ?? null, $row['phone'] ?? null])) {
                    throw new RuntimeException('A name, email, or phone is required.');
                }
                [$new, $memberAdded] = DB::transaction(fn () => $this->saveRow($row, $import, $timeline, $list));
                $new ? $created++ : $updated++;
                $added += $memberAdded;
            } catch (Throwable $exception) {
                $failed++;
                if (count($failures) < 500) {
                    $failures[] = ['row' => $rowNumber, 'message' => $exception->getMessage()];
                }
            }
            if ($total % 100 === 0) {
                $import->update(['processed_rows' => $total, 'created_rows' => $created, 'updated_rows' => $updated, 'failed_rows' => $failed]);
            }
        }
        $import->update(['status' => $failed > 0 ? 'completed_with_errors' : 'completed', 'total_rows' => $total, 'processed_rows' => $total, 'created_rows' => $created, 'updated_rows' => $updated, 'failed_rows' => $failed, 'failure_report' => $failures, 'completed_at' => now()]);
        if ($list) {
            app(TenantAuditLogService::class)->record('contact_list.import_completed', $import->creator, 'Contact list CSV import completed.',
                subjectType: 'contact_list', subjectLabel: $list->public_uuid,
                metadata: ['import' => $import->public_uuid, 'added' => $added, 'failed' => $failed]);
        }
    }

    private function saveRow(array $row, CustomerImport $import, CustomerTimelineService $timeline, ?object $list): array
    {
        $identity = match (true) {
            isset($row['external_id']) => ['external_id' => $row['external_id']],
            isset($row['email']) => ['email' => $row['email']],
            isset($row['phone']) => ['phone' => $row['phone']],
            default => [],
        };
        $contact = $identity ? Contact::where($identity)->first() : null;
        $data = array_filter(\Illuminate\Support\Arr::except($row, ['company']), fn ($value) => $value !== null);
        if (isset($row['company'])) {
            $data['company_id'] = Company::firstOrCreate(['name' => $row['company']], ['status' => 'active', 'created_by' => $import->created_by])->id;
        }
        if ($contact) {
            $contact->update($data);
        } else {
            $data['display_name'] ??= trim(($data['first_name'] ?? '').' '.($data['last_name'] ?? '')) ?: ($data['email'] ?? $data['phone']);
            $contact = Contact::create($data + ['created_by' => $import->created_by, 'status' => 'active', 'source' => 'csv_import']);
        }
        $timeline->record($contact->wasRecentlyCreated ? 'contact.imported' : 'contact.import_updated', 'Contact imported.', $contact, related: $contact, metadata: ['import_id' => $import->public_uuid]);
        $added = $list ? DB::table('contact_list_members')->insertOrIgnore([
            'contact_list_id' => $list->id, 'contact_id' => $contact->id,
            'added_by' => $import->created_by, 'created_at' => now(),
        ]) : 0;

        return [$contact->wasRecentlyCreated, $added];
    }

    public function failed(Throwable $exception): void
    {
        $this->runInTenantContext(fn () => $this->markFailed(CustomerImport::find($this->importId), $exception->getMessage()));
    }

    private function markFailed(?CustomerImport $import, string $message): void
    {
        $import?->update(['status' => 'failed', 'failure_report' => [['row' => null, 'message' => $message]]]);
    }
}
