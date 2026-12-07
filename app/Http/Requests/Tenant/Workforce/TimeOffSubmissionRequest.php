<?php

namespace App\Http\Requests\Tenant\Workforce;

use App\Http\Requests\Tenant\ModuleRequest;

class TimeOffSubmissionRequest extends ModuleRequest
{
    protected function permission(): string
    {
        return 'workforce.view';
    }

    public function rules(): array
    {
        return [
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'type' => ['required', 'in:vacation,sick,personal,other'],
            'reason' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
