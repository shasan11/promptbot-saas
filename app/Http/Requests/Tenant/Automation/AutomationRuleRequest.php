<?php

namespace App\Http\Requests\Tenant\Automation;

use App\Http\Requests\Tenant\ModuleRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AutomationRuleRequest extends ModuleRequest
{
    public const FIELDS = ['resource.priority', 'resource.status', 'resource.team_id', 'resource.assignee_id', 'channel.type', 'customer.status', 'customer.language', 'customer.segment', 'time.hour', 'time.weekday'];

    public const OPERATORS = ['equals', 'not_equals', 'in', 'not_in', 'contains', 'greater_than', 'less_than', 'is_null', 'is_not_null'];

    public const ACTIONS = ['set_priority', 'assign_team', 'assign_user', 'set_status', 'add_tag', 'create_task', 'ai_draft_reply'];

    protected function permission(): string
    {
        return 'automation.manage';
    }

    protected function prepareForValidation(): void
    {
        if ($this->missing('conditions') && $this->has('field')) {
            $operator = $this->input('operator');
            $value = $this->input('condition_value');
            if (in_array($operator, ['in', 'not_in'], true) && is_scalar($value)) {
                $value = [$value];
            }
            $this->merge(['conditions' => ['operator' => 'and', 'rules' => [[
                'field' => $this->input('field'), 'operator' => $operator, 'value' => $value,
            ]]]]);
        }
        if ($this->missing('actions') && $this->has('action_type')) {
            $this->merge(['actions' => [['type' => $this->input('action_type'), 'value' => $this->input('action_value')]]]);
        }
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'trigger' => ['required', 'in:conversation.created,conversation.updated,message.received,message.sent,ticket.created,ticket.updated,scheduled.hourly,scheduled.daily'],
            'resource_type' => ['required', 'in:conversation,ticket'],
            'priority' => ['required', 'integer', 'min:0'],
            'conditions' => ['present', 'array'],
            'actions' => ['required', 'array', 'list', 'min:1', 'max:20'],
            'actions.*' => ['required', 'array:type,value'],
            'actions.*.type' => ['required', Rule::in(self::ACTIONS)],
            'actions.*.value' => ['nullable'],
        ];
    }

    public function payload(): array
    {
        $data = $this->validated() + ['description' => null];
        $data['conditions'] = $this->condition($data['conditions'], 'conditions');
        foreach ($data['actions'] as $index => $action) {
            $rules = match ($action['type']) {
                'set_priority' => ['required', 'in:low,normal,high,urgent'],
                'assign_team' => ['nullable', 'integer', 'exists:teams,id'],
                'assign_user' => ['nullable', 'integer', 'exists:users,id'],
                'set_status' => $data['resource_type'] === 'ticket'
                    ? ['required', 'integer', 'exists:ticket_statuses,id']
                    : ['required', 'in:open,pending,waiting_on_customer,snoozed,resolved,closed'],
                'add_tag' => ['nullable', fn ($attribute, $value, $fail) => (is_int($value) || (is_string($value) && mb_strlen($value) <= 255))
                    ?: $fail('Enter a tag name or ID.')],
                'create_task' => ['nullable', 'string', 'max:255'],
                default => ['nullable'],
            };
            $key = "actions.{$index}.value";
            validator($data, [$key => $rules])->validate();
            if ($action['type'] === 'ai_draft_reply') {
                $data['actions'][$index]['value'] = null;
            }
        }

        return $data;
    }

    private function condition(array $condition, string $path, int $depth = 0): array
    {
        if ($depth > 4) {
            throw ValidationException::withMessages([$path => 'Use at most five levels of conditions.']);
        }
        if ($condition === []) {
            return [];
        }
        if (array_is_list($condition)) {
            $condition = ['operator' => 'and', 'rules' => $condition];
        }
        if (array_key_exists('rules', $condition)) {
            $validator = validator($condition, [
                'operator' => ['required', 'in:and,or'], 'rules' => ['present', 'array', 'list', 'max:20'], 'rules.*' => ['required', 'array'],
            ]);
            if ($validator->fails()) {
                throw ValidationException::withMessages([$path => $validator->errors()->first()]);
            }

            return [
                'operator' => $condition['operator'],
                'rules' => array_map(fn ($rule, $index) => $this->condition($rule, "{$path}.rules.{$index}", $depth + 1),
                    $condition['rules'], array_keys($condition['rules'])),
            ];
        }

        $segment = ($condition['field'] ?? null) === 'customer.segment';
        $valueRules = match (true) {
            $segment => ['required', 'uuid', Rule::exists('contact_segments', 'public_uuid')],
            in_array($condition['operator'] ?? '', ['in', 'not_in'], true) => ['required', 'array', 'list', 'max:25'],
            default => ['nullable', fn ($attribute, $value, $fail) => is_scalar($value) ?: $fail('The condition value must be text, a number or a boolean.')],
        };
        $validator = validator($condition, [
            'field' => ['required', Rule::in(self::FIELDS)],
            'operator' => ['required', Rule::in($segment ? ['equals', 'not_equals'] : self::OPERATORS)],
            'value' => $valueRules,
            'value.*' => [fn ($attribute, $value, $fail) => is_scalar($value) ?: $fail('Each list value must be text, a number or a boolean.')],
        ]);
        if ($validator->fails()) {
            throw ValidationException::withMessages([$path => $validator->errors()->first()]);
        }

        return $validator->validated();
    }
}
