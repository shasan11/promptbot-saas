<?php

namespace App\Http\Requests\Tenant\Reporting;

use App\Http\Requests\Tenant\ModuleRequest;
use App\Services\Reporting\ConversationReportCsv;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SavedReportRequest extends ModuleRequest
{
    protected function permission(): string
    {
        return 'reports.export';
    }

    public function authorize(): bool
    {
        return parent::authorize() && $this->user('tenant')->can('reports.view');
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255', 'not_regex:/[\r\n]/'],
            'filters' => ['required', 'array:from,to,rolling'],
            'filters.from' => ['nullable', 'date_format:Y-m-d'],
            'filters.to' => ['nullable', 'date_format:Y-m-d'],
            'filters.rolling' => ['sometimes', 'boolean'],
            'columns' => ['required', 'array', 'list', 'min:1'],
            'columns.*' => ['required', 'distinct', Rule::in(array_keys(ConversationReportCsv::COLUMNS))],
            'schedule' => ['nullable', 'in:daily,weekly'],
            'recipients' => [$this->filled('schedule') ? 'required' : 'nullable', 'array', 'list', 'max:25'],
            'recipients.*' => ['required', 'email:rfc', 'max:254'],
        ];
    }

    public function payload(ConversationReportCsv $reports): array
    {
        $data = $this->validated();
        $dates = $reports->filters($data['filters']);
        if ($dates['from'] > $dates['to']) {
            throw ValidationException::withMessages(['filters.to' => 'Choose an end date on or after the start date.']);
        }
        $data['filters'] = $dates + ['rolling' => (bool) ($data['filters']['rolling'] ?? false)];
        $data['schedule'] ??= null;
        $data['recipients'] = collect($data['recipients'] ?? [])->unique(fn ($email) => strtolower($email))->values()->all();

        return $data;
    }
}
