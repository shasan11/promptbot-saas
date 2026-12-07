<?php

namespace App\Http\Controllers\Tenant\Admin;

use App\Http\Controllers\Controller;
use App\Models\Inbox\Conversation;
use App\Models\NotificationPreference;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class NotificationController extends Controller
{
    public function index(Request $r): Response
    {
        $u = $r->user('tenant');

        return Inertia::render('Tenant/Admin/Notifications/Index', ['notifications' => DB::table('notifications')->where('notifiable_type', $u::class)->where('notifiable_id', $u->id)->latest()->paginate(50), 'preferences' => DB::table('notification_preferences')->where('user_id', $u->id)->get()->keyBy('event'), 'defaults' => collect(NotificationPreference::EVENTS)->mapWithKeys(fn (string $e) => [$e => NotificationPreference::defaultsFor($e)])]);
    }

    /**
     * Unread notifications, for the desktop-notification poller.
     *
     * A desktop alert has to be raised without a page navigation, so Inertia's
     * shared props cannot deliver it — the tab polls this instead.
     *
     * Only events whose `browser` preference is on are returned. That check
     * belongs on the server: the client cannot be trusted to filter, and
     * shipping notifications the user asked not to see would defeat the
     * setting entirely.
     */
    public function feed(Request $request): JsonResponse
    {
        $user = $request->user('tenant');

        $unread = DB::table('notifications')
            ->where('notifiable_type', $user::class)
            ->where('notifiable_id', $user->id)
            ->whereNull('read_at')
            ->latest()
            // A tab left open over a weekend must not raise fifty desktop
            // alerts at once; the bell still shows the true unread count.
            ->limit(10)
            ->get(['id', 'data', 'created_at']);

        $items = $unread->map(function ($row) use ($user) {
            $data = json_decode((string) $row->data, true) ?: [];
            $event = (string) ($data['event'] ?? '');

            if ($event === '' || ! NotificationPreference::resolve($user->id, $event)['browser']) {
                return null;
            }

            return [
                'id' => $row->id,
                'title' => $data['title'] ?? 'Notification',
                'message' => $data['message'] ?? '',
                'url' => $data['url'] ?? null,
            ];
        })->filter()->values();

        return response()->json([
            'unread_count' => DB::table('notifications')->where('notifiable_type', $user::class)->where('notifiable_id', $user->id)->whereNull('read_at')->count(),
            // The sidebar's inbox badge rides along on this poll rather than
            // opening a second one: it is the same 30-second cadence, the same
            // authenticated request, and one query more.
            'inbox_unread' => $user->can('inbox.view') ? Conversation::query()->where('unread_count', '>', 0)->count() : 0,
            'items' => $items,
        ]);
    }

    public function read(Request $r, string $id): RedirectResponse
    {
        $u = $r->user('tenant');
        DB::table('notifications')->where('id', $id)->where('notifiable_type', $u::class)->where('notifiable_id', $u->id)->update(['read_at' => now(), 'updated_at' => now()]);

        return back();
    }

    public function readAll(Request $r): RedirectResponse
    {
        $u = $r->user('tenant');
        DB::table('notifications')->where('notifiable_type', $u::class)->where('notifiable_id', $u->id)->whereNull('read_at')->update(['read_at' => now(), 'updated_at' => now()]);

        return back()->with('status', 'All notifications marked read.');
    }

    public function preference(Request $r): RedirectResponse
    {
        $u = $r->user('tenant');
        $d = $r->validate(['event' => ['required', 'in:assignment,mention,sla_escalation,ticket_update,conversation_reply,ai_no_answer'], 'in_app' => ['required', 'boolean'], 'email' => ['required', 'boolean'], 'browser' => ['required', 'boolean']]);
        DB::table('notification_preferences')->updateOrInsert(['user_id' => $u->id, 'event' => $d['event']], array_merge($d, ['created_at' => now(), 'updated_at' => now()]));

        return back()->with('status','Notification preference saved.');
    }
}
