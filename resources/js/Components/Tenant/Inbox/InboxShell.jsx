import TabbedWorkspace from '@/Components/Tenant/TabbedWorkspace';
import { Archive, AtSign, CircleUserRound, Clock3, Inbox, MailOpen, MessageCircle, UserRoundCheck } from 'lucide-react';

const list = 'tenant.admin.inbox.index';

/** The inbox views, in tab order. `title` heads the list when the view is open. */
export const INBOX_VIEWS = [
    { key: 'all', label: 'All', title: 'All conversations', icon: Inbox },
    { key: 'mine', label: 'Mine', title: 'Assigned to me', icon: CircleUserRound },
    { key: 'unassigned', label: 'Unassigned', title: 'Unassigned conversations', icon: UserRoundCheck },
    { key: 'mentions', label: 'Mentions', title: 'Conversations that mention me', icon: AtSign },
    { key: 'open', label: 'Open', title: 'Open conversations', icon: MailOpen },
    { key: 'pending', label: 'Pending', title: 'Pending conversations', icon: MessageCircle },
    { key: 'snoozed', label: 'Snoozed', title: 'Snoozed conversations', icon: Clock3 },
    { key: 'closed', label: 'Closed', title: 'Closed conversations', icon: Archive },
];

/**
 * Inbox: every view is a tab across the top, each a link to ?view=. Switching
 * views keeps the search and filters you have applied.
 */
export const INBOX_SECTIONS = INBOX_VIEWS.map((view) => ({
    label: view.label,
    icon: view.icon,
    items: [{
        label: view.label,
        route: list,
        pattern: list,
        tab: view.key,
        tabParam: 'view',
        icon: view.icon,
        permission: 'inbox.view',
        defaultTab: view.key === 'all',
    }],
}));

export default function InboxShell(props) {
    return (
        <TabbedWorkspace
            workspace="Inbox"
            sections={INBOX_SECTIONS}
            keepParams={['search', 'team', 'channel', 'priority']}
            bare
            {...props}
        />
    );
}
