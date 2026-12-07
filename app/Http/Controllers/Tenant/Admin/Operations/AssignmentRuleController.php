<?php

namespace App\Http\Controllers\Tenant\Admin\Operations;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Tenant\Admin\Concerns\ManagesModuleRecords;
use App\Http\Requests\Tenant\Operations\AssignmentRuleRequest;
use App\Models\Operations\AssignmentRule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class AssignmentRuleController extends Controller
{
    use ManagesModuleRecords;

    public function store(AssignmentRuleRequest $request): RedirectResponse
    {
        return $this->createRecord(AssignmentRule::class, $request->payload() + ['stop_processing' => true, 'created_by' => $request->user('tenant')->id], 'assignment_rule.created', 'Assignment rule created.');
    }

    public function update(AssignmentRuleRequest $request, AssignmentRule $assignmentRule): RedirectResponse
    {
        return $this->changeRecord($assignmentRule, $request->payload(), 'assignment_rule.updated', 'Assignment rule saved.');
    }

    public function toggle(Request $request, AssignmentRule $assignmentRule): RedirectResponse
    {
        return $this->changeActive($request, $assignmentRule, 'operations.manage', 'assignment_rule.toggled');
    }

    public function destroy(Request $request, AssignmentRule $assignmentRule): RedirectResponse
    {
        return $this->removeRecord($request, $assignmentRule, 'operations.manage', 'assignment_rule.deleted', 'Assignment rule deleted.');
    }
}
