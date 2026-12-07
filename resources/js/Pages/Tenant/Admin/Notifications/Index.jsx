import Badge from '@/Components/UI/Badge';
import Button from '@/Components/UI/Button';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { isSupported, permission, requestPermission } from '@/Lib/desktopNotifications';
import { Head, router } from '@inertiajs/react';
import { BellRing } from 'lucide-react';
import { useState } from 'react';

const EVENT_LABELS = {
    assignment: 'Assigned to me',
    mention: 'Mentioned in a note',
    sla_escalation: 'SLA escalation',
    ticket_update: 'Ticket updated',
    conversation_reply: 'Customer replied',
    ai_no_answer: 'AI could not answer',
    connection_alert: 'Connection alerts',
};

const EVENT_HINTS = {
    assignment: 'A teammate hands you a conversation.',
    mention: 'Someone @mentions you in an internal note.',
    sla_escalation: 'A conversation breaches its response or resolution target.',
    ticket_update: 'A ticket you are involved in changes.',
    conversation_reply: 'A customer replies on a conversation you own.',
    ai_no_answer: 'The AI could not answer a customer on a conversation you own.',
    connection_alert: 'A connection you own is close to its provider quota.',
};

const CHANNEL_LABELS = { in_app: 'In app', email: 'Email', browser: 'Desktop' };

/**
 * Asks the browser for notification permission.
 *
 * Has to be driven by a click: browsers ignore permission requests raised on
 * page load, and Chrome permanently blocks an origin that tries. Showing the
 * current state matters too — "Desktop" being ticked in the table below does
 * nothing until the browser itself has granted permission, and that mismatch
 * is otherwise invisible.
 */
function DesktopPermission() {
    const [state, setState] = useState(permission());

    if (!isSupported()) {
        return (
            <p className="rounded-md border border-slate-200 bg-slate-50 px-3 py-2 text-xs text-slate-500">
                This browser cannot show desktop notifications.
            </p>
        );
    }

    if (state === 'granted') {
        return (
            <p className="rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-xs text-emerald-800">
                Desktop notifications are on for this browser. Keep a PromptBot tab open to receive them.
            </p>
        );
    }

    if (state === 'denied') {
        return (
            <p className="rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-800">
                This browser is blocking notifications for PromptBot. Re-enable them in your browser&apos;s site
                settings, then reload this page.
            </p>
        );
    }

    return (
        <div className="rounded-md border border-slate-200 bg-slate-50 p-3">
            <p className="text-xs text-slate-600">
                Desktop alerts need your browser&apos;s permission as well as the Desktop switches below.
            </p>
            <Button
                size="sm"
                variant="brand"
                icon={BellRing}
                className="mt-2"
                onClick={() => requestPermission().then(setState)}
            >
                Enable desktop notifications
            </Button>
        </div>
    );
}

export default function Index({ notifications, preferences, defaults = {} }) {
    const events = Object.keys(EVENT_LABELS);

    const valueFor = (event, channel) => {
        const stored = preferences[event];
        if (stored && stored[channel] !== undefined && stored[channel] !== null) return Boolean(Number(stored[channel]));
        return Boolean(defaults[event]?.[channel]);
    };

    const save = (event, channel, value) => {
        const current = {
            event,
            in_app: valueFor(event, 'in_app'),
            email: valueFor(event, 'email'),
            browser: valueFor(event, 'browser'),
        };

        const next = { ...current, [channel]: value };
        // A desktop alert is a rendering of the in-app record, so it cannot be
        // delivered without one. The server implies this too; mirroring it here
        // stops the checkbox from appearing to accept a combination that
        // silently does nothing.
        if (channel === 'browser' && value) next.in_app = true;
        if (channel === 'in_app' && !value) next.browser = false;

        router.put(route('tenant.admin.notifications.preferences'), next, { preserveScroll: true });
    };

    return (
        <AuthenticatedLayout
            title="Notifications"
            heading="Notifications"
            description="Assignments, mentions, escalations, and customer activity."
            actions={<Button onClick={() => router.put(route('tenant.admin.notifications.read-all'))}>Mark all read</Button>}
        >
            <Head title="Notifications" />

            <div className="grid gap-5 lg:grid-cols-[1fr,360px]">
                <section className="divide-y rounded-lg border bg-white">
                    {notifications.data.map((row) => {
                        const data = typeof row.data === 'string' ? JSON.parse(row.data) : row.data;
                        const open = () => {
                            router.put(route('tenant.admin.notifications.read', row.id), {}, {
                                preserveScroll: true,
                                onSuccess: () => { if (data?.url) router.visit(data.url); },
                            });
                        };

                        return (
                            <button
                                key={row.id}
                                className={`block w-full p-4 text-left ${row.read_at ? 'opacity-60' : 'bg-brand-50/30'}`}
                                onClick={open}
                            >
                                <div className="flex justify-between gap-3">
                                    <p className="font-medium">{data?.title || row.type.replaceAll('_', ' ')}</p>
                                    {!row.read_at && <Badge tone="brand">New</Badge>}
                                </div>
                                <p className="mt-1 text-sm text-slate-500">
                                    {data?.message || data?.policy || 'Open the related item for details.'}
                                </p>
                            </button>
                        );
                    })}
                    {notifications.data.length === 0 && <p className="p-8 text-center text-slate-400">No notifications yet.</p>}
                </section>

                <aside className="space-y-4 rounded-lg border bg-white p-5">
                    <div>
                        <h2 className="font-semibold">Preferences</h2>
                        <p className="mt-1 text-xs text-slate-500">Choose how each kind of event reaches you.</p>
                    </div>

                    <DesktopPermission />

                    <div className="space-y-4">
                        {events.map((event) => (
                            <div key={event} className="rounded-md border border-slate-100 p-3">
                                <p className="text-sm font-medium">{EVENT_LABELS[event]}</p>
                                <p className="mt-0.5 text-[11px] leading-4 text-slate-500">{EVENT_HINTS[event]}</p>
                                <div className="mt-2 flex gap-4">
                                    {['in_app', 'email', 'browser'].map((channel) => (
                                        <label key={channel} className="flex items-center gap-1.5 text-xs text-slate-600">
                                            <input
                                                type="checkbox"
                                                className="rounded border-slate-300 text-brand-600 focus:ring-brand-500"
                                                checked={valueFor(event, channel)}
                                                onChange={(e) => save(event, channel, e.target.checked)}
                                            />
                                            {CHANNEL_LABELS[channel]}
                                        </label>
                                    ))}
                                </div>
                            </div>
                        ))}
                    </div>
                </aside>
            </div>
        </AuthenticatedLayout>
    );
}
