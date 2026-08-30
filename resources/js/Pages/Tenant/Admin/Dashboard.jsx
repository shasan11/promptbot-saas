import Avatar from '@/Components/UI/Avatar';
import Badge from '@/Components/UI/Badge';
import Button from '@/Components/UI/Button';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, usePage } from '@inertiajs/react';
import {
    ArrowRight,
    ArrowUpRight,
    BellRing,
    CalendarClock,
    Cable,
    CheckCircle2,
    CheckSquare,
    Circle,
    Inbox,
    MessageSquareText,
    Plus,
    Settings,
    Sparkles,
    TicketCheck,
    UserPlus,
    Users,
    Zap,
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

export default function Dashboard({ tenant, stats = {}, activity = [], recentConversations = [], priorityTasks = [], recentUsers = [] }) {
    const { auth } = usePage().props;
    const permissions = auth?.permissions || [];
    const user = auth?.user;
    const can = (permission) => permissions.includes(permission);

    const unread = stats.unreadConversations ?? 0;
    const overdue = stats.overdueTasks ?? 0;
    const unresolved = stats.unresolvedTickets ?? 0;
    const needsAttention = stats.connectionsNeedingAttention ?? 0;

    /* One honest sentence about the state of the workspace, instead of a slogan. */
    const attention = [
        unread > 0 && can('inbox.view') ? `${count(unread, 'conversation')} waiting on a reply` : null,
        overdue > 0 && can('tasks.view') ? `${count(overdue, 'task')} past due` : null,
        unresolved > 0 && can('tickets.view') ? `${count(unresolved, 'ticket')} still open` : null,
        needsAttention > 0 && can('connections.view') ? `${count(needsAttention, 'connection')} needing attention` : null,
    ].filter(Boolean);

    const summary = attention.length
        ? `${attention.slice(0, -1).join(', ')}${attention.length > 1 ? ' and ' : ''}${attention[attention.length - 1]}.`
        : 'Nothing needs your attention right now. The queues are clear.';

    const hasSettingsConfigured = (stats.settings ?? 0) > 0;
    const checklist = [
        { label: 'Workspace provisioned', done: true },
        { label: 'Company settings configured', done: hasSettingsConfigured, href: can('workspace.view') ? route('tenant.admin.administration.workspace.edit', 'general') : null },
        { label: 'Support channel connected', done: (stats.activeChannels ?? 0) > 0, href: can('channels.view') ? route('tenant.admin.channels.index') : null },
        { label: 'Team members invited', done: (stats.users ?? 0) > 1, href: can('invitations.create') ? route('tenant.admin.administration.invitations.create') : null },
    ];
    const completed = checklist.filter((item) => item.done).length;
    const setupPercent = Math.round((completed / checklist.length) * 100);
    const setupDone = completed === checklist.length;

    const quickActions = [
        can('customers.create') && { label: 'Add contact', icon: UserPlus, href: route('tenant.admin.customers.contacts.create') },
        can('channels.create') && { label: 'Add channel', icon: Zap, href: route('tenant.admin.channels.create') },
        { label: 'Notifications', icon: BellRing, href: route('tenant.admin.notifications.index') },
        can('workspace.view') && { label: 'Settings', icon: Settings, href: route('tenant.admin.administration.workspace.edit', 'general') },
    ].filter(Boolean);

    return (
        <AuthenticatedLayout title="Dashboard">
            <Head title="Dashboard" />

            {/* Page heading — plain and readable, so the dark top bar stays the only heavy element. */}
            <header className="mb-5 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                <div className="min-w-0">
                    <p className="flex items-center gap-1.5 text-xs font-medium text-slate-500">
                        <CalendarClock className="h-3.5 w-3.5" aria-hidden="true" />
                        {new Date().toLocaleDateString([], { weekday: 'long', day: 'numeric', month: 'long' })}
                    </p>

                    <h1 className="mt-1.5 text-xl font-bold tracking-tight text-slate-900 sm:text-[26px]">
                        {greeting()}, {user?.name?.split(' ')[0] || 'there'}.
                    </h1>

                    <p className="mt-1 max-w-2xl text-sm text-slate-500">
                        {summary} {tenant?.companyName ? `Here is how ${tenant.companyName} is doing.` : ''}
                    </p>
                </div>

                <div className="flex shrink-0 flex-wrap gap-2">
                    {can('inbox.view') && <Button href={route('tenant.admin.inbox.index')} variant="brand" size="sm" icon={Inbox}>Open inbox</Button>}
                    {can('tickets.create') && <Button href={route('tenant.admin.tickets.create')} variant="secondary" size="sm" icon={Plus}>New ticket</Button>}
                </div>
            </header>

            <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
                {can('inbox.view') && (
                    <MetricCard
                        label="Open conversations"
                        value={stats.openConversations ?? 0}
                        detail={unread ? `${count(unread, 'thread')} with unread messages` : 'Everything has been read'}
                        icon={MessageSquareText}
                        href={route('tenant.admin.inbox.index')}
                    />
                )}
                {can('tickets.view') && (
                    <MetricCard
                        label="Unresolved tickets"
                        value={unresolved}
                        detail={unresolved ? 'Still moving through the queues' : 'Every ticket has been closed out'}
                        icon={TicketCheck}
                        tone="blue"
                        href={route('tenant.admin.tickets.index')}
                    />
                )}
                {can('tasks.view') && (
                    <MetricCard
                        label="Open tasks"
                        value={stats.openTasks ?? 0}
                        detail={overdue ? `${count(overdue, 'task')} past the due date` : 'Nothing overdue'}
                        icon={CheckSquare}
                        tone="amber"
                        href={route('tenant.admin.tasks.index')}
                    />
                )}
                {can('customers.view') && (
                    <MetricCard
                        label="Contacts"
                        value={stats.contacts ?? 0}
                        detail={`Reachable on ${count(stats.activeChannels ?? 0, 'active channel')}`}
                        icon={Users}
                        tone="violet"
                        href={route('tenant.admin.customers.contacts.index')}
                    />
                )}
                {can('connections.view') && (
                    <MetricCard
                        label="Active connections"
                        value={stats.activeConnections ?? 0}
                        detail={needsAttention ? `${count(needsAttention, 'connection')} need attention` : 'All connections healthy'}
                        icon={Cable}
                        tone="teal"
                        href={route('tenant.admin.connections.index')}
                    />
                )}
            </div>

            <div className="mt-4 grid gap-4 xl:grid-cols-[minmax(0,1.45fr)_minmax(19rem,.75fr)]">
                <div className="space-y-4">
                    <ActivityChart activity={activity} />
                    {can('inbox.view') && <RecentConversations conversations={recentConversations} />}
                </div>

                <div className="space-y-4">
                    {can('tasks.view') && <PriorityTasks tasks={priorityTasks} />}

                    <section className="rounded-lg border border-slate-200 bg-white p-5 shadow-soft">
                        <div className="flex items-start justify-between gap-3">
                            <div>
                                <h2 className="text-sm font-semibold text-slate-900">Getting set up</h2>
                                <p className="mt-0.5 text-xs text-slate-500">
                                    {setupDone ? 'All done. Your workspace is ready.' : `${completed} of ${checklist.length} steps finished.`}
                                </p>
                            </div>

                            <span className="text-lg font-bold text-brand-700">{setupPercent}%</span>
                        </div>

                        <div className="mt-4 h-1.5 overflow-hidden rounded-full bg-slate-100">
                            <div className="h-full rounded-full bg-brand-500 transition-all duration-700" style={{ width: `${setupPercent}%` }} />
                        </div>

                        <ul className="mt-4 space-y-2.5">
                            {checklist.map((item) => (
                                <li key={item.label}>
                                    {item.done ? (
                                        <span className="flex items-center gap-2 text-xs text-slate-500">
                                            <CheckCircle2 className="h-3.5 w-3.5 shrink-0 text-brand-600" aria-hidden="true" />
                                            {item.label}
                                        </span>
                                    ) : item.href ? (
                                        <Link href={item.href} className="group flex items-center gap-2 text-xs font-medium text-slate-600 transition-colors hover:text-brand-700">
                                            <Circle className="h-3.5 w-3.5 shrink-0 text-slate-300" aria-hidden="true" />
                                            {item.label}
                                            <ArrowRight className="h-3 w-3 shrink-0 opacity-0 transition-opacity group-hover:opacity-100" aria-hidden="true" />
                                        </Link>
                                    ) : (
                                        <span className="flex items-center gap-2 text-xs text-slate-500">
                                            <Circle className="h-3.5 w-3.5 shrink-0 text-slate-300" aria-hidden="true" />
                                            {item.label}
                                        </span>
                                    )}
                                </li>
                            ))}
                        </ul>
                    </section>

                    <section className="rounded-lg border border-slate-200 bg-white p-5 shadow-soft">
                        <h2 className="flex items-center gap-1.5 text-sm font-semibold text-slate-900">
                            <Sparkles className="h-3.5 w-3.5 text-brand-600" aria-hidden="true" />
                            Jump straight in
                        </h2>

                        <div className="mt-3 grid grid-cols-2 gap-2">
                            {quickActions.map((action) => (
                                <Link
                                    key={action.label}
                                    href={action.href}
                                    className="rounded-md border border-slate-200 p-3 text-xs font-semibold text-slate-700 transition-colors hover:border-brand-200 hover:bg-brand-50 hover:text-brand-700"
                                >
                                    <action.icon className="mb-2 h-4 w-4" aria-hidden="true" />
                                    {action.label}
                                </Link>
                            ))}
                        </div>
                    </section>

                    {can('users.view') && recentUsers.length > 0 && (
                        <section className="rounded-lg border border-slate-200 bg-white p-5 shadow-soft">
                            <div className="flex items-center justify-between gap-3">
                                <h2 className="text-sm font-semibold text-slate-900">Your team</h2>
                                <Link
                                    href={route('tenant.admin.administration.users.index')}
                                    className="text-xs font-semibold text-brand-700 transition-colors hover:text-brand-800"
                                >
                                    Manage
                                </Link>
                            </div>

                            <div className="mt-3 flex items-center">
                                <div className="flex -space-x-2">
                                    {recentUsers.slice(0, 6).map((member) => (
                                        <Avatar key={member.id} name={member.name} size="sm" className="ring-2 ring-white dark:ring-slate-900" />
                                    ))}
                                </div>

                                <span className="ml-3 text-xs text-slate-500">
                                    {count(stats.users ?? recentUsers.length, 'person', 'people')} in this workspace
                                </span>
                            </div>
                        </section>
                    )}
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
