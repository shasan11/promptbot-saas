import TabbedWorkspace from '@/Components/Tenant/TabbedWorkspace';
import { Bot, MessagesSquare } from 'lucide-react';

export const CHANNELS_SECTIONS = [
    { label: 'Channels', icon: MessagesSquare, items: [
        { label: 'Channels', route: 'tenant.admin.channels.index', pattern: 'tenant.admin.channels.*', icon: MessagesSquare, permission: 'channels.view' },
    ] },
    { label: 'Bot profiles', icon: Bot, items: [
        { label: 'Bot profiles', route: 'tenant.admin.bot-profiles.index', pattern: 'tenant.admin.bot-profiles.*', icon: Bot, permission: 'channels.view' },
    ] },
];

/**
 * Every Channels page: tabs across the top (Channels, Bot profiles), no side
 * rail and no submenu. `flush` pages draw their own header inside the card.
 */
export default function EngagementShell({ flush = false, ...props }) {
    return (
        <TabbedWorkspace
            workspace="Channels"
            sections={CHANNELS_SECTIONS}
            flush={flush}
            hideHeader={flush}
            {...props}
        />
    );
}
