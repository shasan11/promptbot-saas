import TabbedWorkspace from '@/Components/Tenant/TabbedWorkspace';
import { CalendarClock, CalendarOff } from 'lucide-react';

const w = 'tenant.admin.workforce.index';

/** Workforce's sections are pages of one route, told apart by ?tab=. */
export const WORKFORCE_SECTIONS = [
    { label: 'Schedule', icon: CalendarClock, items: [
        { label: 'Schedule', route: w, pattern: w, tab: 'schedule', defaultTab: true, icon: CalendarClock, permission: 'workforce.view', description: 'Agent shifts, and whether routing only assigns to agents on shift.' },
    ] },
    { label: 'Time off', icon: CalendarOff, items: [
        { label: 'Time off', route: w, pattern: w, tab: 'time-off', icon: CalendarOff, permission: 'workforce.view', description: 'Request time off and review requests from your team.' },
    ] },
];

/** Every Workforce page: tabs across the top, no submenu. */
export default function WorkforceShell(props) {
    return <TabbedWorkspace workspace="Workforce" sections={WORKFORCE_SECTIONS} bare {...props} />;
}
