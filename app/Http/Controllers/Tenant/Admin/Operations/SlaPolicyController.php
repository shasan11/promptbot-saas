<?php

namespace App\Http\Controllers\Tenant\Admin\Operations;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Tenant\Admin\Concerns\ManagesModuleRecords;
use App\Http\Requests\Tenant\Operations\SlaPolicyRequest;
use App\Models\Sla\SlaPolicy;
use App\Services\Operations\OpenSupportWork;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SlaPolicyController extends Controller
{
    use ManagesModuleRecords;

    public function store(SlaPolicyRequest $request): RedirectResponse
    {
        return $this->createRecord(SlaPolicy::class, $request->validated() + ['priority' => SlaPolicy::max('priority') + 10, 'created_by' => $request->user('tenant')->id], 'sla.policy.created', 'SLA policy created.');
    }

    public function update(SlaPolicyRequest $request, SlaPolicy $slaPolicy): RedirectResponse
    {
        return $this->changeRecord($slaPolicy, $request->validated(), 'sla.policy.updated', 'SLA policy saved.');
    }

    public function toggle(Request $request, SlaPolicy $slaPolicy): RedirectResponse
    {
        return $this->changeActive($request, $slaPolicy, 'sla.manage', 'sla.policy.toggled');
    }

    public function destroy(Request $request, SlaPolicy $slaPolicy): RedirectResponse
    {
        return $this->removeRecord($request, $slaPolicy, 'sla.manage', 'sla.policy.deleted', 'SLA policy deleted.', app(OpenSupportWork::class)->ensureSlaUnused(...));
    }

    public function reassign(Request $request, SlaPolicy $slaPolicy, OpenSupportWork $work): RedirectResponse
    {
        abort_unless($request->user('tenant')->can('sla.manage'), 403);
        $uuid = $request->validate(['destination' => ['required', 'uuid']])['destination'];
        $count = $work->reassignSla($slaPolicy, $uuid);

        return back()->with('status', "{$count} open SLA assignments moved.");
    }
}
