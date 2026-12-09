import Pagination from '@/Components/UI/Pagination';
import Avatar from '@/Components/UI/Avatar';
import Badge from '@/Components/UI/Badge';
import Button from '@/Components/UI/Button';
import EmptyState from '@/Components/UI/EmptyState';
import SearchInput from '@/Components/UI/SearchInput';
import Select from '@/Components/UI/Select';
import TasksShell, { TASK_VIEWS } from '@/Components/Tenant/Tasks/TasksShell';
import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    CheckCircle2,
    CheckSquare,
    ChevronRight,
    Plus,
    SlidersHorizontal,
    Users,
} from 'lucide-react';
import { useState } from 'react';

function humanize(value) {
    const text = String(value ?? '').replaceAll('_', ' ').trim();

    return text ? text[0].toUpperCase() + text.slice(1) : '';
}

const statusTone = {
    todo: 'neutral',
    in_progress: 'info',
    blocked: 'danger',
    completed: 'brand',
    cancelled: 'neutral',
};

const priorityTone = {
    urgent: 'danger',
    high: 'warning',
    normal: 'info',
    low: 'neutral',
};

function formatDueDate(date, completed = false) {
    if (!date) return { label: 'No due date', overdue: false };

    const value = new Date(date);
    const now = new Date();
    const overdue = value < now && !completed;
    const sameDay = value.toDateString() === now.toDateString();

    if (sameDay) {
        return {
            label: `Today, ${value.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })}`,
            overdue,
        };
    }

    return {
        label: value.toLocaleDateString([], { month: 'short', day: 'numeric', year: value.getFullYear() !== now.getFullYear() ? 'numeric' : undefined }),
        overdue,
    };
}

