<?php

namespace App\Http\Requests\Tenant\Quality;

use App\Http\Requests\Tenant\ModuleRequest;
use Illuminate\Validation\ValidationException;

class ScorecardRequest extends ModuleRequest
{
    protected function permission(): string
    {
        return 'quality.manage';
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'criteria' => ['required', 'string', 'max:5000'],
            'passing_score' => ['required', 'integer', 'min:1', 'max:100'],
        ];
    }

    public function payload(): array
    {
        $data = $this->validated();
        $criteria = collect(preg_split('/\R/', $data['criteria']))
            ->map(fn ($line) => trim($line))->filter(fn ($line) => $line !== '')
            ->values()->map(fn ($name) => ['name' => $name, 'weight' => 1])->all();
        if ($criteria === []) {
            throw ValidationException::withMessages(['criteria' => 'Enter at least one review criterion.']);
        }
        $data['criteria'] = $criteria;

        return $data;
    }
}
