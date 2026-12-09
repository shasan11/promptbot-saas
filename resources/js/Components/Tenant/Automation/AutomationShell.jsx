import TabbedWorkspace from '@/Components/Tenant/TabbedWorkspace';
import { Activity, MessageSquareQuote, Wand2, Workflow } from 'lucide-react';

const a = 'tenant.admin.automation.index';

/** Automation's sections are pages of one route, told apart by ?tab=. */
export const AUTOMATION_SECTIONS = [
    { label: 'Rules', icon: Workflow, items: [
        { label: 'Rules', route: a, pattern: a, tab: 'rules', defaultTab: true, icon: Workflow, permission: 'automation.view', description: 'Act on conversations and tickets automatically when something happens.' },
    ] },
    { label: 'Saved replies', icon: MessageSquareQuote, items: [
        { label: 'Saved replies', route: a, pattern: a, tab: 'saved-replies', icon: MessageSquareQuote, permission: 'automation.view', description: 'Reusable answers your team can insert with a shortcut.' },
    ] },
    { label: 'Macros', icon: Wand2, items: [
        { label: 'Macros', route: a, pattern: a, tab: 'macros', icon: Wand2, permission: 'automation.view', description: 'One-click actions agents can run on a conversation or ticket.' },
    ] },
    { label: 'Activity log', icon: Activity, items: [
        { label: 'Activity log', route: a, pattern: a, tab: 'logs', icon: Activity, permission: 'automation.view', description: 'Every time a rule ran, and what it did.' },
    ] },
];

/** Every Automation page: tabs across the top, no submenu. */
export default function AutomationShell(props) {
    return <TabbedWorkspace workspace="Automation" sections={AUTOMATION_SECTIONS} bare {...props} />;
}
