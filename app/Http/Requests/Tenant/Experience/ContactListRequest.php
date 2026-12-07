<?php

namespace App\Http\Requests\Tenant\Experience;

use App\Http\Requests\Tenant\ModuleRequest;

class ContactListRequest extends ModuleRequest
{
    protected function permission(): string
    {
        return 'experience.manage';
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
        ];
    }
}
