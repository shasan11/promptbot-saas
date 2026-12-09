import TabbedWorkspace from '@/Components/Tenant/TabbedWorkspace';
import { CalendarClock, CheckCircle2, CircleUserRound, Clock3, ListChecks, TriangleAlert } from 'lucide-react';

const t = (name) => `tenant.admin.tasks.${name}`;
const list = t('index');

/** The task views, in tab order. `title` heads the list when the view is open. */
export const TASK_VIEWS = [
    { key: 'mine', label: 'My tasks', icon: CircleUserRound },
    { key: 'all', label: 'All tasks', icon: ListChecks },
    { key: 'today', label: 'Due today', icon: Clock3 },
    { key: 'upcoming', label: 'Upcoming', icon: CalendarClock },
    { key: 'overdue', label: 'Overdue', icon: TriangleAlert },
    { key: 'completed', label: 'Completed', icon: CheckCircle2 },
];

/**
 * Tasks: every view is a tab across the top, each a link to ?view=. Creating,
 * editing or opening a task keeps "My tasks" lit, the view Tasks opens on.
 */
export const TASKS_SECTIONS = TASK_VIEWS.map((view) => ({
    label: view.label,
    icon: view.icon,
    items: [{
        label: view.label,
        route: list,
        tab: view.key,
        tabParam: 'view',
        icon: view.icon,
        permission: 'tasks.view',
        ...(view.key === 'mine'
            ? { defaultTab: true, patterns: [list, t('create'), t('edit'), t('show')] }
            : { pattern: list }),
    }],
}));

export default function TasksShell(props) {
    return (
        <TabbedWorkspace
            workspace="Tasks"
            sections={TASKS_SECTIONS}
            keepParams={['search', 'assignee', 'status', 'priority']}
            bare
            {...props}
        />
    );
}