export default function Index({ tasks, filters = {}, users = [] }) {
    const permissions = usePage().props.auth?.permissions || [];
    const [search, setSearch] = useState(filters.search || '');
    const activeView = filters.view || 'mine';
    const currentView = TASK_VIEWS.find((view) => view.key === activeView);

    const apply = (next = {}) => {
        router.get(
            route('tenant.admin.tasks.index'),
            { ...filters, search, ...next },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const submitSearch = (event) => {
        event.preventDefault();
        apply({ search: search.trim() });
    };

    return (
        <TasksShell
            title={currentView?.label || 'My tasks'}
            description="Follow-up work the team owes customers, with who is on it and when it is due."
            actions={permissions.includes('tasks.create') && (
                <Button href={route('tenant.admin.tasks.create')} variant="brand" icon={Plus}>
                    New task
                </Button>
            )}
        >
            <Head title="Tasks" />

            <div className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                <div className="flex min-h-[calc(100dvh-16rem)] flex-col">
                    <section className="flex min-w-0 flex-1 flex-col">
                        <div className="border-b border-slate-200 bg-white px-3 py-3 sm:px-4">
                            <div className="flex flex-col gap-2.5 xl:flex-row xl:items-center">
                                <form onSubmit={submitSearch} className="min-w-0 flex-1">
                                    <SearchInput
                                        value={search}
                                        onChange={setSearch}
                                        onClear={() => {
                                            setSearch('');
                                            apply({ search: '' });
                                        }}
                                        placeholder="Search tasks..."
                                        className="w-full"
                                    />
                                </form>

                                <div className="grid grid-cols-2 gap-2 sm:grid-cols-3 xl:flex xl:shrink-0">
                                    <Select value={filters.assignee || ''} onChange={(event) => apply({ assignee: event.target.value })} className="w-full xl:w-40">
                                        <option value="">All assignees</option>
                                        {users.map((user) => <option key={user.id} value={user.id}>{user.name}</option>)}
                                    </Select>
                                    <Select value={filters.status || ''} onChange={(event) => apply({ status: event.target.value })} className="w-full xl:w-36">
                                        <option value="">All statuses</option>
                                        <option value="todo">To do</option>
                                        <option value="in_progress">In progress</option>
                                        <option value="blocked">Blocked</option>
                                        <option value="completed">Completed</option>
                                        <option value="cancelled">Cancelled</option>
                                    </Select>
                                    <Select value={filters.priority || ''} onChange={(event) => apply({ priority: event.target.value })} className="w-full xl:w-32">
                                        <option value="">All priorities</option>
                                        <option value="urgent">Urgent</option>
                                        <option value="high">High</option>
                                        <option value="normal">Normal</option>
                                        <option value="low">Low</option>
                                    </Select>
                                </div>

                            </div>
                        </div>

                        <div className="flex items-center justify-between gap-3 border-b border-slate-100 bg-slate-50/40 px-4 py-2.5">
                            <p className="text-xs font-semibold text-slate-600">{currentView?.label}</p>
                            <div className="flex items-center gap-1.5 text-xs text-slate-400">
                                <SlidersHorizontal className="h-3.5 w-3.5" />
                                <span>{(tasks.total ?? tasks.data.length) === 1 ? '1 task' : `${tasks.total ?? tasks.data.length} tasks`}</span>
                            </div>
                        </div>

                        <div className="min-h-0 flex-1">
                            {tasks.data.length ? (
                                <div className="divide-y divide-slate-100">
                                    {tasks.data.map((task) => {
                                        const completed = ['completed', 'cancelled'].includes(task.status);
                                        const due = formatDueDate(task.due_at, completed);
                                        const completedSubtasks = task.subtasks.filter((subtask) => subtask.status === 'completed').length;

                                        return (
                                            <Link
                                                key={task.public_uuid}
                                                href={route('tenant.admin.tasks.show', task.public_uuid)}
                                                className="group flex min-w-0 items-center gap-3 px-4 py-3.5 transition-colors hover:bg-slate-50/80"
                                            >
                                                <span className={`flex h-9 w-9 shrink-0 items-center justify-center rounded-full ${completed ? 'bg-brand-500/10 text-brand-600 dark:text-brand-400' : due.overdue ? 'bg-rose-500/10 text-rose-600 dark:text-rose-400' : 'bg-slate-100 text-slate-500'}`}>
                                                    {completed ? <CheckCircle2 className="h-4 w-4" /> : <CheckSquare className="h-4 w-4" />}
                                                </span>

                                                <div className="min-w-0 flex-1">
                                                    <div className="flex min-w-0 items-center gap-2">
                                                        <p className={`truncate text-sm font-semibold transition-colors group-hover:text-brand-700 ${completed ? 'text-slate-500 line-through' : 'text-slate-900'}`}>{task.title}</p>
                                                        <Badge tone={priorityTone[task.priority] || 'neutral'} className="hidden shrink-0 sm:inline-flex">{humanize(task.priority)}</Badge>
                                                    </div>
                                                    <div className="mt-1 flex min-w-0 items-center gap-2 text-xs text-slate-500">
                                                        <span className="flex min-w-0 items-center gap-1.5 truncate">
                                                            {task.assignee ? <Avatar name={task.assignee.name} size="sm" className="!h-4 !w-4 !text-[8px]" /> : <Users className="h-3.5 w-3.5 text-slate-400" />}
                                                            <span className="truncate">{task.assignee?.name || 'Unassigned'}</span>
                                                        </span>
                                                        <span className="text-slate-300">•</span>
                                                        <span className="shrink-0">{task.subtasks.length ? `${completedSubtasks} of ${task.subtasks.length} subtasks done` : 'No subtasks'}</span>
                                                    </div>
                                                </div>

                                                <div className="hidden shrink-0 text-right md:block">
                                                    <Badge tone={statusTone[task.status] || 'neutral'}>{humanize(task.status)}</Badge>
                                                    <p className={`mt-1.5 text-[11px] font-medium ${due.overdue ? 'text-rose-600 dark:text-rose-400' : 'text-slate-500'}`}>{due.overdue ? 'Overdue · ' : ''}{due.label}</p>
                                                </div>
                                                <ChevronRight className="h-4 w-4 shrink-0 text-slate-300 transition-transform group-hover:translate-x-0.5 group-hover:text-brand-500" />
                                            </Link>
                                        );
                                    })}
                                </div>
                            ) : (
                                <div className="flex min-h-[430px] items-center justify-center p-6">
                                    <EmptyState icon={CheckSquare} title="Nothing here" description="No tasks match this view. Try another one, clear the filters, or start something new." className="max-w-md" />
                                </div>
                            )}
                        </div>

                        {tasks.data.length > 0 && (
                            <div className="border-t border-slate-200 bg-slate-50/30 px-3 py-3 sm:px-4">
                                <Pagination links={tasks.links} />
                            </div>
                        )}
                    </section>
                </div>
            </div>
        </TasksShell>
    );
}
