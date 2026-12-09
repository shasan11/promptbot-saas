import Avatar from '@/Components/UI/Avatar';
import Badge from '@/Components/UI/Badge';
import Button from '@/Components/UI/Button';
import InboxSetup from '@/Components/Tenant/InboxSetup';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, usePage } from '@inertiajs/react';
import {
    ArrowRight,
    ArrowUpRight,
    Cable,
    CheckCircle2,
    CheckSquare,
    Inbox,
    MessageSquareText,
    Plus,
    TicketCheck,
} from 'lucide-react';

const statusTones = { open: 'brand', pending: 'warning', waiting_on_customer: 'info', closed: 'neutral', resolved: 'neutral' };
const priorityTones = { urgent: 'danger', high: 'warning', normal: 'info', low: 'neutral' };

/** "3 tickets" / "1 ticket" — small thing, but it is what makes copy read like a person wrote it. */
function count(value, singular, plural = `${singular}s`) {
    return `${value} ${value === 1 ? singular : plural}`;
}

/** "waiting_on_customer" → "Waiting on customer". Sentence case, not Title Case. */
function humanize(value) {
    const text = String(value ?? '').replaceAll('_', ' ').trim();

    return text ? text[0].toUpperCase() + text.slice(1) : 'Not set';
}

function greeting() {
    const hour = new Date().getHours();

    if (hour < 5) return 'Working late';
    if (hour < 12) return 'Good morning';
    if (hour < 18) return 'Good afternoon';

    return 'Good evening';
}

/** Short, glanceable ages: "just now", "12m", "3h", "yesterday", "4 Mar". */
function timeAgo(value) {
    if (!value) return null;

    const then = new Date(value);
    const minutes = Math.round((Date.now() - then.getTime()) / 60000);

    if (minutes < 1) return 'just now';
    if (minutes < 60) return `${minutes}m ago`;
    if (minutes < 60 * 24) return `${Math.round(minutes / 60)}h ago`;
    if (minutes < 60 * 48) return 'yesterday';

    return then.toLocaleDateString([], { day: 'numeric', month: 'short' });
}

function dueLabel(value) {
    if (!value) return { text: 'No due date', overdue: false };

    const due = new Date(value);
    const startOfToday = new Date();
    startOfToday.setHours(0, 0, 0, 0);

    const days = Math.floor((due - startOfToday) / 86400000);

    if (days < 0) return { text: days === -1 ? 'Due yesterday' : `${Math.abs(days)} days overdue`, overdue: true };
    if (days === 0) return { text: 'Due today', overdue: false };
    if (days === 1) return { text: 'Due tomorrow', overdue: false };
    if (days < 7) return { text: `Due in ${days} days`, overdue: false };

    return { text: `Due ${due.toLocaleDateString([], { day: 'numeric', month: 'short' })}`, overdue: false };
}

function MetricCard({ label, value, detail, icon: Icon, tone = 'brand', href }) {
    const tones = {
        brand: 'bg-brand-500/10 text-brand-600 dark:text-brand-400',
        blue: 'bg-blue-500/10 text-blue-600 dark:text-blue-400',
        amber: 'bg-amber-500/10 text-amber-600 dark:text-amber-400',
        violet: 'bg-violet-500/10 text-violet-600 dark:text-violet-400',
        teal: 'bg-teal-500/10 text-teal-600 dark:text-teal-400',
    };

    const body = (
        <div className="group relative h-full overflow-hidden rounded-lg border border-slate-200 bg-white p-4 shadow-soft transition duration-200 hover:-translate-y-0.5 hover:border-brand-200 hover:shadow-soft-lg motion-reduce:transform-none">
            <div className="flex items-center gap-2.5">
                <span className={`flex h-8 w-8 shrink-0 items-center justify-center rounded-md ${tones[tone]}`}>
                    <Icon className="h-4 w-4" strokeWidth={2} aria-hidden="true" />
                </span>
                <p className="truncate text-[13px] font-medium text-slate-500">{label}</p>
                {href && (
                    <ArrowUpRight
                        className="ml-auto h-4 w-4 shrink-0 text-slate-300 opacity-0 transition group-hover:opacity-100"
                        aria-hidden="true"
                    />
                )}
            </div>

            <p className="mt-3 text-[28px] font-bold leading-none tracking-tight text-slate-900">{value}</p>
            <p className="mt-2 text-xs text-slate-500">{detail}</p>
        </div>
    );

    return href ? <Link href={href} className="block h-full">{body}</Link> : body;
}

