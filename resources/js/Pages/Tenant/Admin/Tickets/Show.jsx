import Badge from '@/Components/UI/Badge';
import Button from '@/Components/UI/Button';
import Select from '@/Components/UI/Select';
import Textarea from '@/Components/UI/Textarea';
import Avatar from '@/Components/UI/Avatar';
import Markdown from '@/Components/UI/Markdown';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    ArrowLeft, Building2, Check, ListChecks, Mail, Merge, MessageSquare,
    Pencil, Plus, Sparkles, StickyNote, Trash2, Wand2,
} from 'lucide-react';
import useConfirm from '@/Lib/useConfirm';

const priorityTones = { urgent: 'danger', high: 'warning', normal: 'info', low: 'neutral' };

function humanize(value) {
    const text = String(value ?? '').replaceAll('_', ' ').trim();

    return text ? text[0].toUpperCase() + text.slice(1) : '';
}

function timeAgo(value) {
    if (!value) return '';

    const minutes = Math.round((Date.now() - new Date(value).getTime()) / 60000);

    if (minutes < 1) return 'just now';
    if (minutes < 60) return `${minutes}m ago`;
    if (minutes < 60 * 24) return `${Math.round(minutes / 60)}h ago`;
    if (minutes < 60 * 48) return 'yesterday';

    return new Date(value).toLocaleDateString([], { day: 'numeric', month: 'short' });
}

function Panel({ title, description, actions, children, className = '' }) {
    return (
        <section className={`overflow-hidden rounded-xl border border-slate-200 bg-white shadow-soft ${className}`}>
            {(title || actions) && (
                <div className="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 px-5 py-3.5">
                    <div className="min-w-0">
                        <h2 className="text-sm font-semibold text-slate-900">{title}</h2>
                        {description && <p className="mt-0.5 text-xs text-slate-500">{description}</p>}
                    </div>
                    {actions}
                </div>
            )}

            <div className="p-5">{children}</div>
        </section>
    );
}

function RailCard({ title, icon: Icon, children }) {
    return (
        <section className="rounded-xl border border-slate-200 bg-white p-4 shadow-soft">
            <h2 className="flex items-center gap-1.5 text-[11px] font-semibold uppercase tracking-[0.1em] text-slate-400">
                {Icon && <Icon className="h-3.5 w-3.5" aria-hidden="true" />}
                {title}
            </h2>
            <div className="mt-3">{children}</div>
        </section>
    );
}

function Labelled({ label, children }) {
    return (
        <label className="block">
            <span className="mb-1 block text-xs font-medium text-slate-600">{label}</span>
            {children}
        </label>
    );
}

function TicketCopilotCard({ ticket, ai }) {
    const run = (operation) => router.post(
        route('tenant.admin.tickets.ai.run', ticket.public_uuid),
        { operation },
        { preserveScroll: true },
    );

    const latest = ai?.suggestions?.[0];

    return (
        <section className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-soft">
            <div className="flex items-start gap-2.5 border-b border-slate-100 p-4">
                <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-brand-500/10 text-brand-600 dark:text-brand-400">
                    <Sparkles className="h-4 w-4" strokeWidth={2} aria-hidden="true" />
                </span>

                <div className="min-w-0">
                    <h2 className="text-sm font-semibold text-slate-900">AI copilot</h2>
                    <p className="mt-0.5 text-xs leading-5 text-slate-500">
                        It reads the ticket and writes things for you. Nothing changes until you act on it.
                    </p>
                </div>
            </div>

            <div className="space-y-3 p-4">
                <div className="grid gap-2">
                    <Button size="sm" variant="secondary" onClick={() => run('summary')}>Catch me up</Button>
                    <Button size="sm" variant="secondary" icon={ListChecks} onClick={() => run('action_items')}>What needs doing</Button>
                    <Button size="sm" icon={Wand2} onClick={() => run('draft')}>Write a reply</Button>
                </div>

                {latest ? (
                    <div className="rounded-lg border border-brand-500/25 bg-brand-500/5 p-3">
                        <p className="text-[11px] font-semibold uppercase tracking-[0.08em] text-brand-700 dark:text-brand-400">
                            Here is what it came back with
                        </p>

                        <div className="mt-2 text-xs leading-6 text-slate-700">
                            <Markdown text={latest.text} />
                        </div>

                        {latest.citations?.length > 0 && (
                            <ol className="mt-2.5 space-y-1 border-t border-brand-500/20 pt-2.5 text-[11px] text-slate-500">
                                {latest.citations.map((citation, index) => (
                                    <li key={index}>[{index + 1}] {citation.document_title || citation.url || 'Workspace source'}</li>
                                ))}
                            </ol>
                        )}
                    </div>
                ) : (
                    <p className="rounded-lg border border-dashed border-slate-200 px-3 py-2.5 text-xs leading-5 text-slate-500">
                        Nothing read yet. Ask for a catch-up and it will tell you where this ticket stands.
                    </p>
                )}
            </div>
        </section>
    );
}

