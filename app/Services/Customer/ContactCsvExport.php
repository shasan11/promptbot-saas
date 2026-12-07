<?php

namespace App\Services\Customer;

use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ContactCsvExport
{
    public const COLUMNS = ['first_name', 'last_name', 'display_name', 'email', 'secondary_email', 'phone', 'secondary_phone', 'country', 'timezone', 'preferred_language', 'status', 'external_id', 'company'];

    public function download(Builder $contacts, string $filename): StreamedResponse
    {
        return response()->streamDownload(function () use ($contacts): void {
            $output = fopen('php://output', 'w');
            try {
                fputcsv($output, self::COLUMNS, escape: '');
                $contacts->with('company:id,name')->chunkById(500, function ($contacts) use ($output): void {
                    foreach ($contacts as $contact) {
                        $values = array_map(fn ($column) => $column === 'company' ? $contact->company?->name : $contact->{$column}, self::COLUMNS);
                        $values = array_map(fn ($value) => is_string($value) && preg_match('/^(?:\s*[=+@-]|[\t\r\n])/u', $value) ? "'".$value : $value, $values);
                        fputcsv($output, $values, escape: '');
                    }
                });
            } finally {
                fclose($output);
            }
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