function ActivityChart({ activity = [] }) {
    const maximum = Math.max(1, ...activity.flatMap((day) => [day.conversations, day.tickets]));
    const conversations = activity.reduce((total, day) => total + day.conversations, 0);
    const tickets = activity.reduce((total, day) => total + day.tickets, 0);
    const today = new Date().toISOString().slice(0, 10);
    const height = (value) => `${value ? Math.max(6, (value / maximum) * 100) : 2}%`;

    return (
        <section className="rounded-lg border border-slate-200 bg-white shadow-soft">
            <div className="flex flex-wrap items-start justify-between gap-3 border-b border-slate-100 px-5 py-4">
                <div>
                    <h2 className="text-sm font-semibold text-slate-900">This week at a glance</h2>
                    <p className="mt-0.5 text-xs text-slate-500">
                        {conversations + tickets === 0
                            ? 'Nothing has come in over the last seven days.'
                            : `${count(conversations, 'conversation')} and ${count(tickets, 'ticket')} in the last seven days.`}
                    </p>
                </div>

                <div className="flex items-center gap-4 text-[11px] font-medium text-slate-500">
                    <span className="flex items-center gap-1.5"><span className="h-2 w-2 rounded-full bg-brand-500" aria-hidden="true" /> Conversations</span>
                    <span className="flex items-center gap-1.5"><span className="h-2 w-2 rounded-full bg-slate-400" aria-hidden="true" /> Tickets</span>
                </div>
            </div>

            <div className="px-5 pb-4 pt-6">
                <div className="relative h-40">
                    {/* Gridlines use a remapped neutral so they survive the dark theme. */}
                    {[0, 25, 50, 75, 100].map((offset) => (
                        <span
                            key={offset}
                            className="absolute inset-x-0 h-px bg-slate-100"
                            style={{ bottom: `${offset}%` }}
                            aria-hidden="true"
                        />
                    ))}

                    <div className="relative flex h-full items-end gap-1.5">
                        {activity.map((day) => (
                            <div key={day.date} className="group relative flex h-full flex-1 items-end justify-center gap-1">
                                <span className="pointer-events-none absolute -top-1 left-1/2 z-10 hidden -translate-x-1/2 whitespace-nowrap rounded-md bg-slate-900 px-2 py-1 text-[11px] font-medium text-white shadow-soft-lg group-hover:block">
                                    {day.conversations} chats · {day.tickets} tickets
                                </span>

                                <div
                                    className="w-full max-w-[14px] rounded-t-[3px] bg-brand-500/85 transition-all duration-300 group-hover:bg-brand-500"
                                    style={{ height: height(day.conversations) }}
                                />
                                <div
                                    className="w-full max-w-[14px] rounded-t-[3px] bg-slate-300 transition-all duration-300 group-hover:bg-slate-400 dark:bg-slate-600"
                                    style={{ height: height(day.tickets) }}
                                />
                            </div>
                        ))}
                    </div>
                </div>

                <div className="mt-3 flex gap-1.5 border-t border-slate-100 pt-2">
                    {activity.map((day) => (
                        <span
                            key={day.date}
                            className={`flex-1 text-center text-[11px] ${
                                day.date === today ? 'font-semibold text-slate-700' : 'text-slate-400'
                            }`}
                        >
                            {day.date === today ? 'Today' : day.label}
                        </span>
                    ))}
                </div>
            </div>
        </section>
    );
}

