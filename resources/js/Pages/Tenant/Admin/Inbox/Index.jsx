import Pagination from '@/Components/UI/Pagination';
import Avatar from '@/Components/UI/Avatar';
import Badge from '@/Components/UI/Badge';
import Button from '@/Components/UI/Button';
import EmptyState from '@/Components/UI/EmptyState';
import SearchInput from '@/Components/UI/SearchInput';
import BulkActionBar from '@/Components/UI/BulkActionBar';
import useBulkSelection from '@/Lib/useBulkSelection';
import Select from '@/Components/UI/Select';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, router } from '@inertiajs/react';

import {
    Archive,
    AtSign,
    CircleAlert,
    CircleUserRound,
    Clock3,
    Inbox,
    MailOpen,
    MessageCircle,
    SlidersHorizontal,
    UserRoundCheck,
} from 'lucide-react';

import { useState } from 'react';


const views = [
    {
        key: 'all',
        label: 'All',
        icon: Inbox,
    },
    {
        key: 'mine',
        label: 'Mine',
        icon: CircleUserRound,
    },
    {
        key: 'unassigned',
        label: 'Unassigned',
        icon: UserRoundCheck,
    },
    {
        key: 'mentions',
        label: 'Mentions',
        icon: AtSign,
    },
    {
        key: 'snoozed',
        label: 'Snoozed',
        icon: Clock3,
    },
    {
        key: 'open',
        label: 'Open',
        icon: MailOpen,
    },
    {
        key: 'pending',
        label: 'Pending',
        icon: MessageCircle,
    },
    {
        key: 'closed',
        label: 'Closed',
        icon: Archive,
    },
];


const priorityTone = {
    urgent: 'danger',
    high: 'warning',
    normal: 'neutral',
    low: 'neutral',
};

const statusTone = {
    open: 'info',
    pending: 'warning',
    waiting_on_customer: 'warning',
    resolved: 'success',
    closed: 'neutral',
    snoozed: 'neutral',
};

const humanize = (value) => String(value || '').replaceAll('_', ' ').replace(/\b\w/g, (letter) => letter.toUpperCase());


const formatDate = (date) => {
    if (!date) return '';

    const value = new Date(date);
    const now = new Date();

    const sameDay =
        value.getDate() === now.getDate() &&
        value.getMonth() === now.getMonth() &&
        value.getFullYear() === now.getFullYear();

    if (sameDay) {
        return value.toLocaleTimeString([], {
            hour: '2-digit',
            minute: '2-digit',
        });
    }

    const yesterday = new Date();
    yesterday.setDate(now.getDate() - 1);

    const isYesterday =
        value.getDate() === yesterday.getDate() &&
        value.getMonth() === yesterday.getMonth() &&
        value.getFullYear() === yesterday.getFullYear();

    if (isYesterday) {
        return 'Yesterday';
    }

    return value.toLocaleDateString([], {
        month: 'short',
        day: 'numeric',
    });
};


