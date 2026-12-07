<?php

namespace App\Http\Controllers\Tenant\Admin\Operations;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Tenant\Admin\Concerns\ManagesModuleRecords;
use App\Http\Requests\Tenant\Operations\EscalationRequest;
use App\Models\Sla\EscalationPolicy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class EscalationController extends Controller
{
    use ManagesModuleRecords;

    public function store(EscalationRequest $request): RedirectResponse
    {
        return $this->createRecord(EscalationPolicy::class, $request->payload() + ['priority' => EscalationPolicy::max('priority') + 10, 'created_by' => $request->user('tenant')->id], 'escalation.created', 'Escalation created.');
    }

    public function update(EscalationRequest $request, EscalationPolicy $escalation): RedirectResponse
    {
        return $this->changeRecord($escalation, $request->payload(), 'escalation.updated', 'Escalation saved.');
    }

    public function toggle(Request $request, EscalationPolicy $escalation): RedirectResponse
    {
        return $this->changeActive($request, $escalation, 'sla.manage', 'escalation.toggled');
    }

    public function destroy(Request $request, EscalationPolicy $escalation): RedirectResponse
    {
        return $this->removeRecord($request, $escalation, 'sla.manage', 'escalation.deleted', 'Escalation deleted.');
    }
}