function RecentConversations({ conversations = [] }) {
    return (
        <section className="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-soft">
            <div className="flex items-center justify-between gap-3 border-b border-slate-100 px-5 py-4">
                <div>
                    <h2 className="text-sm font-semibold text-slate-900">Latest conversations</h2>
                    <p className="mt-0.5 text-xs text-slate-500">Who has been in touch most recently.</p>
                </div>

                <Link
                    href={route('tenant.admin.inbox.index')}
                    className="flex shrink-0 items-center gap-1 text-xs font-semibold text-brand-700 transition-colors hover:text-brand-800"
                >
                    Open inbox <ArrowRight className="h-3.5 w-3.5" aria-hidden="true" />
                </Link>
            </div>

            {conversations.length ? (
                <div className="divide-y divide-slate-100">
                    {conversations.map((conversation) => (
                        <Link
                            key={conversation.public_uuid}
                            href={route('tenant.admin.inbox.show', conversation.public_uuid)}
                            className="flex items-center gap-3 px-5 py-3 transition-colors hover:bg-slate-50"
                        >
                            <Avatar name={conversation.contact?.display_name || 'Customer'} size="sm" />

                            <div className="min-w-0 flex-1">
                                <div className="flex items-center gap-2">
                                    <p className="truncate text-sm font-semibold text-slate-800">
                                        {conversation.contact?.display_name || 'Someone new'}
                                    </p>
                                    {conversation.unread_count > 0 && (
                                        <span className="h-1.5 w-1.5 shrink-0 rounded-full bg-brand-500" aria-hidden="true" />
                                    )}
                                </div>

                                <p className="mt-0.5 truncate text-xs text-slate-500">
                                    {conversation.subject || 'No subject'}
                                    <span className="text-slate-300"> · </span>
                                    {conversation.channel?.name || 'Support'}
                                    {timeAgo(conversation.last_message_at) && (
                                        <>
                                            <span className="text-slate-300"> · </span>
                                            {timeAgo(conversation.last_message_at)}
                                        </>
                                    )}
                                </p>
                            </div>

                            <div className="hidden shrink-0 items-center gap-2 sm:flex">
                                <Badge tone={priorityTones[conversation.priority] || 'neutral'}>{humanize(conversation.priority)}</Badge>
                                <Badge tone={statusTones[conversation.status] || 'neutral'}>{humanize(conversation.status)}</Badge>
                            </div>
                        </Link>
                    ))}
                </div>
            ) : (
                <div className="px-5 py-12 text-center">
                    <span className="mx-auto flex h-11 w-11 items-center justify-center rounded-full bg-slate-100">
                        <MessageSquareText className="h-5 w-5 text-slate-400" aria-hidden="true" />
                    </span>
                    <p className="mt-3 text-sm font-semibold text-slate-800">It is quiet in here</p>
                    <p className="mt-1 text-xs text-slate-500">As soon as a customer writes in, the conversation shows up here.</p>
                </div>
            )}
        </section>
    );
}

function PriorityTasks({ tasks = [] }) {
    return (
        <section className="rounded-lg border border-slate-200 bg-white shadow-soft">
            <div className="flex items-center justify-between gap-3 border-b border-slate-100 px-5 py-4">
                <div>
                    <h2 className="text-sm font-semibold text-slate-900">Up next</h2>
                    <p className="mt-0.5 text-xs text-slate-500">Tasks with the closest due dates.</p>
                </div>

                <Link
                    href={route('tenant.admin.tasks.index')}
                    className="shrink-0 text-xs font-semibold text-brand-700 transition-colors hover:text-brand-800"
                >
                    View all
                </Link>
            </div>

            <div className="p-2">
                {tasks.length ? (
                    tasks.map((task) => {
                        const due = dueLabel(task.due_at);

                        return (
                            <Link
                                key={task.public_uuid}
                                href={route('tenant.admin.tasks.show', task.public_uuid)}
                                className="flex items-start gap-3 rounded-md px-3 py-2.5 transition-colors hover:bg-slate-50"
                            >
                                <span
                                    className={`mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full ${
                                        due.overdue
                                            ? 'bg-rose-500/10 text-rose-600 dark:text-rose-400'
                                            : 'bg-slate-100 text-slate-500'
                                    }`}
                                >
                                    <CheckSquare className="h-3.5 w-3.5" aria-hidden="true" />
                                </span>

                                <span className="min-w-0 flex-1">
                                    <span className="block truncate text-[13px] font-medium text-slate-800">{task.title}</span>
                                    <span
                                        className={`mt-0.5 block truncate text-[11px] ${
                                            due.overdue ? 'font-semibold text-rose-600 dark:text-rose-400' : 'text-slate-500'
                                        }`}
                                    >
                                        {due.text} · {task.assignee?.name || 'Nobody assigned yet'}
                                    </span>
                                </span>

                                <Badge tone={priorityTones[task.priority] || 'neutral'}>{humanize(task.priority)}</Badge>
                            </Link>
                        );
                    })
                ) : (
                    <div className="px-3 py-9 text-center">
                        <CheckCircle2 className="mx-auto h-6 w-6 text-brand-500" aria-hidden="true" />
                        <p className="mt-2 text-sm font-medium text-slate-700">Nothing on the list</p>
                        <p className="mt-1 text-xs text-slate-500">Every task is done or scheduled for later.</p>
                    </div>
                )}
            </div>
        </section>
    );
}

