<?php

namespace App\Http\Requests\Tenant\Operations;

use App\Http\Requests\Tenant\ModuleRequest;

class QueueRequest extends ModuleRequest
{
    protected function permission(): string
    {
        return 'operations.manage';
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
            'team_id' => ['nullable', 'exists:teams,id'],
            'priority' => ['required', 'integer', 'min:0'],
            'assignment_method' => ['required', 'in:manual,round_robin,load_based'],
            'capacity' => ['nullable', 'integer', 'min:1'],
            'channel_scope' => ['nullable', 'array'],
            'channel_scope.*' => ['integer', 'exists:channels,id'],
            'conditions' => ['nullable', 'array'],
        ];
    }
}
