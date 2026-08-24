import Badge from '@/Components/UI/Badge';
import Button from '@/Components/UI/Button';
import Avatar from '@/Components/UI/Avatar';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    ArrowLeft, CalendarClock, CheckCircle2, CheckSquare, ChevronRight,
    CornerUpLeft, Link2, Pencil, Plus, Trash2, UserRound,
} from 'lucide-react';
import useConfirm from '@/Lib/useConfirm';

const relatedRoutes = {
    contact: 'tenant.admin.customers.contacts.show',
    company: 'tenant.admin.customers.companies.show',
    ticket: 'tenant.admin.tickets.show',
    conversation: 'tenant.admin.inbox.show',
};

const statusTones = { todo: 'neutral', in_progress: 'info', blocked: 'danger', completed: 'brand', cancelled: 'neutral' };
const priorityTones = { urgent: 'danger', high: 'warning', normal: 'info', low: 'neutral' };

function humanize(value) {
    const text = String(value ?? '').replaceAll('_', ' ').trim();

    return text ? text[0].toUpperCase() + text.slice(1) : '';
}

/** Plain-language due date: what you would say out loud, not a timestamp. */
function dueSummary(value, done) {
    if (!value) return { text: 'No due date', overdue: false };

    const due = new Date(value);
    const startOfToday = new Date();
    startOfToday.setHours(0, 0, 0, 0);

    const days = Math.floor((due - startOfToday) / 86400000);
    const time = due.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });

    if (done) return { text: `Was due ${due.toLocaleDateString([], { day: 'numeric', month: 'short' })}`, overdue: false };
    if (days < 0) return { text: days === -1 ? 'Was due yesterday' : `${Math.abs(days)} days overdue`, overdue: true };
    if (days === 0) return { text: `Due today at ${time}`, overdue: false };
    if (days === 1) return { text: `Due tomorrow at ${time}`, overdue: false };
    if (days < 7) return { text: `Due in ${days} days`, overdue: false };

    return { text: `Due ${due.toLocaleDateString([], { day: 'numeric', month: 'short', year: 'numeric' })}`, overdue: false };
}

function Panel({ title, description, children }) {
    return (
        <section className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-soft">
            <div className="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 px-5 py-3.5">
                <div className="min-w-0">
                    <h2 className="text-sm font-semibold text-slate-900">{title}</h2>
                    {description && <p className="mt-0.5 text-xs text-slate-500">{description}</p>}
                </div>
            </div>
            <div className="p-5">{children}</div>
        </section>
    );
}

function RailCard({ title, children }) {
    return (
        <section className="rounded-xl border border-slate-200 bg-white p-4 shadow-soft">
            <h2 className="text-[11px] font-semibold uppercase tracking-[0.1em] text-slate-400">{title}</h2>
            <div className="mt-3">{children}</div>
        </section>
    );
}

function Row({ icon: Icon, label, children }) {
    return (
        <div className="flex items-start gap-2.5">
            <Icon className="mt-0.5 h-3.5 w-3.5 shrink-0 text-slate-400" aria-hidden="true" />
            <div className="min-w-0">
                <p className="text-[11px] text-slate-400">{label}</p>
                <div className="text-xs text-slate-700">{children}</div>
            </div>
        </div>
    );
}

