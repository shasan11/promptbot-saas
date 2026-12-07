<?php

namespace App\Http\Requests\Tenant\Quality;

use App\Http\Requests\Tenant\ModuleRequest;

class CoachingSessionRequest extends ModuleRequest
{
    protected function permission(): string
    {
        return 'quality.manage';
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:10000'],
            'scheduled_at' => ['nullable', 'date'],
            'action_items' => ['required', 'array', 'list', 'min:1', 'max:30'],
            'action_items.*' => ['required', 'string', 'max:1000'],
        ];
    }
}
