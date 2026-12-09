<?php

namespace App\Http\Controllers\Tenant\Admin\Inbox;

use App\Enums\Inbox\ControlState;
use App\Http\Controllers\Controller;
use App\Models\Channel\Channel;
use App\Models\Inbox\Conversation;
use App\Models\Sla\SlaInstance;
use App\Models\Team;
use App\Models\User;
use App\Services\Inbox\ConversationControlService;
use App\Services\Inbox\ConversationService;
use App\Services\SaaS\TenantFeatureService;
use App\Services\Sla\SlaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Inertia\Inertia;
use Inertia\Response;

class ConversationController extends Controller
{
    public function __construct(private readonly ConversationService $service, private readonly SlaService $sla, private readonly ConversationControlService $control) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Conversation::class);
        $filters = $request->validate(['view' => ['nullable', 'in:all,mine,unassigned,mentions,snoozed,open,pending,closed'], 'team' => ['nullable', 'integer'], 'channel' => ['nullable', 'integer'], 'priority' => ['nullable', 'in:low,normal,high,urgent'], 'search' => ['nullable', 'string', 'max:255']]);
        $view = $filters['view'] ?? 'all';
        $user = $request->user('tenant');
        $query = Conversation::query()->with([
            'contact:id,public_uuid,display_name,email,avatar_path',
            'channel:id,public_uuid,name,type',
            'assignee:id,name',
            'team:id,name',
            'latestMessage',
            'tags:id,public_uuid,name,color',
            // A small amount of AI context lets an agent spot risk and
            // urgency directly from the queue, before opening a thread.
            'aiInsight:id,conversation_id,urgency,sentiment',
        ]);
        match ($view) {
            'mine' => $query->where('assignee_id', $user->id), 'unassigned' => $query->whereNull('assignee_id'),
            'mentions' => $query->whereHas('messages.mentions', fn ($q) => $q->where('user_id', $user->id)->whereNull('read_at')),
            'snoozed' => $query->where('status', 'snoozed'), 'open', 'pending', 'closed' => $query->where('status', $view), default => null,
        };
        $query->when($filters['team'] ?? null, fn ($q, $id) => $q->where('team_id', $id))->when($filters['channel'] ?? null, fn ($q, $id) => $q->where('channel_id', $id))->when($filters['priority'] ?? null, fn ($q, $priority) => $q->where('priority', $priority))
            ->when($filters['search'] ?? null, fn ($q, $search) => $q->where(fn ($q) => $q->where('subject', 'like', "%{$search}%")->orWhereHas('contact', fn ($q) => $q->where('display_name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"))));

        return Inertia::render('Tenant/Admin/Inbox/Index', ['conversations' => $query->orderByDesc('last_message_at')->paginate(30)->withQueryString(), 'filters' => $filters, 'teams' => Team::query()->where('status', 'active')->orderBy('name')->get(['id', 'name']), 'channels' => Channel::query()->where('status', 'active')->orderBy('name')->get(['id', 'name', 'type']),
            'overview' => [
                'unread' => Conversation::query()->where('unread_count', '>', 0)->count(),
                'unassigned' => Conversation::query()->whereNull('assignee_id')->whereNotIn('status', ['resolved', 'closed'])->count(),
                'urgent' => Conversation::query()->whereIn('priority', ['urgent', 'high'])->whereNotIn('status', ['resolved', 'closed'])->count(),
            ],
            // Assignable teammates, for the bulk-assign control on the list.
            'users' => User::query()->where('status', 'active')->orderBy('name')->get(['id', 'name'])]);
    }

    public function show(Conversation $conversation): Response
    {
        Gate::authorize('view', $conversation);
        $conversation->update(['unread_count' => 0]);
        $conversation->load(['contact.company:id,public_uuid,name', 'contact.contactPoints', 'channel.emailSettings', 'team:id,name', 'assignee:id,name', 'followers:id,name', 'tags:id,public_uuid,name,color']);
        $messages = $conversation->messages()->with(['attachments', 'mentions.user:id,name'])->latest()->paginate(50)->through(function ($message) {
            $message->attachments->each(fn ($attachment) => $attachment->setAttribute('download_url', URL::temporarySignedRoute('tenant.admin.inbox.attachments.download', now()->addMinutes(10), $attachment)));

            return $message;
        });
        $aiEnabled = request()->user('tenant')->can('ai.copilot.use') && app(TenantFeatureService::class)->enabled('ai_platform');

        return Inertia::render('Tenant/Admin/Inbox/Show', [
            'conversation' => $conversation, 'messages' => $messages,
            'users' => User::query()->where('status', 'active')->orderBy('name')->get(['id', 'name']),
            'teams' => Team::query()->where('status', 'active')->orderBy('name')->get(['id', 'name']),
            'sla' => SlaInstance::query()
                ->with('policy:id,name')
                ->where('resource_type', 'conversation')
                ->where('resource_id', $conversation->id)
                ->first(),
            'replyTarget' => [
                'available' => filled($conversation->recipientAddress()),
                'channel' => $conversation->channel?->type,
                'label' => match ($conversation->channel?->type) {
                    'email' => $conversation->contact?->email,
                    'sms', 'whatsapp' => $conversation->contact?->phone,
                    default => $conversation->contact?->display_name,
                },
            ],
            'ai' => $aiEnabled ? [
                'insight' => $conversation->aiInsight()->first(),
                'suggestions' => $conversation->aiSuggestions()->latest()->limit(10)->get()->map(fn ($suggestion) => [
                    'public_uuid' => $suggestion->public_uuid, 'type' => $suggestion->type, 'text' => $suggestion->text,
                    'citations' => $suggestion->citations ?? [], 'status' => $suggestion->status->value,
                    'created_at' => $suggestion->created_at,
                ]),
            ] : null,
        ]);
    }

    public function reply(Request $request, Conversation $conversation): RedirectResponse
    {
        Gate::authorize('reply', $conversation);
        $data = $request->validate(['body' => ['required', 'string', 'max:50000'], 'message_type' => ['required', 'in:text,note']]);
        if ($data['message_type'] !== 'note' && ! $conversation->loadMissing(['channel', 'contact'])->recipientAddress()) {
            return back()->withErrors(['body' => 'This conversation has no reachable recipient on its current channel. Update the customer contact details before sending a reply.']);
        }
        $message = $this->service->reply($conversation->load(['channel.emailSettings', 'channel.credential', 'contact']), $request->user('tenant'), $data);

        if ($data['message_type'] !== 'note' && $message->status === 'failed') {
            return back()->withErrors(['body' => $message->failure_reason ?: 'The reply was saved, but the channel could not deliver it.']);
        }

        return back()->with('status', match (true) {
            $data['message_type'] === 'note' => 'Internal note added.',
            $message->status === 'pending' => 'Reply queued for delivery.',
            default => 'Reply sent.',
        });
    }

    public function assign(Request $request, Conversation $conversation): RedirectResponse
    {
        Gate::authorize('assign', $conversation);
        $data = $request->validate(['assignee_id' => ['nullable', 'exists:users,id'], 'team_id' => ['nullable', 'exists:teams,id'], 'reason' => ['nullable', 'string', 'max:255']]);
        $this->service->assign($conversation->load('contact'), $data['assignee_id'] ?? null, $data['team_id'] ?? null, $request->user('tenant'), $data['reason'] ?? null);

        return back()->with('status', 'Conversation assigned.');
    }

    public function update(Request $request, Conversation $conversation): RedirectResponse
    {
        Gate::authorize('update', $conversation);
        $data = $request->validate(['status' => ['sometimes', 'in:open,pending,waiting_on_customer,snoozed,resolved,closed'], 'priority' => ['sometimes', 'in:low,normal,high,urgent'], 'snoozed_until' => ['nullable', 'date', 'after:now']]);
        if (($data['status'] ?? null) === 'snoozed' && empty($data['snoozed_until'])) {
            return back()->withErrors(['snoozed_until' => 'Choose when this conversation should reopen.']);
        }
        if (isset($data['status'])) {
            $data['resolved_at'] = $data['status'] === 'resolved' ? now() : null;
            $data['closed_at'] = $data['status'] === 'closed' ? now() : null;
            if ($data['status'] !== 'snoozed') {
                $data['snoozed_until'] = null;
            }
        }
        $conversation->update($data);
        if (in_array($data['status'] ?? null, ['resolved', 'closed'], true)) {
            $this->sla->fulfillResolution($conversation);
            // Resolving hands the thread back to the AI. Without this,
            // `humanTookOver()` — which fires the moment a teammate sends a
            // single reply — silenced the bot on that conversation *forever*,
            // and `returnToAi()` was never called from anywhere in the app.
            // Every conversation a human ever touched therefore accumulated in
            // the `human` state and stopped being auto-answered, which reads
            // as "auto-reply randomly stopped working".
            //
            // Safe by construction: `returnToAi()` refuses to act on a
            // conversation still in `pending_human`, so a thread queued for a
            // person is never yanked back to the bot.
            $this->control->returnToAi($conversation);
        }

        return back()->with('status', 'Conversation updated.');
    }

    /**
     * Apply one action to several conversations at once.
     *
     * Triage is batch work — clearing thirty conversations one at a time is
     * where a support tool starts to feel slow — but every list screen offered
     * single-row actions only.
     *
     * Authorisation is checked per conversation rather than once for the
     * batch: the ids arrive from the client, and a user who can see the list
     * is not automatically permitted to act on every row in it. Conversations
     * that fail the check are skipped and counted, so the response tells the
     * truth about what actually happened instead of silently doing less than
     * it claims.
     */
    public function bulk(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', 'in:assign,status,read'],
            'ids' => ['required', 'array', 'min:1', 'max:100'],
            'ids.*' => ['integer'],
            'assignee_id' => ['nullable', 'exists:users,id'],
            'status' => ['nullable', 'in:open,pending,waiting_on_customer,resolved,closed'],
        ]);

        $conversations = Conversation::query()->whereIn('id', $data['ids'])->with('contact')->get();
        $applied = 0;
        $skipped = 0;

        foreach ($conversations as $conversation) {
            $ability = $data['action'] === 'assign' ? 'assign' : 'update';

            if (! Gate::allows($ability, $conversation)) {
                $skipped++;

                continue;
            }

            match ($data['action']) {
                'assign' => $this->service->assign($conversation, $data['assignee_id'] ?? null, $conversation->team_id, $request->user('tenant')),
                'read' => $conversation->update(['unread_count' => 0]),
                'status' => $this->applyBulkStatus($conversation, (string) $data['status']),
            };

            $applied++;
        }

        return back()->with('status', $skipped > 0
            ? "{$applied} conversation(s) updated. {$skipped} skipped: you do not have permission to change them."
            : "{$applied} conversation(s) updated.");
    }

    /** Mirrors `update()` so a bulk status change behaves exactly like a single one. */
    private function applyBulkStatus(Conversation $conversation, string $status): void
    {
        $conversation->update([
            'status' => $status,
            'resolved_at' => $status === 'resolved' ? now() : null,
            'closed_at' => $status === 'closed' ? now() : null,
            'snoozed_until' => null,
        ]);

        if (in_array($status, ['resolved', 'closed'], true)) {
            $this->sla->fulfillResolution($conversation);
            // Same reasoning as `update()`: resolving hands the thread back to
            // the AI so a later message is answered rather than ignored.
            $this->control->returnToAi($conversation);
        }
    }

    /**
     * Explicitly hand a conversation back to the AI.
     *
     * The counterpart to a teammate taking over. Taking over is implicit — it
     * happens on the first human reply — so handing back has to be explicit,
     * or there is no way out of the state at all short of resolving the thread.
     */
    public function returnToAi(Conversation $conversation): RedirectResponse
    {
        Gate::authorize('reply', $conversation);

        if ($conversation->control_state === ControlState::PendingHuman) {
            return back()->withErrors(['control_state' => 'This conversation is waiting for a teammate. Reply to it first, or resolve it.']);
        }

        $this->control->returnToAi($conversation);

        return back()->with('status', 'The AI assistant will answer this conversation again.');
    }

    public function follow(Request $request, Conversation $conversation): RedirectResponse
    {
        Gate::authorize('view', $conversation);
        $conversation->followers()->toggle($request->user('tenant')->id);

        return back()->with('status', 'Follower preference updated.');
    }
}
