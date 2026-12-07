<?php

namespace App\Http\Requests\Tenant\Workforce;

use App\Http\Requests\Tenant\ModuleRequest;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

class ShiftRequest extends ModuleRequest
{
    protected function permission(): string
    {
        return 'workforce.manage';
    }

    public function rules(): array
    {
        return [
            'user_id' => ['required', 'exists:users,id'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date'],
            'timezone' => ['required', 'timezone'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function payload(): array
    {
        $data = $this->validated() + ['notes' => null];
        $start = CarbonImmutable::parse($data['starts_at'], $data['timezone'])->utc();
        $end = CarbonImmutable::parse($data['ends_at'], $data['timezone'])->utc();
        if ($end->lte($start)) {
            throw ValidationException::withMessages(['ends_at' => 'The shift must end after it starts.']);
        }
        $data['starts_at'] = $start->toDateTimeString();
        $data['ends_at'] = $end->toDateTimeString();

        return $data;
    }
}
