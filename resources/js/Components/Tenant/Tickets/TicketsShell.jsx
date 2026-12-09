import TabbedWorkspace from '@/Components/Tenant/TabbedWorkspace';
import { Archive, CheckCircle2, CircleDot, CircleUserRound, Clock3, Settings, TicketCheck, UserRoundX } from 'lucide-react';

const t = (name) => `tenant.admin.tickets.${name}`;
const list = t('index');
const view = (key, label, icon, extra = {}) => ({
    label, route: list, pattern: list, tab: key, tabParam: 'view', icon, permission: 'tickets.view', ...extra,
});

/**
 * Tickets: the ticket views (All, Mine, Unassigned, Open…) are the pages of
 * the Tickets tab, each a link to ?view=; ticket configuration is its own tab.
 * Creating or editing a ticket keeps "All tickets" lit.
 */
export const TICKETS_SECTIONS = [
    { label: 'Tickets', icon: TicketCheck, items: [
        view('all', 'All tickets', TicketCheck, { defaultTab: true, patterns: [list, t('create'), t('edit'), t('show')] }),
        view('mine', 'My tickets', CircleUserRound),
        view('unassigned', 'Unassigned', UserRoundX),
        view('open', 'Open', CircleDot),
        view('pending', 'Pending', Clock3),
        view('resolved', 'Resolved', CheckCircle2),
        view('closed', 'Closed', Archive),
    ] },
    { label: 'Ticket settings', icon: Settings, items: [
        { label: 'Ticket settings', route: t('settings.index'), pattern: t('settings.*'), icon: Settings, permission: 'tickets.settings.manage' },
    ] },
];

/** Every Tickets page: tabs across the top, no submenu. */
export default function TicketsShell(props) {
    return (
        <TabbedWorkspace
            workspace="Tickets"
            sections={TICKETS_SECTIONS}
            keepParams={['search', 'status', 'priority', 'team']}
            bare
            {...props}
        />
    );
}
