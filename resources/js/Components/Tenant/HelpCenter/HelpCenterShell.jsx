import TabbedWorkspace from '@/Components/Tenant/TabbedWorkspace';
import { ClipboardList, FileText, Globe2, ListFilter, MessageSquareText, UsersRound } from 'lucide-react';

const e = (name) => `tenant.admin.experience.${name}`;

/**
 * Help center & forms. Its sections are pages of one route told apart by
 * ?tab=, so each can be linked to; the detail pages (editing a form or a
 * survey, a segment, a list) light up the tab they belong to.
 */
export const HELP_CENTER_SECTIONS = [
    { label: 'Forms', icon: FileText, items: [
        { label: 'Forms', route: e('index'), patterns: [e('index'), e('forms.*')], tab: 'forms', defaultTab: true, icon: FileText, permission: 'experience.view', description: 'Support forms customers fill in to reach you.' },
        { label: 'Submissions', route: e('index'), pattern: e('index'), tab: 'submissions', icon: ClipboardList, permission: 'experience.view', description: 'Everything customers have sent through your forms.' },
    ] },
    { label: 'Help center', icon: Globe2, items: [
        { label: 'Help center', route: e('index'), pattern: e('index'), tab: 'help-center', icon: Globe2, permission: 'experience.view', description: 'Your public help center and customer portal.' },
    ] },
    { label: 'CSAT surveys', icon: MessageSquareText, items: [
        { label: 'CSAT surveys', route: e('index'), patterns: [e('index'), e('csat.*')], tab: 'csat', icon: MessageSquareText, permission: 'experience.view', description: 'Ask customers how a conversation went once it wraps up.' },
    ] },
    { label: 'Audiences', icon: UsersRound, items: [
        { label: 'Segments', route: e('index'), patterns: [e('index'), e('segments.*')], tab: 'segments', icon: ListFilter, permission: 'experience.view', description: 'Customers grouped automatically by rules.' },
        { label: 'Lists', route: e('index'), patterns: [e('index'), e('lists.*')], tab: 'lists', icon: UsersRound, permission: 'experience.view', description: 'Hand-picked or imported groups of customers.' },
    ] },
];

/** Every Help center & forms page: tabs across the top, no submenu. */
export default function HelpCenterShell(props) {
    return <TabbedWorkspace workspace="Help center & forms" sections={HELP_CENTER_SECTIONS} {...props} />;
}
