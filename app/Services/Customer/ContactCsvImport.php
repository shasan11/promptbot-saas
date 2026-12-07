<?php

namespace App\Services\Customer;

use App\Jobs\Customer\ProcessContactImportJob;
use App\Models\Customer\CustomerImport;
use App\Models\User;
use App\Services\Tenancy\TenantStorageService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class ContactCsvImport
{
    public function queue(UploadedFile $file, User $actor, ?string $list = null): CustomerImport
    {
        $directory = app(TenantStorageService::class)->path('customer-imports');
        File::ensureDirectoryExists($directory);
        $originalFilename = $file->getClientOriginalName();
        $stored = $file->move($directory, Str::uuid().'.csv');
        $import = CustomerImport::create([
            'resource_type' => 'contact',
            'original_filename' => $originalFilename,
            'storage_path' => $stored->getPathname(),
            'created_by' => $actor->id,
        ]);
        ProcessContactImportJob::dispatch($import->id, $list);

        return $import;
    }
}
