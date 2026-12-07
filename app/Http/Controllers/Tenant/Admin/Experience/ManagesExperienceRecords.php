<?php

namespace App\Http\Controllers\Tenant\Admin\Experience;

use App\Services\Tenant\TenantAuditLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

trait ManagesExperienceRecords
{
    private function toggleExperience(Request $request, string $table, string $uuid, string $type): RedirectResponse
    {
        abort_unless($request->user('tenant')->can('experience.manage'), 403);
        $data = $request->validate(['active' => ['sometimes', 'boolean']]);
        DB::transaction(function () use ($table, $uuid, $type, $data): void {
            $query = DB::table($table)->where('public_uuid', $uuid);
            $record = (clone $query)->lockForUpdate()->first();
            abort_unless($record, 404);
            $active = $data['active'] ?? ! $record->active;
            $query->update(['active' => $active, 'updated_at' => now()]);
            $this->auditExperience($type, 'toggled', $uuid, ['active' => (bool) $record->active], ['active' => $active]);
        });

        return back()->with('status', 'Availability updated.');
    }

    private function deleteExperience(Request $request, string $table, string $uuid, string $type): RedirectResponse
    {
        abort_unless($request->user('tenant')->can('experience.manage'), 403);
        DB::transaction(function () use ($table, $uuid, $type): void {
            abort_unless(DB::table($table)->where('public_uuid', $uuid)->delete(), 404);
            $this->auditExperience($type, 'deleted', $uuid);
        });

        return back()->with('status', 'Record deleted.');
    }

    private function auditExperience(string $type, string $action, string $uuid, array $old = [], array $new = [], array $metadata = []): void
    {
        app(TenantAuditLogService::class)->record("{$type}.{$action}", oldValues: $old, newValues: $new,
            subjectType: $type, subjectLabel: $uuid, metadata: $metadata);
    }
}