export default function Index({
    conversations,
    filters,
    teams,
    channels,
    users = [],
    overview = {},
}) {
    const [search, setSearch] = useState(filters.search || '');
    const selection = useBulkSelection(conversations.data.map((conversation) => conversation.id));

    // Bulk requests preserve scroll and clear the selection on success, so the
    // bar disappears exactly when the rows it referred to have been updated.
    const runBulk = (payload) => router.post(
        route('tenant.admin.inbox.bulk'),
        { ids: selection.selected, ...payload },
        { preserveScroll: true, preserveState: true, onSuccess: () => selection.clear() },
    );

    const activeView = filters.view || 'all';

    const apply = (next = {}) => {
        router.get(
            route('tenant.admin.inbox.index'),
            {
                ...filters,
                search,
                ...next,
            },
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            },
        );
    };


    const submitSearch = (event) => {
        event.preventDefault();

        apply({
            search: search.trim(),
        });
    };


    return (
        <AuthenticatedLayout title="Inbox">
            <Head title="Inbox" />

            <header className="mb-6 flex flex-col gap-4 border-b border-slate-200/80 pb-5 xl:flex-row xl:items-end xl:justify-between">
                <div>
                    <p className="text-xs font-bold uppercase tracking-[0.16em] text-brand-700">Customer conversations</p>
                    <h1 className="mt-1 text-2xl font-bold tracking-tight text-slate-950 sm:text-3xl">Inbox</h1>
                    <p className="mt-1 text-sm text-slate-500">Triage what needs attention, then open a thread with the context already in view.</p>
                </div>
                <div className="grid grid-cols-3 gap-2 sm:w-auto">
                    <button type="button" onClick={() => apply({ view: 'all' })} className="min-w-[6.5rem] rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-left shadow-soft transition hover:border-brand-200 hover:bg-brand-50/40">
                        <span className="flex items-center gap-1.5 text-[11px] font-semibold text-slate-500"><MailOpen className="h-3.5 w-3.5 text-brand-600" />Unread</span>
                        <span className="mt-1 block text-lg font-bold tracking-tight text-slate-950">{overview.unread || 0}</span>
                    </button>
                    <button type="button" onClick={() => apply({ view: 'unassigned' })} className="min-w-[6.5rem] rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-left shadow-soft transition hover:border-brand-200 hover:bg-brand-50/40">
                        <span className="flex items-center gap-1.5 text-[11px] font-semibold text-slate-500"><UserRoundCheck className="h-3.5 w-3.5 text-brand-600" />Unassigned</span>
                        <span className="mt-1 block text-lg font-bold tracking-tight text-slate-950">{overview.unassigned || 0}</span>
                    </button>
                    <button type="button" onClick={() => apply({ priority: 'urgent' })} className="min-w-[6.5rem] rounded-xl border border-rose-100 bg-rose-50/40 px-3 py-2.5 text-left shadow-soft transition hover:border-rose-200 hover:bg-rose-50">
                        <span className="flex items-center gap-1.5 text-[11px] font-semibold text-rose-700"><CircleAlert className="h-3.5 w-3.5" />High priority</span>
                        <span className="mt-1 block text-lg font-bold tracking-tight text-rose-950">{overview.urgent || 0}</span>
                    </button>
                </div>
            </header>

            <div className="grid gap-x-5 lg:grid-cols-[8rem_minmax(0,1fr)] xl:gap-x-7">

                    {/* ==========================================
                        INBOX SIDEBAR
                    =========================================== */}

                    <aside className="mb-4 border-b border-slate-200/70 pb-2 lg:mb-0 lg:border-b-0 lg:border-r lg:border-slate-200/70 lg:pb-0 lg:pr-3">

                        <p className="hidden px-2 pb-3 text-[11px] font-bold uppercase tracking-[0.12em] text-slate-400 lg:block">Views</p>


                        {/* Mobile horizontal views */}
                        <div
                            className="
                                sidebar-scroll
                                flex gap-1
                                overflow-x-auto
                                pb-3
                                lg:hidden
                            "
                        >
                            {views.map((view) => {
                                const Icon = view.icon;

                                const active =
                                    activeView === view.key;

                                return (
                                    <button
                                        key={view.key}
                                        type="button"
                                        onClick={() =>
                                            apply({
                                                view: view.key,
                                            })
                                        }
                                        className={`
                                            flex shrink-0
                                            items-center gap-1.5
                                            relative
                                            px-2.5 py-2
                                            text-xs font-semibold
                                            transition-colors
                                            ${
                                                active
                                                    ? `
                                                        text-brand-700
                                                        after:absolute
                                                        after:bottom-0
                                                        after:left-2.5
                                                        after:right-2.5
                                                        after:h-[2px]
                                                        after:rounded-full
                                                        after:bg-brand-500
                                                    `
                                                    : `
                                                        text-slate-500
                                                        hover:text-slate-800
                                                    `
                                            }
                                        `}
                                    >
                                        <Icon className="h-3.5 w-3.5" />

                                        {view.label}
                                    </button>
                                );
                            })}
                        </div>


                        {/* Desktop sidebar views */}
                        <nav
                            className="hidden space-y-0.5 lg:block"
                            aria-label="Inbox views"
                        >
                            {views.map((view) => {
                                const Icon = view.icon;

                                const active =
                                    activeView === view.key;

                                return (
                                    <button
                                        key={view.key}
                                        type="button"
                                        onClick={() =>
                                            apply({
                                                view: view.key,
                                            })
                                        }
                                        className={`
                                            group relative
                                            flex w-full
                                            items-center
                                            gap-2
                                            rounded-md
                                            px-2 py-1.5
                                            text-left
                                            text-[12px]
                                            font-medium
                                            transition-colors
                                            ${
                                                active
                                                    ? `
                                                        text-brand-700
                                                    `
                                                    : `
                                                        text-slate-500
                                                        hover:text-slate-900
                                                    `
                                            }
                                        `}
                                    >
                                        {active && (
                                            <span className="absolute -left-3 h-5 w-[2px] rounded-full bg-brand-500" />
                                        )}

                                        <Icon
                                            className={`
                                                h-3.5 w-3.5
                                                shrink-0
                                                ${
                                                    active
                                                        ? 'text-brand-600'
                                                        : `
                                                            text-slate-400
                                                            group-hover:text-slate-600
                                                        `
                                                }
                                            `}
                                            strokeWidth={1.8}
                                        />

                                        <span className="flex-1">
                                            {view.label}
                                        </span>

                                    </button>
                                );
                            })}
                        </nav>
                    </aside>


                    {/* ==========================================
                        CONVERSATION AREA
                    =========================================== */}

                    <section className="flex min-w-0 flex-col">

                        {/* ======================================
                            FILTER TOOLBAR
                        ======================================= */}

                        <div className="pb-4">
                            <div
                                className="
                                    flex flex-col gap-2.5
                                    md:flex-row
                                    md:items-center
                                "
                            >
                                {/* Search */}
                                <form
                                    onSubmit={submitSearch}
                                    className="min-w-0 flex-1"
                                >
                                    <SearchInput
                                        value={search}
                                        onChange={setSearch}
                                        onClear={() => {
                                            setSearch('');

                                            apply({
                                                search: '',
                                            });
                                        }}
                                        placeholder="Search conversations..."
                                        className="w-full"
                                    />
                                </form>


                                {/* Filters */}
                                <div
                                    className="
                                        grid grid-cols-1 gap-2 sm:grid-cols-3
                                        md:flex
                                        md:shrink-0
                                    "
                                >
                                    <Select
                                        value={
                                            filters.team || ''
                                        }
                                        onChange={(event) =>
                                            apply({
                                                team:
                                                    event.target
                                                        .value,
                                            })
                                        }
                                        className="w-full md:w-40"
                                    >
                                        <option value="">
                                            All teams
                                        </option>

                                        {teams.map((team) => (
                                            <option
                                                key={team.id}
                                                value={team.id}
                                            >
                                                {team.name}
                                            </option>
                                        ))}
                                    </Select>


                                    <Select
                                        value={
                                            filters.channel ||
                                            ''
                                        }
                                        onChange={(event) =>
                                            apply({
                                                channel:
                                                    event.target
                                                        .value,
                                            })
                                        }
                                        className="w-full md:w-40"
                                    >
                                        <option value="">
                                            All channels
                                        </option>

                                        {channels.map(
                                            (channel) => (
                                                <option
                                                    key={
                                                        channel.id
                                                    }
                                                    value={
                                                        channel.id
                                                    }
                                                >
                                                    {
                                                        channel.name
                                                    }
                                                </option>
                                            ),
                                        )}
                                    </Select>

                                    <Select
                                        value={filters.priority || ''}
                                        onChange={(event) => apply({ priority: event.target.value })}
                                        className="w-full md:w-36"
                                    >
                                        <option value="">Any priority</option>
                                        <option value="urgent">Urgent</option>
                                        <option value="high">High</option>
                                        <option value="normal">Normal</option>
                                        <option value="low">Low</option>
                                    </Select>
                                </div>
                            </div>
                        </div>


                        {/* ======================================
                            LIST HEADER
                        ======================================= */}

                        <div className="flex items-center justify-between gap-3 border-b border-slate-200/70 px-0.5 pb-2.5 pt-1">
                            <div className="min-w-0">
                                <p className="text-[11px] font-semibold uppercase tracking-[0.12em] text-slate-500">
                                    {
                                        views.find(
                                            (view) =>
                                                view.key ===
                                                activeView,
                                        )?.label
                                    }{' '}
                                    conversations
                                </p>
                            </div>

                            <div className="flex items-center gap-1 text-xs text-slate-400">
                                <SlidersHorizontal className="h-3.5 w-3.5" />

                                <span className="hidden sm:inline">
                                    {conversations.total ??
                                        conversations.data
                                            .length}{' '}
                                    conversations
                                </span>
                            </div>
                        </div>


                        {/* ======================================
                            CONVERSATIONS
                        ======================================= */}

                        <div className="min-h-0 flex-1 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-soft">

                            {conversations.data.length ? (
                                <div className="divide-y divide-slate-200/70">

                                    {conversations.data.map(
                                        (conversation) => {
                                            const unread =
                                                conversation.unread_count >
                                                0;

                                            const name =
                                                conversation
                                                    .contact
                                                    ?.display_name ||
                                                'Unknown contact';

                                            const preview =
                                                conversation
                                                    .latest_message
                                                    ?.body ||
                                                conversation.subject ||
                                                'No message preview';

                                            const assignee =
                                                conversation
                                                    .assignee
                                                    ?.name ||
                                                conversation.team
                                                    ?.name ||
                                                'Unassigned';

                                            const channel =
                                                conversation
                                                    .channel?.type
                                                    ?.replaceAll(
                                                        '_',
                                                        ' ',
                                                    ) ||
                                                'Unknown';

                                            const status = conversation.status || 'open';
                                            const aiState = conversation.control_state === 'ai'
                                                ? 'AI active'
                                                : conversation.control_state === 'pending_human'
                                                    ? 'Needs human'
                                                    : 'Human owned';
                                            const aiUrgency = conversation.ai_insight?.urgency;

                                            return (
                                                <div key={conversation.public_uuid} className={`relative flex items-stretch transition-colors ${selection.isSelected(conversation.id) ? 'bg-brand-50/35' : ''}`}>
                                                    <label className="flex shrink-0 cursor-pointer items-center pl-1.5 pr-1" onClick={(e) => e.stopPropagation()}>
                                                        <span className="sr-only">Select conversation from {name}</span>
                                                        <input type="checkbox" className="h-4 w-4 rounded border-slate-300 text-brand-600 focus:ring-brand-500" checked={selection.isSelected(conversation.id)} onChange={() => selection.toggle(conversation.id)} />
                                                    </label>
                                                <Link



                                                    href={route(
                                                        'tenant.admin.inbox.show',
                                                        conversation.public_uuid,
                                                    )}
                                                    className={`
                                                        group
                                                        relative
                                                        block
                                                        min-w-0 flex-1
                                                        px-3 py-4
                                                        transition-colors
                                                        sm:px-3.5
                                                        ${
                                                            unread
                                                                ? 'bg-brand-50/15'
                                                                : 'bg-transparent'
                                                        }
                                                        hover:bg-slate-50/70
                                                    `}
                                                >
                                                    {/* Unread indicator */}
                                                    {unread && (
                                                        <span
                                                            className="
                                                                absolute
                                                                bottom-0
                                                                left-0
                                                                top-0
                                                                w-[2px]
                                                                rounded-r-full
                                                                bg-brand-500
                                                            "
                                                        />
                                                    )}


                                                    <div
                                                        className="
                                                            grid
                                                            min-w-0
                                                            grid-cols-[auto_minmax(0,1fr)]
                                                            gap-3
                                                            sm:grid-cols-[auto_minmax(0,1fr)_auto]
                                                        "
                                                    >

                                                        {/* Avatar */}
                                                        <div className="pt-0.5">
                                                            <div className="relative">
                                                                <Avatar
                                                                    name={
                                                                        name
                                                                    }
                                                                    size="sm"
                                                                />

                                                                {unread && (
                                                                    <span
                                                                        className="
                                                                            absolute
                                                                            -right-0.5
                                                                            -top-0.5
                                                                            h-2.5
                                                                            w-2.5
                                                                            rounded-full
                                                                            border-2
                                                                            border-white
                                                                            bg-brand-600
                                                                        "
                                                                    />
                                                                )}
                                                            </div>
                                                        </div>


                                                        {/* Main content */}
                                                        <div className="min-w-0">

                                                            {/* Customer and thread context */}
                                                            <div
                                                                className="
                                                                    flex
                                                                    min-w-0
                                                                    items-center
                                                                    gap-2
                                                                "
                                                            >
                                                                <span
                                                                    className={`
                                                                        min-w-0
                                                                        truncate
                                                                        text-sm
                                                                        ${
                                                                            unread
                                                                                ? 'font-bold text-slate-950'
                                                                                : 'font-semibold text-slate-800'
                                                                        }
                                                                    `}
                                                                >
                                                                    {name}
                                                                </span>


                                                                {conversation.priority &&
                                                                    conversation.priority !==
                                                                        'normal' && (
                                                                        <Badge
                                                                            tone={
                                                                                priorityTone[
                                                                                    conversation
                                                                                        .priority
                                                                                ]
                                                                            }
                                                                        >
                                                                            {
                                                                                humanize(conversation.priority)
                                                                            }
                                                                        </Badge>
                                                                    )}
                                                                <Badge tone={statusTone[status] || 'neutral'}>{humanize(status)}</Badge>
                                                            </div>

                                                            {conversation.contact?.email && (
                                                                <p className="mt-0.5 truncate text-xs text-slate-400">{conversation.contact.email}</p>
                                                            )}


                                                            {/* Preview */}
                                                            <p
                                                                className={`
                                                                    mt-1
                                                                    truncate
                                                                    text-sm
                                                                    leading-5
                                                                    ${
                                                                        unread
                                                                            ? 'font-medium text-slate-700'
                                                                            : 'text-slate-500'
                                                                    }
                                                                `}
                                                            >
                                                                {
                                                                    preview
                                                                }
                                                            </p>


                                                            {/* Bottom metadata */}
                                                            <div
                                                                className="
                                                                    mt-2
                                                                    flex
                                                                    min-w-0
                                                                    flex-wrap
                                                                    items-center
                                                                    gap-1.5
                                                                "
                                                            >
                                                                {/* Mobile channel */}
                                                                <span
                                                                    className="
                                                                        inline-flex
                                                                        items-center
                                                                        rounded-md
                                                                        bg-slate-100
                                                                        px-1.5
                                                                        py-0.5
                                                                        text-[10px]
                                                                        font-medium
                                                                        capitalize
                                                                        text-slate-500
                                                                        sm:hidden
                                                                    "
                                                                >
                                                                    {
                                                                        channel
                                                                    }
                                                                </span>


                                                                {conversation.tags?.map(
                                                                    (
                                                                        tag,
                                                                    ) => (
                                                                        <Badge
                                                                            key={
                                                                                tag.public_uuid
                                                                            }
                                                                        >
                                                                            {
                                                                                tag.name
                                                                            }
                                                                        </Badge>
                                                                    ),
                                                                )}

                                                                <span className={`rounded-md px-1.5 py-0.5 text-[10px] font-semibold ${conversation.control_state === 'pending_human' ? 'bg-amber-50 text-amber-700' : conversation.control_state === 'human' ? 'bg-slate-100 text-slate-600' : 'bg-brand-50 text-brand-700'}`}>{aiState}</span>

                                                                {aiUrgency && <Badge tone={aiUrgency === 'urgent' ? 'danger' : aiUrgency === 'high' ? 'warning' : 'neutral'}>AI: {humanize(aiUrgency)}</Badge>}

                                                                <span className="text-[11px] text-slate-400">{conversation.message_count || 0} messages</span>


                                                                {/* Mobile assignee */}
                                                                <span
                                                                    className="
                                                                        truncate
                                                                        text-[11px]
                                                                        text-slate-400
                                                                        sm:hidden
                                                                    "
                                                                >
                                                                    {
                                                                        assignee
                                                                    }
                                                                </span>
                                                            </div>
                                                        </div>


                                                        {/* Right metadata */}
                                                        <div
                                                            className="
                                                                hidden
                                                                min-w-[104px]
                                                                shrink-0
                                                                flex-col
                                                                items-end
                                                                text-right
                                                                sm:flex
                                                            "
                                                        >
                                                            <p
                                                                className={`
                                                                    text-xs
                                                                    ${
                                                                        unread
                                                                            ? 'font-semibold text-slate-700'
                                                                            : 'text-slate-400'
                                                                    }
                                                                `}
                                                            >
                                                                {formatDate(
                                                                    conversation.last_message_at,
                                                                )}
                                                            </p>


                                                            <span
                                                                className="
                                                                    mt-2
                                                                    inline-flex
                                                                    max-w-[118px]
                                                                    items-center
                                                                    rounded-md
                                                                    bg-slate-100/80
                                                                    px-1.5
                                                                    py-0.5
                                                                    text-[10px]
                                                                    font-medium
                                                                    capitalize
                                                                    text-slate-500
                                                                "
                                                            >
                                                                {
                                                                    channel
                                                                }
                                                            </span>


                                                            <p
                                                                className="
                                                                    mt-1.5
                                                                    max-w-[118px]
                                                                    truncate
                                                                    text-[11px]
                                                                    text-slate-400
                                                                "
                                                            >
                                                                {
                                                                    assignee
                                                                }
                                                            </p>
                                                        </div>

                                                    </div>


                                                    {/* Mobile date */}
                                                    <span
                                                        className="
                                                            absolute
                                                            right-3
                                                            top-3
                                                            text-[10px]
                                                            text-slate-400
                                                            sm:hidden
                                                        "
                                                    >
                                                        {formatDate(
                                                            conversation.last_message_at,
                                                        )}
                                                    </span>

                                                </Link>
                                                </div>
                                            );
                                        },
                                    )}

                                </div>
                            ) : (
                                <div
                                    className="
                                        flex min-h-[440px]
                                        items-center
                                        justify-center
                                        p-6
                                    "
                                >
                                    <EmptyState
                                        icon={Inbox}
                                        title="No conversations here"
                                        description="New customer messages will appear in this view."
                                        className="max-w-md"
                                    />
                                </div>
                            )}

                        </div>


                        {/* ======================================
                            PAGINATION
                        ======================================= */}

                        {conversations.data.length > 0 && (
                            <div className="border-t border-slate-200/70 px-1 py-3">
                                <Pagination
                                    links={
                                        conversations.links
                                    }
                                />
                            </div>
                        )}

                    </section>
            </div>

            <BulkActionBar count={selection.count} onClear={selection.clear} noun="conversation">
                <Select
                    aria-label="Assign selected conversations to"
                    className="h-8 w-40 text-xs text-slate-900"
                    value=""
                    onChange={(event) => event.target.value && runBulk({ action: 'assign', assignee_id: event.target.value })}
                >
                    <option value="">Assign to…</option>
                    <option value="">Unassigned</option>
                    {users.map((user) => <option key={user.id} value={user.id}>{user.name}</option>)}
                </Select>
                <Button size="sm" variant="secondary" onClick={() => runBulk({ action: 'read' })}>Mark read</Button>
                <Button size="sm" variant="secondary" onClick={() => runBulk({ action: 'status', status: 'resolved' })}>Resolve</Button>
                <Button size="sm" variant="secondary" onClick={() => runBulk({ action: 'status', status: 'closed' })}>Close</Button>
            </BulkActionBar>
        </AuthenticatedLayout>
    );
}
