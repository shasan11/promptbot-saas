<?php

namespace App\Http\Requests\Tenant\Developer;

use App\Http\Requests\Tenant\ModuleRequest;
use Illuminate\Validation\Rule;

class WebhookRequest extends ModuleRequest
{
    public const EVENTS = ['conversation.created', 'message.received', 'message.sent', 'ticket.created', 'ticket.updated', 'csat.received'];

    protected function permission(): string
    {
        return 'developer.manage';
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'url' => ['required', 'url:https', 'max:2048', function ($attribute, $value, $fail): void {
                $parts = parse_url($value);
                if (isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])) {
                    $fail('Use an HTTPS endpoint without embedded credentials or a fragment.');
                }
            }],
            'events' => ['required', 'array', 'list', 'min:1'],
            'events.*' => ['required', 'distinct', Rule::in(self::EVENTS)],
        ];
    }
}
