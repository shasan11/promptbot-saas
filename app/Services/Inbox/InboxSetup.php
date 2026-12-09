<?php

namespace App\Services\Inbox;

use App\Models\Channel\Channel;
use App\Models\Inbox\Conversation;
use App\Models\User;
use Illuminate\Http\Request;

class InboxSetup
{
    public function available(User $user): bool
    {
        return $user->can('channels.view') && $user->can('channels.create')
            && $user->can('inbox.view') && $user->can('inbox.reply');
    }

    public function previewable(Channel $channel, Request $request): bool
    {
        $widget = $channel->webChatWidget;
        $origins = $widget?->allowed_origins ?? [];

        return $channel->type === 'web_chat' && $channel->status === 'active' && $widget?->active
            && ($origins === [] || in_array($request->getSchemeAndHttpHost(), array_map(fn ($origin) => rtrim($origin, '/'), $origins), true));
    }

    public function remember(Request $request, Conversation $conversation): void
    {
        $request->session()->put($this->sessionKey($request), $conversation->public_uuid);
    }

    public function state(Request $request): ?array
    {
        if (! $this->available($request->user('tenant'))) {
            return null;
        }

        $test = Conversation::query()->where('public_uuid', $request->session()->get($this->sessionKey($request)))
            ->whereHas('channel', fn ($query) => $query->where('status', 'active'))->first();

        $sent = fn ($query) => $query->where('direction', 'outbound')->where('sender_type', 'user')
            ->whereIn('status', ['sent', 'delivered', 'read']);
        if ($test) {
            $reply = $test->messages()->where('direction', 'outbound')->where('sender_type', 'user')->latest('id')->first();

            return [
                'step' => $test->messages()->where($sent)->exists() ? 'complete' : 'reply',
                'conversation' => $test->public_uuid,
                'channel' => $test->channel->public_uuid,
                'channelType' => $test->channel->type,
                'preview' => $this->previewable($test->channel, $request),
                'replyStatus' => $reply?->status,
            ];
        }

        // Existing teams that have already answered a customer can go straight to work.
        if (Conversation::query()->whereNotNull('first_response_at')->whereHas('messages', $sent)->exists()) {
            return null;
        }

        $channels = Channel::query()->where('status', 'active')
            ->with('webChatWidget:id,channel_id,active,allowed_origins')->orderBy('id')
            ->get(['id', 'public_uuid', 'type', 'status', 'name']);
        $preview = $channels->first(fn (Channel $channel) => $this->previewable($channel, $request));
        $channel = $preview ?? $channels->first();
        if (! $channel) {
            return ['step' => 'channel'];
        }

        $conversation = $preview ? null : $channel->conversations()->whereHas('messages', fn ($query) => $query->where('direction', 'inbound'))->latest('last_message_at')->first();

        return [
            'step' => $conversation ? 'reply' : 'test',
            'channel' => $channel->public_uuid,
            'channelName' => $channel->name,
            'channelType' => $channel->type,
            'preview' => (bool) $preview,
            'conversation' => $conversation?->public_uuid,
        ];
    }

    private function sessionKey(Request $request): string
    {
        return 'inbox_setup.'.tenant('id').'.'.$request->user('tenant')->getKey();
    }
}
