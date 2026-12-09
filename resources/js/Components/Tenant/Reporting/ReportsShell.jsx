import TabbedWorkspace from '@/Components/Tenant/TabbedWorkspace';
import { BarChart3, Bot } from 'lucide-react';

export const REPORT_SECTIONS = [
    { label: 'Support reporting', icon: BarChart3, items: [
        { label: 'Support reporting', route: 'tenant.admin.reports.index', patterns: ['tenant.admin.reports.index', 'tenant.admin.reports.saved.*'], icon: BarChart3, permission: 'reports.view' },
    ] },
    { label: 'Bot performance', icon: Bot, items: [
        { label: 'Bot performance', route: 'tenant.admin.reports.bot-performance', pattern: 'tenant.admin.reports.bot-performance', icon: Bot, permission: 'reports.view' },
    ] },
];

/** Every Reports page: tabs across the top, no submenu. */
export default function ReportsShell(props) {
    return <TabbedWorkspace workspace="Reports" sections={REPORT_SECTIONS} bare {...props} />;
}