export default function Show({ task, related }) {
    const [confirm, confirmDialog] = useConfirm();
    const permissions = usePage().props.auth?.permissions || [];
    const done = ['completed', 'cancelled'].includes(task.status);
    const due = dueSummary(task.due_at, done);
    const finishedSubtasks = task.subtasks.filter((subtask) => subtask.status === 'completed').length;
    const progress = task.subtasks.length ? Math.round((finishedSubtasks / task.subtasks.length) * 100) : 0;

    const archive = () => confirm(
        {
            title: 'Archive this task?',
            consequence: 'The task is removed from active lists. It stays on the record it belongs to and can be restored.',
            reversible: true,
            confirmLabel: 'Archive task',
        },
        () => router.delete(route('tenant.admin.tasks.destroy', task.public_uuid)),
    );

    return (
        <AuthenticatedLayout title="Tasks">
            <Head title={task.title} />

            <header className="mb-4 overflow-hidden rounded-xl border border-slate-200 bg-white p-4 shadow-soft sm:p-5">
                <div className="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                    <div className="flex min-w-0 gap-3">
                        <Link
                            href={route('tenant.admin.tasks.index')}
                            aria-label="Back to tasks"
                            className="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-slate-200 text-slate-500 transition-colors hover:bg-slate-50 hover:text-slate-900"
                        >
                            <ArrowLeft className="h-4 w-4" aria-hidden="true" />
                        </Link>

                        <div className="min-w-0">
                            <div className="flex flex-wrap items-center gap-2">
                                <Badge tone={statusTones[task.status] || 'neutral'}>{humanize(task.status)}</Badge>
                                <Badge tone={priorityTones[task.priority] || 'neutral'}>{humanize(task.priority)} priority</Badge>
                                {due.overdue && <Badge tone="danger">{due.text}</Badge>}
                            </div>

                            <h1 className={`mt-1.5 text-lg font-bold tracking-tight ${done ? 'text-slate-500 line-through' : 'text-slate-900'}`}>
                                {task.title}
                            </h1>

                            <p className="mt-1 text-xs text-slate-500">
                                {task.assignee?.name ? `${task.assignee.name} is on this` : 'Nobody is on this yet'}
                                <span className="text-slate-300"> · </span>
                                {due.overdue ? 'Past its due date' : due.text}
                            </p>
                        </div>
                    </div>

                    <div className="flex shrink-0 flex-wrap gap-2">
                        {permissions.includes('tasks.create') && (
                            <Button
                                href={route('tenant.admin.tasks.create', { related_type: task.related_type, related_id: task.related_id })}
                                variant="secondary"
                                size="sm"
                                icon={Plus}
                            >
                                Add subtask
                            </Button>
                        )}
                        {permissions.includes('tasks.update') && (
                            <Button href={route('tenant.admin.tasks.edit', task.public_uuid)} variant="secondary" size="sm" icon={Pencil}>Edit</Button>
                        )}
                        {permissions.includes('tasks.delete') && (
                            <Button variant="danger" size="sm" icon={Trash2} onClick={archive}>Archive</Button>
                        )}
                    </div>
                </div>
            </header>

            <div className="grid gap-4 xl:grid-cols-[minmax(0,1fr)_20rem]">
                <main className="min-w-0 space-y-4">
                    <Panel title="What needs doing">
                        <p className="whitespace-pre-wrap text-sm leading-6 text-slate-700">
                            {task.description || 'No description was written for this task.'}
                        </p>
                    </Panel>

                    <Panel
                        title="Subtasks"
                        description={task.subtasks.length
                            ? `${finishedSubtasks} of ${task.subtasks.length} done.`
                            : 'Break this down if it is more than one job.'}
                    >
                        {task.subtasks.length ? (
                            <>
                                <div className="mb-4 h-1.5 overflow-hidden rounded-full bg-slate-100">
                                    <div className="h-full rounded-full bg-brand-500 transition-all duration-500" style={{ width: `${progress}%` }} />
                                </div>

                                <ul className="divide-y divide-slate-100">
                                    {task.subtasks.map((subtask) => {
                                        const subtaskDone = subtask.status === 'completed';

                                        return (
                                            <li key={subtask.public_uuid}>
                                                <Link
                                                    href={route('tenant.admin.tasks.show', subtask.public_uuid)}
                                                    className="group flex items-center gap-3 py-2.5 transition-colors hover:bg-slate-50"
                                                >
                                                    <span className={`flex h-7 w-7 shrink-0 items-center justify-center rounded-full ${
                                                        subtaskDone ? 'bg-brand-500/10 text-brand-600 dark:text-brand-400' : 'bg-slate-100 text-slate-400'
                                                    }`}>
                                                        {subtaskDone
                                                            ? <CheckCircle2 className="h-3.5 w-3.5" aria-hidden="true" />
                                                            : <CheckSquare className="h-3.5 w-3.5" aria-hidden="true" />}
                                                    </span>

                                                    <span className={`min-w-0 flex-1 truncate text-sm ${subtaskDone ? 'text-slate-400 line-through' : 'font-medium text-slate-800'}`}>
                                                        {subtask.title}
                                                    </span>

                                                    <Badge tone={statusTones[subtask.status] || 'neutral'}>{humanize(subtask.status)}</Badge>

                                                    <ChevronRight className="h-4 w-4 shrink-0 text-slate-300 transition-transform group-hover:translate-x-0.5 group-hover:text-brand-500" aria-hidden="true" />
                                                </Link>
                                            </li>
                                        );
                                    })}
                                </ul>
                            </>
                        ) : (
                            <p className="text-sm text-slate-500">
                                No subtasks yet. Add one if this turns out to be more than a single job.
                            </p>
                        )}
                    </Panel>
                </main>

                <aside className="min-w-0 space-y-4">
                    <RailCard title="Details">
                        <div className="space-y-3">
                            <Row icon={UserRound} label="Assigned to">
                                {task.assignee?.name ? (
                                    <span className="flex items-center gap-1.5">
                                        <Avatar name={task.assignee.name} size="sm" className="!h-4 !w-4 !text-[8px]" />
                                        {task.assignee.name}
                                    </span>
                                ) : 'Nobody yet'}
                            </Row>

                            <Row icon={CalendarClock} label="Due">
                                <span className={due.overdue ? 'font-semibold text-rose-600 dark:text-rose-400' : ''}>{due.text}</span>
                            </Row>

                            <Row icon={UserRound} label="Created by">{task.creator?.name || 'The system'}</Row>

                            {task.parent && (
                                <Row icon={CornerUpLeft} label="Part of">
                                    <Link href={route('tenant.admin.tasks.show', task.parent.public_uuid)} className="font-medium text-brand-700 hover:text-brand-800">
                                        {task.parent.title}
                                    </Link>
                                </Row>
                            )}
                        </div>

                        {task.tags.length > 0 && (
                            <div className="mt-4 flex flex-wrap gap-1.5 border-t border-slate-100 pt-3">
                                {task.tags.map((tag) => <Badge key={tag.public_uuid}>{tag.name}</Badge>)}
                            </div>
                        )}
                    </RailCard>

                    {related && (
                        <RailCard title={`Attached to a ${task.related_type}`}>
                            <Link
                                href={route(relatedRoutes[task.related_type], related.public_uuid)}
                                className="flex items-center gap-2 rounded-lg p-1 text-sm font-semibold text-brand-700 transition-colors hover:bg-slate-50"
                            >
                                <Link2 className="h-4 w-4 shrink-0" aria-hidden="true" />
                                <span className="min-w-0 truncate">
                                    {related.display_name
                                        || related.name
                                        || related.ticket_number
                                        || related.subject
                                        || `Conversation ${related.public_uuid.slice(0, 8)}`}
                                </span>
                            </Link>
                        </RailCard>
                    )}
                </aside>
            </div>

            {confirmDialog}
        </AuthenticatedLayout>
    );
}
