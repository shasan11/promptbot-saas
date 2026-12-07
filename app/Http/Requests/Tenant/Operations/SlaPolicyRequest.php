<?php

namespace App\Http\Requests\Tenant\Operations;

use App\Http\Requests\Tenant\ModuleRequest;

class SlaPolicyRequest extends ModuleRequest
{
    protected function permission(): string
    {
        return 'sla.manage';
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
            'priority' => ['sometimes', 'integer', 'min:0'],
            'calendar_mode' => ['required', 'in:24_7,business_hours'],
            'business_hours_policy_id' => ['nullable', 'exists:business_hour_policies,id'],
            'approaching_percentage' => ['required', 'integer', 'min:1', 'max:99'],
            'pause_statuses' => ['nullable', 'array'],
            'pause_statuses.*' => ['string', 'max:32'],
            'targets' => ['required', 'array:low,normal,high,urgent'],
            'targets.*' => ['required', 'array:first_response,next_response,resolution'],
            'targets.*.first_response' => ['required', 'integer', 'min:1'],
            'targets.*.next_response' => ['nullable', 'integer', 'min:1'],
            'targets.*.resolution' => ['required', 'integer', 'min:1'],
        ];
    }
}
