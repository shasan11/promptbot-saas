<?php

namespace App\Http\Controllers\Tenant\Admin\Automation;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Tenant\Admin\Concerns\ManagesModuleRecords;
use App\Http\Requests\Tenant\Automation\AutomationRuleRequest;
use App\Models\Automation\AutomationRule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class AutomationRuleController extends Controller
{
    use ManagesModuleRecords;

    public function store(AutomationRuleRequest $request): RedirectResponse
    {
        return $this->createRecord(AutomationRule::class, $request->payload() + [
            'created_by' => $request->user('tenant')->id,
        ], 'automation.rule_created', 'Automation rule created.');
    }

    public function update(AutomationRuleRequest $request, AutomationRule $automationRule): RedirectResponse
    {
        return $this->changeRecord($automationRule, $request->payload(), 'automation.rule_updated', 'Automation rule saved.');
    }

    public function toggle(Request $request, AutomationRule $automationRule): RedirectResponse
    {
        return $this->changeActive($request, $automationRule, 'automation.manage', 'automation.rule_toggled');
    }

    public function destroy(Request $request, AutomationRule $automationRule): RedirectResponse
    {
        return $this->removeRecord($request, $automationRule, 'automation.manage', 'automation.rule_deleted', 'Automation rule deleted.');
    }
}
