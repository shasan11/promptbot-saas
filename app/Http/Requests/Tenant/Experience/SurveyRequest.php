<?php

namespace App\Http\Requests\Tenant\Experience;

use App\Http\Requests\Tenant\ModuleRequest;
use Illuminate\Validation\Rule;

class SurveyRequest extends ModuleRequest
{
    protected function permission(): string
    {
        return 'experience.manage';
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'question' => ['required', 'string', 'max:500'],
            'resource_type' => ['required', 'in:conversation,ticket'],
            'scale' => ['required', 'integer', 'in:3,5,10'],
            'active' => ['sometimes', 'boolean'],
            'delay_minutes' => ['sometimes', 'integer', 'min:0', 'max:10080'],
            'channel_uuids' => ['nullable', 'array'],
            'channel_uuids.*' => ['uuid', 'distinct', Rule::exists('channels', 'public_uuid')->whereNull('deleted_at')],
        ];
    }
}