export default function Show({ ticket, users, teams, statuses, mergeCandidates, ai }) {
    const perms = usePage().props.auth?.permissions || [];
    const comment = useForm({ body: '', internal: true });
    const merge = useForm({ destination_id: '', reason: '' });
    const [confirm, confirmDialog] = useConfirm();

    const add = (event) => {
        event.preventDefault();
        comment.post(route('tenant.admin.tickets.comments.store', ticket.public_uuid), {
            preserveScroll: true,
            onSuccess: () => comment.reset('body'),
        });
    };

    const update = (key, value) => router.put(
        route('tenant.admin.tickets.update', ticket.public_uuid),
        {
            ...ticket,
            [key]: value,
            tag_ids: ticket.tags.map((tag) => tag.id),
            custom_fields: Object.fromEntries(ticket.custom_field_values.map((field) => [field.field.key, field.value])),
        },
        { preserveScroll: true },
    );

    const archive = () => confirm(
        {
            title: 'Archive this ticket?',
            consequence: 'The ticket leaves active queues and stops counting toward SLA. Its history and comments are kept.',
            reversible: true,
            confirmLabel: 'Archive ticket',
        },
        () => router.delete(route('tenant.admin.tickets.destroy', ticket.public_uuid)),
    );

    return (
        <AuthenticatedLayout title="Tickets">
            <Head title={ticket.ticket_number} />

            {/* Header sits inside the page rather than in the layout slot, so it
                can share the card language of everything below it. */}
            <header className="mb-4 overflow-hidden rounded-xl border border-slate-200 bg-white p-4 shadow-soft sm:p-5">
                <div className="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                    <div className="flex min-w-0 gap-3">
                        <Link
                            href={route('tenant.admin.tickets.index')}
                            aria-label="Back to tickets"
                            className="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-slate-200 text-slate-500 transition-colors hover:bg-slate-50 hover:text-slate-900"
                        >
                            <ArrowLeft className="h-4 w-4" aria-hidden="true" />
                        </Link>

                        <div className="min-w-0">
                            <div className="flex flex-wrap items-center gap-2">
                                <span className="font-mono text-xs font-semibold text-slate-500">{ticket.ticket_number}</span>
                                <Badge tone="info">{ticket.status.name}</Badge>
                                <Badge tone={priorityTones[ticket.priority] || 'neutral'}>{humanize(ticket.priority)}</Badge>
                            </div>

                            <h1 className="mt-1.5 text-lg font-bold tracking-tight text-slate-900">{ticket.subject}</h1>

                            <p className="mt-1 text-xs text-slate-500">
                                Opened by {ticket.contact.display_name}
                                {ticket.created_at && <> {timeAgo(ticket.created_at)}</>}
                                <span className="text-slate-300"> · </span>
                                {ticket.assignee_id
                                    ? `Owned by ${users.find((user) => user.id === ticket.assignee_id)?.name || 'a teammate'}`
                                    : 'Nobody owns it yet'}
                            </p>
                        </div>
                    </div>

                    <div className="flex shrink-0 flex-wrap gap-2">
                        {perms.includes('tickets.update') && (
                            <Button href={route('tenant.admin.tickets.edit', ticket.public_uuid)} variant="secondary" size="sm" icon={Pencil}>Edit</Button>
                        )}
                        {perms.includes('tasks.create') && (
                            <Button
                                href={route('tenant.admin.tasks.create', { related_type: 'ticket', related_id: ticket.id })}
                                variant="secondary"
                                size="sm"
                                icon={Plus}
                            >
                                Add task
                            </Button>
                        )}
                        {perms.includes('tickets.delete') && (
                            <Button variant="danger" size="sm" icon={Trash2} onClick={archive}>Archive</Button>
                        )}
                    </div>
                </div>
            </header>

            <div className="grid gap-4 xl:grid-cols-[minmax(0,1fr)_21rem]">
                <main className="min-w-0 space-y-4">
                    <Panel title="What they asked for">
                        <p className="whitespace-pre-wrap text-sm leading-6 text-slate-700">
                            {ticket.description || 'This ticket was opened without a description.'}
                        </p>

                        {ticket.tags.length > 0 && (
                            <div className="mt-4 flex flex-wrap gap-1.5 border-t border-slate-100 pt-4">
                                {ticket.tags.map((tag) => <Badge key={tag.public_uuid || tag.id}>{tag.name}</Badge>)}
                            </div>
                        )}
                    </Panel>

                    <Panel
                        title="Conversation"
                        description={ticket.comments.length
                            ? `${ticket.comments.length === 1 ? '1 comment' : `${ticket.comments.length} comments`} on this ticket.`
                            : 'Nothing has been said on this ticket yet.'}
                    >
                        {ticket.comments.length > 0 && (
                            <div className="space-y-3">
                                {ticket.comments.map((entry) => (
                                    <article
                                        key={entry.public_uuid}
                                        className={`rounded-xl border p-3.5 ${
                                            entry.internal
                                                ? 'border-amber-500/30 bg-amber-500/10'
                                                : 'border-slate-200 bg-slate-50'
                                        }`}
                                    >
                                        <div className="flex items-center gap-2">
                                            <Avatar name={entry.user?.name || entry.author_name || 'System'} size="sm" />

                                            <div className="min-w-0 flex-1">
                                                <p className="truncate text-xs font-semibold text-slate-800">
                                                    {entry.user?.name || entry.author_name || 'System'}
                                                </p>
                                                <p className="text-[11px] text-slate-500" title={new Date(entry.created_at).toLocaleString()}>
                                                    {timeAgo(entry.created_at)}
                                                </p>
                                            </div>

                                            <span
                                                className={`shrink-0 rounded-full px-2 py-0.5 text-[10px] font-semibold ${
                                                    entry.internal
                                                        ? 'bg-amber-500/15 text-amber-700 dark:text-amber-300'
                                                        : 'bg-slate-200 text-slate-600'
                                                }`}
                                            >
                                                {entry.internal ? 'Team only' : 'Customer sees this'}
                                            </span>
                                        </div>

                                        <p className="mt-2.5 whitespace-pre-wrap text-sm leading-6 text-slate-700">{entry.body}</p>
                                    </article>
                                ))}
                            </div>
                        )}

                        {perms.includes('tickets.update') && (
                            <form onSubmit={add} className={ticket.comments.length ? 'mt-4 border-t border-slate-100 pt-4' : ''}>
                                <div className="mb-2.5 inline-flex gap-1 rounded-lg border border-slate-200 bg-slate-50 p-1">
                                    <button
                                        type="button"
                                        onClick={() => comment.setData('internal', true)}
                                        className={`flex items-center gap-1.5 rounded-md px-2.5 py-1.5 text-xs font-semibold transition ${
                                            comment.data.internal ? 'bg-white text-amber-700 shadow-soft dark:text-amber-300' : 'text-slate-500 hover:text-slate-800'
                                        }`}
                                    >
                                        <StickyNote className="h-3.5 w-3.5" aria-hidden="true" />
                                        Note for the team
                                    </button>

                                    <button
                                        type="button"
                                        onClick={() => comment.setData('internal', false)}
                                        className={`flex items-center gap-1.5 rounded-md px-2.5 py-1.5 text-xs font-semibold transition ${
                                            !comment.data.internal ? 'bg-white text-slate-900 shadow-soft' : 'text-slate-500 hover:text-slate-800'
                                        }`}
                                    >
                                        <MessageSquare className="h-3.5 w-3.5" aria-hidden="true" />
                                        Reply to customer
                                    </button>
                                </div>

                                <Textarea
                                    rows={3}
                                    value={comment.data.body}
                                    onChange={(event) => comment.setData('body', event.target.value)}
                                    placeholder={comment.data.internal
                                        ? 'Leave context for whoever picks this up next.'
                                        : `Write back to ${ticket.contact.display_name.split(' ')[0]}…`}
                                    error={!!comment.errors.body}
                                />

                                {comment.errors.body && <p className="mt-1.5 text-xs text-rose-600 dark:text-rose-400">{comment.errors.body}</p>}

                                <div className="mt-2.5 flex justify-end">
                                    <Button type="submit" variant={comment.data.internal ? 'secondary' : 'brand'} size="sm" loading={comment.processing}>
                                        {comment.data.internal ? 'Save note' : 'Post reply'}
                                    </Button>
                                </div>
                            </form>
                        )}
                    </Panel>

                    <Panel title="History" description="Everything that has happened to this ticket.">
                        {ticket.activities.length ? (
                            <ol className="space-y-4">
                                {ticket.activities.map((activity) => (
                                    <li key={activity.public_uuid} className="relative border-l border-slate-200 pl-4">
                                        <span className="absolute -left-[3px] top-1.5 h-1.5 w-1.5 rounded-full bg-slate-300" aria-hidden="true" />
                                        <p className="text-sm leading-5 text-slate-700">{activity.description}</p>
                                        <p className="mt-0.5 text-xs text-slate-500" title={new Date(activity.occurred_at).toLocaleString()}>
                                            {activity.actor?.name || activity.actor_name || 'System'} · {timeAgo(activity.occurred_at)}
                                        </p>
                                    </li>
                                ))}
                            </ol>
                        ) : (
                            <p className="text-sm text-slate-500">Nothing has happened here yet.</p>
                        )}
                    </Panel>
                </main>

                <aside className="min-w-0 space-y-4">
                    {ai && <TicketCopilotCard ticket={ticket} ai={ai} />}

                    <RailCard title="This ticket">
                        <div className="space-y-3">
                            <Labelled label="Status">
                                <Select value={ticket.status_id} onChange={(event) => update('status_id', event.target.value)}>
                                    {statuses.map((status) => <option key={status.id} value={status.id}>{status.name}</option>)}
                                </Select>
                            </Labelled>

                            <Labelled label="Priority">
                                <Select value={ticket.priority} onChange={(event) => update('priority', event.target.value)}>
                                    {['low', 'normal', 'high', 'urgent'].map((value) => (
                                        <option key={value} value={value}>{humanize(value)}</option>
                                    ))}
                                </Select>
                            </Labelled>

                            <Labelled label="Team">
                                <Select value={ticket.team_id || ''} onChange={(event) => update('team_id', event.target.value || null)}>
                                    <option value="">No team</option>
                                    {teams.map((team) => <option key={team.id} value={team.id}>{team.name}</option>)}
                                </Select>
                            </Labelled>

                            <Labelled label="Owner">
                                <Select value={ticket.assignee_id || ''} onChange={(event) => update('assignee_id', event.target.value || null)}>
                                    <option value="">Nobody yet</option>
                                    {users.map((user) => <option key={user.id} value={user.id}>{user.name}</option>)}
                                </Select>
                            </Labelled>
                        </div>
                    </RailCard>

                    <RailCard title="Customer">
                        <Link
                            href={route('tenant.admin.customers.contacts.show', ticket.contact.public_uuid)}
                            className="flex items-center gap-2.5 rounded-lg p-1 transition-colors hover:bg-slate-50"
                        >
                            <Avatar name={ticket.contact.display_name} size="sm" />
                            <span className="min-w-0">
                                <span className="block truncate text-sm font-semibold text-brand-700">{ticket.contact.display_name}</span>
                                <span className="block truncate text-xs text-slate-500">View full profile</span>
                            </span>
                        </Link>

                        <div className="mt-3 space-y-2 border-t border-slate-100 pt-3 text-xs">
                            <p className="flex items-center gap-2 text-slate-600">
                                <Mail className="h-3.5 w-3.5 shrink-0 text-slate-400" aria-hidden="true" />
                                <span className="truncate">{ticket.contact.email || 'No email on file'}</span>
                            </p>

                            {ticket.contact.company?.name && (
                                <p className="flex items-center gap-2 text-slate-600">
                                    <Building2 className="h-3.5 w-3.5 shrink-0 text-slate-400" aria-hidden="true" />
                                    <span className="truncate">{ticket.contact.company.name}</span>
                                </p>
                            )}
                        </div>

                        {ticket.conversation && (
                            <Link
                                href={route('tenant.admin.inbox.show', ticket.conversation.public_uuid)}
                                className="mt-3 flex items-center gap-1.5 border-t border-slate-100 pt-3 text-xs font-semibold text-brand-700 transition-colors hover:text-brand-800"
                            >
                                <MessageSquare className="h-3.5 w-3.5" aria-hidden="true" />
                                Open the linked conversation
                            </Link>
                        )}
                    </RailCard>

                    {perms.includes('tickets.merge') && mergeCandidates.length > 0 && (
                        <RailCard title="Merge a duplicate" icon={Merge}>
                            <p className="mb-3 text-xs leading-5 text-slate-500">
                                Found the same issue twice? Fold this ticket into the one you want to keep.
                            </p>

                            <form
                                onSubmit={(event) => {
                                    event.preventDefault();
                                    merge.post(route('tenant.admin.tickets.merge', ticket.public_uuid));
                                }}
                                className="space-y-2"
                            >
                                <Select value={merge.data.destination_id} onChange={(event) => merge.setData('destination_id', event.target.value)}>
                                    <option value="">Keep which ticket?</option>
                                    {mergeCandidates.map((candidate) => (
                                        <option key={candidate.id} value={candidate.id}>{candidate.ticket_number}: {candidate.subject}</option>
                                    ))}
                                </Select>

                                <Textarea
                                    rows={2}
                                    value={merge.data.reason}
                                    onChange={(event) => merge.setData('reason', event.target.value)}
                                    placeholder="Why are you merging these?"
                                />

                                <Button type="submit" variant="danger" size="sm" icon={Check} disabled={!merge.data.destination_id}>
                                    Merge ticket
                                </Button>
                            </form>
                        </RailCard>
                    )}
                </aside>
            </div>

            {confirmDialog}
        </AuthenticatedLayout>
    );
}
