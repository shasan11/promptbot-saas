<?php

namespace App\Http\Requests\Tenant\Quality;

use App\Http\Requests\Tenant\ModuleRequest;
use App\Models\Inbox\Conversation;
use App\Models\Ticket\Ticket;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ReviewRequest extends ModuleRequest
{
    protected function permission(): string
    {
        return 'quality.manage';
    }

    public function rules(): array
    {
        return [
            'qa_scorecard_id' => [$this->isMethod('POST') ? 'required' : 'sometimes', Rule::exists('qa_scorecards', 'id')],
            'resource_type' => ['required', 'in:conversation,ticket'],
            'resource_id' => ['required'],
            'agent_id' => ['required', 'exists:users,id'],
            'total_score' => ['required', 'integer', 'min:0', 'max:100'],
            'feedback' => ['nullable', 'string', 'max:10000'],
        ];
    }

    public function payload(): array
    {
        $data = $this->validated();
        $model = $data['resource_type'] === 'conversation' ? Conversation::class : Ticket::class;
        $id = $data['resource_id'];
        if (! is_scalar($id) || (! ctype_digit((string) $id) && ! Str::isUuid((string) $id))) {
            throw ValidationException::withMessages(['resource_id' => 'Enter a valid conversation or ticket reference.']);
        }
        $resource = $model::query()->where(ctype_digit((string) $id) ? 'id' : 'public_uuid', $id)->first();
        if (! $resource) {
            throw ValidationException::withMessages(['resource_id' => 'The selected conversation or ticket does not exist.']);
        }
        $data['resource_id'] = $resource->id;

        return $data + ['scores' => ['overall' => (int) $data['total_score']], 'feedback' => null];
    }
}