export default function Dashboard({ tenant, stats = {}, activity = [], recentConversations = [], priorityTasks = [], inboxSetup }) {
    const { auth } = usePage().props;
    const can = (permission) => auth?.permissions?.includes(permission);
    const firstName = auth?.user?.name?.split(' ')[0];
    const settingUp = inboxSetup && inboxSetup.step !== 'complete';
    const showQueues = !settingUp || (stats.activeChannels ?? 0) > 0;
    const canSetUpAI = tenant?.aiEnabled && can('ai.view');

    const metrics = [
        can('inbox.view') && {
            label: 'Unread conversations', value: stats.unreadConversations ?? 0, icon: MessageSquareText,
            detail: count(stats.openConversations ?? 0, 'open conversation'), href: route('tenant.admin.inbox.index'),
        },
        can('tickets.view') && {
            label: 'Unresolved tickets', value: stats.unresolvedTickets ?? 0, icon: TicketCheck, tone: 'blue',
            detail: 'View tickets', href: route('tenant.admin.tickets.index'),
        },
        can('tasks.view') && {
            label: 'Overdue tasks', value: stats.overdueTasks ?? 0, icon: CheckSquare, tone: 'amber',
            detail: count(stats.openTasks ?? 0, 'open task'), href: route('tenant.admin.tasks.index'),
        },
    ].filter(Boolean);

    return (
        <AuthenticatedLayout title="Home">
            <Head title="Home" />

            <div className="mx-auto max-w-6xl">
                <header className="mb-6 flex flex-wrap items-end justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight text-slate-950 sm:text-3xl">
                            {firstName ? `${greeting()}, ${firstName}` : 'Home'}
                        </h1>
                        {tenant?.companyName && <p className="mt-1 text-sm text-slate-600">{tenant.companyName}</p>}
                    </div>
                    <div className="flex flex-wrap gap-2">
                        {can('inbox.view') && showQueues && (
                            <Button href={route('tenant.admin.inbox.index')} icon={Inbox} variant={settingUp ? 'secondary' : 'brand'} size="lg">Open Inbox</Button>
                        )}
                        {!settingUp && can('tickets.create') && (
                            <Button href={route('tenant.admin.tickets.create')} icon={Plus} variant="secondary" size="lg">New ticket</Button>
                        )}
                    </div>
                </header>

                {inboxSetup && <InboxSetup setup={inboxSetup} />}

                {showQueues && metrics.length > 0 && (
                    <div className="grid gap-3 sm:grid-cols-3">
                        {metrics.map((metric) => <MetricCard key={metric.label} {...metric} />)}
                    </div>
                )}

                {showQueues && (can('inbox.view') || can('tasks.view')) && (
                    <div className="mt-5 grid items-start gap-4 lg:grid-cols-2">
                        {can('inbox.view') && <RecentConversations conversations={recentConversations} />}
                        {can('tasks.view') && <PriorityTasks tasks={priorityTasks} />}
                    </div>
                )}

                {can('connections.view') && stats.connectionsNeedingAttention > 0 && (
                    <Link href={route('tenant.admin.connections.index')} className="mt-5 flex items-center gap-2 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-900 hover:underline dark:border-amber-800 dark:bg-amber-950/30 dark:text-amber-200">
                        <Cable className="h-4 w-4 shrink-0" aria-hidden="true" />
                        {count(stats.connectionsNeedingAttention, 'integration needs attention', 'integrations need attention')}
                    </Link>
                )}

                {!settingUp && (can('reports.view') || can('invitations.create') || canSetUpAI) && (
                    <div className="mt-6 flex flex-wrap gap-2">
                        {can('reports.view') && <Button href={route('tenant.admin.reports.index')} variant="ghost">View reports</Button>}
                        {can('invitations.create') && <Button href={route('tenant.admin.administration.invitations.create')} variant="ghost">Invite a teammate</Button>}
                        {canSetUpAI && <Button href={route('tenant.admin.ai.index')} variant="ghost">AI replies</Button>}
                    </div>
                )}

                {!settingUp && can('inbox.view') && can('tickets.view') && (
                    <details className="mt-4 rounded-lg border border-slate-200 bg-white">
                        <summary className="cursor-pointer px-4 py-3 text-sm font-semibold text-slate-800">Activity over the last 7 days</summary>
                        <div className="px-3 pb-3"><ActivityChart activity={activity} /></div>
                    </details>
                )}
            </div>
        </AuthenticatedLayout>
    );
}
