<?php

namespace App\Http\Controllers\Tenant\Admin\Concerns;

use App\Services\Tenant\TenantAuditLogService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

trait ManagesModuleRecords
{
    private function createRecord(string $model, array $data, string $event, string $message): RedirectResponse
    {
        DB::transaction(function () use ($model, $data, $event, $message): void {
            $record = $model::create($data);
            $this->recordChange($record, $event, $message, new: $record->only(array_keys($data)));
        });

        return back()->with('status', $message);
    }

    private function changeRecord(Model $record, array $data, string $event, string $message): RedirectResponse
    {
        DB::transaction(function () use ($record, $data, $event, $message): void {
            $locked = $record->newQuery()->lockForUpdate()->findOrFail($record->getKey());
            $keys = array_keys($data);
            $old = $locked->only($keys);
            $locked->update($data);
            $this->recordChange($locked, $event, $message, $old, $locked->only($keys));
        });

        return back()->with('status', $message);
    }

    private function changeActive(Request $request, Model $record, string $permission, string $event): RedirectResponse
    {
        abort_unless($request->user('tenant')->can($permission), 403);
        $validated = $request->validate(['active' => ['sometimes', 'boolean']]);
        DB::transaction(function () use ($record, $validated, $event): void {
            $locked = $record->newQuery()->lockForUpdate()->findOrFail($record->getKey());
            $old = (bool) $locked->active;
            $locked->update(['active' => $validated['active'] ?? ! $old]);
            $this->recordChange($locked, $event, 'Availability updated.', ['active' => $old], ['active' => (bool) $locked->active]);
        });

        return back()->with('status', 'Availability updated.');
    }

    private function removeRecord(Request $request, Model $record, string $permission, string $event, string $message, ?callable $guard = null): RedirectResponse
    {
        abort_unless($request->user('tenant')->can($permission), 403);
        DB::transaction(function () use ($record, $event, $message, $guard): void {
            $locked = $record->newQuery()->lockForUpdate()->findOrFail($record->getKey());
            $guard?->__invoke($locked);
            $locked->delete();
            $this->recordChange($locked, $event, $message);
        });

        return back()->with('status', $message);
    }

    private function recordChange(Model $record, string $event, string $message, array $old = [], array $new = [], array $metadata = []): void
    {
        app(TenantAuditLogService::class)->record($event, description: $message, subject: $record,
            oldValues: $old, newValues: $new, subjectLabel: $record->public_uuid, metadata: $metadata);
    }
}
