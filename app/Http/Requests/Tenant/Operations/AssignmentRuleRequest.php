<?php

namespace App\Http\Requests\Tenant\Operations;

use App\Http\Requests\Tenant\ModuleRequest;
use Illuminate\Validation\Rule;

class AssignmentRuleRequest extends ModuleRequest
{
    public const ACTIONS = ['assign_team' => 'team_id', 'assign_user' => 'user_id', 'assign_queue' => 'queue_id', 'set_priority' => 'priority'];

    protected function permission(): string
    {
        return 'operations.manage';
    }

    public function rules(): array
    {
        $value = match ($this->input('action_type')) {
            'assign_team' => 'exists:teams,id',
            'assign_user' => 'exists:users,id',
            'assign_queue' => 'exists:support_queues,id',
            default => 'in:low,normal,high,urgent',
        };
        $segment = $this->input('field') === 'customer.segment';

        return [
            'name' => ['required', 'string', 'max:255'],
            'resource_type' => ['required', 'in:conversation,ticket'],
            'priority' => ['required', 'integer', 'min:0'],
            'field' => ['required', 'string', 'max:100'],
            'operator' => ['required', $segment ? 'in:equals,not_equals' : 'in:equals,not_equals,in,contains'],
            'value' => $segment ? ['required', 'uuid', Rule::exists('contact_segments', 'public_uuid')->where('active', true)] : ['nullable'],
            'action_type' => ['required', Rule::in(array_keys(self::ACTIONS))],
            'action_value' => ['required', $value],
        ];
    }

    public function payload(): array
    {
        $data = $this->validated();

        return [
            ...$this->safe()->only(['name', 'resource_type', 'priority']),
            'conditions' => ['operator' => 'and', 'rules' => [[
                'field' => $data['field'], 'operator' => $data['operator'], 'value' => $data['value'] ?? null,
            ]]],
            'actions' => [['type' => $data['action_type'], self::ACTIONS[$data['action_type']] => $data['action_value']]],
        ];
    }
}
