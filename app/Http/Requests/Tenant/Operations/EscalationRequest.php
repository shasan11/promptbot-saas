<?php

namespace App\Http\Requests\Tenant\Operations;

use App\Http\Requests\Tenant\ModuleRequest;
use Illuminate\Validation\Rule;

class EscalationRequest extends ModuleRequest
{
    public const ACTIONS = ['assign_team' => 'team_id', 'assign_user' => 'user_id', 'notify_user' => 'user_id', 'set_priority' => 'priority'];

    protected function permission(): string
    {
        return 'sla.manage';
    }

    public function rules(): array
    {
        $value = match ($this->input('action_type')) {
            'assign_team' => 'exists:teams,id',
            'assign_user', 'notify_user' => 'exists:users,id',
            default => 'in:low,normal,high,urgent',
        };

        return [
            'name' => ['required', 'string', 'max:255'],
            'priority' => ['sometimes', 'integer', 'min:0'],
            'sla_state' => ['required', 'in:approaching,breached'],
            'action_type' => ['required', Rule::in(array_keys(self::ACTIONS))],
            'action_value' => ['required', $value],
            'cooldown_minutes' => ['required', 'integer', 'min:1'],
        ];
    }

    public function payload(): array
    {
        $data = $this->validated();

        return [
            ...$this->safe()->only(['name', 'priority', 'cooldown_minutes']),
            'conditions' => ['operator' => 'and', 'rules' => [['field' => 'sla.state', 'operator' => 'equals', 'value' => $data['sla_state']]]],
            'actions' => [['type' => $data['action_type'], self::ACTIONS[$data['action_type']] => $data['action_value']]],
        ];
    }
}
