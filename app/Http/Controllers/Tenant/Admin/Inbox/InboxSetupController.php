<?php

namespace App\Http\Controllers\Tenant\Admin\Inbox;

use App\Http\Controllers\Controller;
use App\Models\Channel\Channel;
use App\Models\Inbox\Message;
use App\Services\Inbox\InboxSetup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class InboxSetupController extends Controller
{
    public function preview(Request $request, Channel $channel, InboxSetup $setup): Response
    {
        abort_unless($setup->available($request->user('tenant')), 403);
        abort_unless($setup->previewable($channel, $request), 404);

        return response()->view('tenant.inbox-setup-preview', [
            'widgetUrl' => route('tenant.widget.script', ['key' => $channel->webChatWidget->public_key]),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function confirm(Request $request, Channel $channel, InboxSetup $setup): RedirectResponse
    {
        abort_unless($setup->available($request->user('tenant')), 403);
        abort_unless($setup->previewable($channel, $request), 404);

        $message = Message::query()->where('public_uuid', $request->validate(['message' => ['required', 'uuid']])['message'])
            ->where('direction', 'inbound')
            ->whereHas('conversation', fn ($query) => $query->where('channel_id', $channel->id))
            ->first();
        if (! $message) {
            throw ValidationException::withMessages(['message' => 'That test message was not found in this channel.']);
        }
        $conversation = $message->conversation;
        Gate::authorize('view', $conversation);
        Gate::authorize('reply', $conversation);
        $setup->remember($request, $conversation);

        return redirect()->route('tenant.admin.dashboard');
    }
}
