import Pagination from '@/Components/UI/Pagination';
import EngagementShell from '@/Components/Tenant/Engagement/EngagementShell';
import Button from '@/Components/UI/Button';
import EmptyState from '@/Components/UI/EmptyState';
import Select from '@/Components/UI/Select';
import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    Camera, ChevronRight, Mail, MessageCircle, MessageSquareText, MessagesSquare, Phone, Plus, Send, UserRound, Users,
} from 'lucide-react';

const typeIcon = {
    email: Mail, web_chat: MessageCircle, whatsapp: Phone, messenger: MessageCircle, instagram: Camera,
    telegram: Send, sms: MessageSquareText,
};

const statusStyles = {
    active: { dot: 'bg-emerald-500', text: 'text-emerald-700 dark:text-emerald-400', label: 'Active' },
    draft: { dot: 'bg-amber-500', text: 'text-amber-700 dark:text-amber-400', label: 'Draft' },
    disabled: { dot: 'bg-slate-400', text: 'text-slate-500', label: 'Disabled' },
};

/** "3h ago" beats a timestamp for the only question this card answers: is it alive? */
function lastActive(value) {
    if (!value) return 'No messages yet';

    const minutes = Math.round((Date.now() - new Date(value).getTime()) / 60000);

    if (minutes < 1) return 'Active just now';
    if (minutes < 60) return `Active ${minutes}m ago`;
    if (minutes < 60 * 24) return `Active ${Math.round(minutes / 60)}h ago`;
    if (minutes < 60 * 48) return 'Active yesterday';

    return `Active ${Math.round(minutes / 1440)}d ago`;
}

function ChannelCard({ channel, typeLabel }) {
    const Icon = typeIcon[channel.type] || MessagesSquare;
    const status = statusStyles[channel.status] || statusStyles.disabled;

    return (
        <Link
            href={route('tenant.admin.channels.show', channel.public_uuid)}
            className="group flex flex-col rounded-xl border border-slate-200 bg-white p-4 shadow-soft transition duration-200 hover:-translate-y-0.5 hover:border-brand-300 hover:shadow-soft-lg motion-reduce:transform-none"
        >
            <div className="flex items-start gap-3">
                <span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-brand-500/10 text-brand-600 transition-colors group-hover:bg-brand-500/15 dark:text-brand-400">
                    <Icon className="h-5 w-5" strokeWidth={2} aria-hidden="true" />
                </span>

                <div className="min-w-0 flex-1">
                    <div className="flex items-center gap-2">
                        <h2 className="min-w-0 flex-1 truncate text-sm font-semibold text-slate-900 transition-colors group-hover:text-brand-700">
                            {channel.name}
                        </h2>
                        <ChevronRight className="h-4 w-4 shrink-0 text-slate-300 transition-transform group-hover:translate-x-0.5 group-hover:text-brand-500" aria-hidden="true" />
                    </div>

                    <p className="mt-0.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-slate-500">
                        <span>{typeLabel}</span>
                        <span className="text-slate-300" aria-hidden="true">·</span>
                        <span className={`inline-flex items-center gap-1.5 font-medium ${status.text}`}>
                            <span className={`h-1.5 w-1.5 rounded-full ${status.dot}`} aria-hidden="true" />
                            {status.label}
                        </span>
                    </p>
                </div>
            </div>

            <div className="mt-4 flex flex-wrap items-center gap-x-4 gap-y-1.5 border-t border-slate-100 pt-3 text-[11px] text-slate-500">
                <span className="flex min-w-0 items-center gap-1.5">
                    <Users className="h-3.5 w-3.5 shrink-0 text-slate-400" aria-hidden="true" />
                    <span className="truncate">{channel.team?.name || 'No team'}</span>
                </span>

                <span className="flex min-w-0 items-center gap-1.5">
                    <UserRound className="h-3.5 w-3.5 shrink-0 text-slate-400" aria-hidden="true" />
                    <span className="truncate">{channel.default_assignee?.name || 'Unassigned'}</span>
                </span>

                <span className="ml-auto shrink-0 text-slate-400">{lastActive(channel.last_activity_at)}</span>
            </div>
        </Link>
    );
}

export default function Index({ channels, catalog = [], filters = {} }) {
    const permissions = usePage().props.auth?.permissions || [];
    const apply = (next) => router.get(route('tenant.admin.channels.index'), { ...filters, ...next }, { preserveState: true, preserveScroll: true, replace: true });
    const total = channels.total ?? channels.data.length;
    const filtered = Boolean(filters.type || filters.status);
    const typeLabel = (type) => catalog.find((item) => item.type === type)?.label
        || type.replaceAll('_', ' ').replace(/^./, (character) => character.toUpperCase());

    return (
        <EngagementShell title="Channels" flush>
            <Head title="Channels" />

            <div className="flex flex-col gap-3 border-b border-slate-200 px-4 py-3.5 sm:flex-row sm:items-center sm:justify-between sm:px-5">
                <div className="min-w-0">
                    <h1 className="text-[15px] font-bold tracking-tight text-slate-900">Channels</h1>
                    <p className="mt-0.5 text-xs text-slate-500">
                        {total === 0
                            ? 'Every way a customer can reach you lives here.'
                            : `${total === 1 ? '1 way' : `${total} ways`} customers can reach you${filtered ? ', matching these filters' : ''}.`}
                    </p>
                </div>

                <div className="flex flex-col gap-2 sm:flex-row sm:items-center">
                    <div className="grid grid-cols-2 gap-2 sm:flex">
                        <Select value={filters.type || ''} onChange={(event) => apply({ type: event.target.value })} className="w-full sm:w-44">
                            <option value="">All channel types</option>
                            {catalog.map((item) => <option key={item.type} value={item.type}>{item.label}</option>)}
                        </Select>

                        <Select value={filters.status || ''} onChange={(event) => apply({ status: event.target.value })} className="w-full sm:w-36">
                            <option value="">All statuses</option>
                            <option value="active">Active</option>
                            <option value="draft">Draft</option>
                            <option value="disabled">Disabled</option>
                        </Select>
                    </div>

                    {permissions.includes('channels.create') && (
                        <Button href={route('tenant.admin.channels.create')} variant="brand" size="sm" icon={Plus}>Add channel</Button>
                    )}
                </div>
            </div>

            <div className="min-h-0 flex-1 p-4 sm:p-5">
                {channels.data.length ? (
                    <div className="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                        {channels.data.map((channel) => (
                            <ChannelCard key={channel.public_uuid} channel={channel} typeLabel={typeLabel(channel.type)} />
                        ))}
                    </div>
                ) : (
                    <div className="flex min-h-[320px] items-center justify-center">
                        <EmptyState
                            icon={MessagesSquare}
                            title={filtered ? 'Nothing matches those filters' : 'No channels yet'}
                            description={filtered
                                ? 'Try widening the filters, or clear them to see every channel.'
                                : 'Connect an email inbox or drop a web chat widget on your site, and conversations start landing in the inbox.'}
                            action={filtered
                                ? <Button variant="secondary" onClick={() => apply({ type: '', status: '' })}>Clear filters</Button>
                                : permissions.includes('channels.create') && <Button href={route('tenant.admin.channels.create')} variant="brand" icon={Plus}>Add channel</Button>}
                        />
                    </div>
                )}
            </div>

            {channels.data.length > 0 && (
                <div className="border-t border-slate-200 bg-slate-50/50 px-4 py-3 sm:px-5">
                    <Pagination links={channels.links} />
                </div>
            )}
        </EngagementShell>
    );
}
