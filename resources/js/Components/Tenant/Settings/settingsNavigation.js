import {
    Activity, AlertTriangle, AppWindow, Archive, ArrowDownToLine, BarChart3, Braces, Building2,
    CalendarDays, ClipboardList, Clock3, Database, KeyRound, Layers, PlugZap, RotateCcw, Route,
    ScrollText, ServerCog, Settings, Shield, ShieldCheck, Siren, Timer, UserCheck, UserPlus,
    UserRoundX, Users, Webhook, ListOrdered, Palette, Languages,
} from 'lucide-react';

/**
 * The one map of Settings. The Settings page's tabs, its Overview and the
 * sidebar's Settings entry all read from here, so a page can't be reachable
 * from one and missing from another. Each group is a tab on the Settings
 * page; its items are the pages inside that tab.
 *
 * Pages that used to hide sections behind in-page tabs (Operations,
 * Developer) are addressed with `tab`, which becomes `?tab=` in the URL: each
 * section can be linked to, bookmarked and reloaded. `defaultTab` marks the
 * section shown when the URL carries no tab.
 */
export const SETTINGS_SECTIONS = [
    {
        label: 'Workspace', icon: Building2, description: 'Your workspace profile, branding, language, opening hours and holidays.',
        items: [
            { label: 'General', route: 'tenant.admin.administration.workspace.edit', routeParams: { group: 'general' }, matchParams: { group: 'general' }, defaultTab: true, pattern: 'tenant.admin.administration.workspace.*', icon: Settings, permission: 'workspace.view', description: 'Workspace name, contact details and address.' },
            { label: 'Branding', route: 'tenant.admin.administration.workspace.edit', routeParams: { group: 'branding' }, matchParams: { group: 'branding' }, pattern: 'tenant.admin.administration.workspace.*', icon: Palette, permission: 'workspace.view', description: 'Logos, colours and the sender identity on emails.' },
            { label: 'Localization', route: 'tenant.admin.administration.workspace.edit', routeParams: { group: 'localization' }, matchParams: { group: 'localization' }, pattern: 'tenant.admin.administration.workspace.*', icon: Languages, permission: 'workspace.view', description: 'Language, timezone and date formats.' },
            { label: 'Business hours', route: 'tenant.admin.administration.business-hours.index', pattern: 'tenant.admin.administration.business-hours.*', icon: Clock3, permission: 'workspace.view', description: 'When your team is available; SLAs and auto-replies follow these hours.' },
            { label: 'Holidays', route: 'tenant.admin.administration.holidays.index', pattern: 'tenant.admin.administration.holidays.*', icon: CalendarDays, permission: 'workspace.view', description: 'Days off that pause business-hours SLA clocks.' },
        ],
    },
    {
        label: 'People', icon: Users, description: 'Who can sign in, how they are grouped, and what they may do.',
        items: [
            { label: 'Users', route: 'tenant.admin.administration.users.index', pattern: 'tenant.admin.administration.users.*', icon: Users, permission: 'users.view', description: 'Everyone with access to this workspace.' },
            { label: 'Invitations', route: 'tenant.admin.administration.invitations.index', pattern: 'tenant.admin.administration.invitations.*', icon: UserPlus, permission: 'invitations.view', description: 'Invite new teammates and track pending invites.' },
            { label: 'Teams', route: 'tenant.admin.administration.teams.index', pattern: 'tenant.admin.administration.teams.*', icon: Layers, permission: 'teams.view', description: 'Groups of agents that share work and queues.' },
            { label: 'Departments', route: 'tenant.admin.administration.departments.index', pattern: 'tenant.admin.administration.departments.*', icon: Building2, permission: 'departments.view', description: 'Organise teams by department.' },
            { label: 'Roles', route: 'tenant.admin.administration.roles.index', pattern: 'tenant.admin.administration.roles.*', icon: Shield, permission: 'roles.view', description: 'What each role is allowed to see and change.' },
        ],
    },
    {
        label: 'Routing & SLA', icon: Route, description: 'How work is queued, assigned, timed and escalated.',
        items: [
            { label: 'Queues', route: 'tenant.admin.operations.index', pattern: 'tenant.admin.operations.*', tab: 'queues', defaultTab: true, icon: ListOrdered, permission: 'operations.view', description: 'Group incoming work and decide how it is handed to agents.' },
            { label: 'Routing rules', route: 'tenant.admin.operations.index', pattern: 'tenant.admin.operations.*', tab: 'routing', icon: Route, permission: 'operations.view', description: 'Send conversations and tickets to the right team automatically.' },
            { label: 'SLA policies', route: 'tenant.admin.operations.index', pattern: 'tenant.admin.operations.*', tab: 'sla', icon: Timer, permission: 'operations.view', description: 'Response and resolution targets per priority, on business hours or around the clock.' },
            { label: 'Escalations', route: 'tenant.admin.operations.index', pattern: 'tenant.admin.operations.*', tab: 'escalations', icon: Siren, permission: 'operations.view', description: 'What happens when an SLA is close to breaching, or has breached.' },
            { label: 'Agent presence', route: 'tenant.admin.operations.index', pattern: 'tenant.admin.operations.*', tab: 'presence', icon: UserCheck, permission: 'operations.view', description: 'Who is available, and how much work each agent can take.' },
            { label: 'Routing activity', route: 'tenant.admin.operations.index', pattern: 'tenant.admin.operations.*', tab: 'logs', icon: Activity, permission: 'operations.view', description: 'Every routing and escalation decision, newest first.' },
        ],
    },
    {
        label: 'Integrations', icon: PlugZap, description: 'Connect the apps, databases and services your team already uses.',
        items: [
            { label: 'Connections', route: 'tenant.admin.connections.index', patterns: ['tenant.admin.connections.index', 'tenant.admin.connections.show', 'tenant.admin.connections.create', 'tenant.admin.connections.edit'], icon: PlugZap, permission: 'connections.view', description: 'Every connected app and its health.' },
            { label: 'App catalog', route: 'tenant.admin.connections.apps.index', pattern: 'tenant.admin.connections.apps.*', icon: AppWindow, permission: 'connections.catalog.view', description: 'Browse apps you can connect.' },
            { label: 'Data sources', route: 'tenant.admin.connections.data-sources.index', pattern: 'tenant.admin.connections.data-sources.*', icon: ClipboardList, permission: 'connections.data_sources.view', description: 'Data your connections bring into the workspace.' },
            { label: 'API connections', route: 'tenant.admin.connections.api.index', pattern: 'tenant.admin.connections.api.*', icon: Braces, permission: 'connections.api.view', description: 'Connect any REST API.' },
            { label: 'Databases', route: 'tenant.admin.connections.databases.index', pattern: 'tenant.admin.connections.databases.*', icon: Database, permission: 'connections.databases.view', description: 'Read-only database connections.' },
            { label: 'MCP servers', route: 'tenant.admin.connections.mcp.index', pattern: 'tenant.admin.connections.mcp.*', icon: ServerCog, permission: 'connections.mcp.view', description: 'Model Context Protocol servers for AI tools.' },
            { label: 'Inbound webhooks', route: 'tenant.admin.connections.webhooks.index', pattern: 'tenant.admin.connections.webhooks.*', icon: ArrowDownToLine, permission: 'connections.webhooks.view', description: 'Endpoints that receive events from other systems.' },
        ],
    },
    {
        label: 'Integration health', icon: Activity, description: 'Keep connections running: syncs, logs, failures and credentials.',
        items: [
            { label: 'Sync jobs', route: 'tenant.admin.connections.sync-jobs.index', pattern: 'tenant.admin.connections.sync-jobs.*', icon: RotateCcw, permission: 'connections.sync.view', description: 'Scheduled and running data syncs.' },
            { label: 'Connection logs', route: 'tenant.admin.connections.logs.index', pattern: 'tenant.admin.connections.logs.*', icon: ScrollText, permission: 'connections.logs.view', description: 'Requests made by your connections.' },
            { label: 'Failed connections', route: 'tenant.admin.connections.failed.index', pattern: 'tenant.admin.connections.failed.*', icon: AlertTriangle, permission: 'connections.view', description: 'Connections that need attention.' },
            { label: 'Credentials', route: 'tenant.admin.connections.credentials.index', pattern: 'tenant.admin.connections.credentials.*', icon: KeyRound, permission: 'connections.credentials.view', description: 'Stored secrets and tokens.' },
            { label: 'Access permissions', route: 'tenant.admin.connections.permissions.index', pattern: 'tenant.admin.connections.permissions.*', icon: ShieldCheck, permission: 'connections.permissions.manage', description: 'Who may use each connection.' },
            { label: 'Integration settings', route: 'tenant.admin.connections.settings.index', pattern: 'tenant.admin.connections.settings.*', icon: Settings, permission: 'connections.settings.manage', description: 'Defaults for all integrations.' },
        ],
    },
    {
        label: 'Developer', icon: Braces, description: 'API keys, outbound webhooks and API usage.',
        items: [
            { label: 'API keys', route: 'tenant.admin.governance.index', pattern: 'tenant.admin.governance.*', tab: 'api-keys', defaultTab: true, icon: KeyRound, permission: 'governance.view', description: 'Scoped bearer tokens for the tenant API at /tenant-api/v1.' },
            { label: 'Outbound webhooks', route: 'tenant.admin.governance.index', pattern: 'tenant.admin.governance.*', tab: 'webhooks', icon: Webhook, permission: 'governance.view', description: 'Signed event deliveries from this workspace to your own systems.' },
            { label: 'API usage', route: 'tenant.admin.governance.index', pattern: 'tenant.admin.governance.*', tab: 'usage', icon: BarChart3, permission: 'governance.view', description: 'Requests, errors and volume across API keys and webhooks.' },
        ],
    },
    {
        label: 'Compliance', icon: ShieldCheck, description: 'Retention, privacy requests and the audit trail.',
        items: [
            { label: 'Data retention', route: 'tenant.admin.governance.index', pattern: 'tenant.admin.governance.*', tab: 'retention', icon: Archive, permission: 'governance.view', description: 'How long each kind of record is kept before it is deleted.' },
            { label: 'Privacy requests', route: 'tenant.admin.governance.index', pattern: 'tenant.admin.governance.*', tab: 'privacy', icon: UserRoundX, permission: 'governance.view', description: 'Export or erase a customer’s data on request.' },
            { label: 'Audit log', route: 'tenant.admin.governance.index', pattern: 'tenant.admin.governance.*', tab: 'audit', icon: ScrollText, permission: 'governance.view', description: 'Who changed what in this workspace, and when.' },
        ],
    },
];

export function canSeeItem(item, permissions) {
    return (!item.permission && !item.permissions)
        || (item.permission && permissions.includes(item.permission))
        || Boolean(item.permissions?.some((permission) => permissions.includes(permission)));
}

/**
 * A query value of a page URL as Inertia reports it (path plus query) —
 * `?tab=` by default; an item can name another key with `tabParam` (Tickets
 * uses `?view=`).
 */
export function tabFromUrl(url, key = 'tab') {
    return new URLSearchParams((url || '').split('?')[1] || '').get(key);
}

export function itemHref(item, permissions = []) {
    const permitted = item.routesByPermission?.find((candidate) => permissions.includes(candidate.permission));
    const name = permitted?.route || item.route || item.routeName;
    const params = item.tab ? { ...(item.routeParams || {}), [item.tabParam || 'tab']: item.tab } : item.routeParams;

    return route(name, params || undefined);
}

/**
 * Whether `item` is the page on screen. Items that share a route are told
 * apart by their `tab`; a URL with no tab (or an unknown one) belongs to the
 * route's `defaultTab` item.
 */
export function isItemActive(item, url, siblings = []) {
    const patterns = item.patterns?.length ? item.patterns : [item.pattern || item.active].flat();
    if (!patterns.some((pattern) => pattern && route().current(pattern))) return false;

    // Pages of one route told apart by a route parameter, e.g. /workspace/branding.
    if (item.matchParams) {
        if (route().current(item.route, item.matchParams)) return true;
        const claimed = siblings.some((other) => other.matchParams && other.route === item.route && route().current(other.route, other.matchParams));
        return !claimed && Boolean(item.defaultTab);
    }

    if (!item.tab) return true;

    // Matched through one of its detail routes (editing a survey keeps
    // "CSAT surveys" lit): the tab only tells pages of the same route apart.
    if (!route().current(item.route)) return true;

    const tab = tabFromUrl(url, item.tabParam);
    const known = siblings.some((other) => other.route === item.route && other.tab === tab);

    return known ? tab === item.tab : Boolean(item.defaultTab);
}

export function visibleSettingsSections(permissions) {
    return SETTINGS_SECTIONS
        .map((section) => ({ ...section, items: section.items.filter((item) => canSeeItem(item, permissions)) }))
        .filter((section) => section.items.length > 0);
}

/** Route patterns that put the user "in Settings", for the sidebar highlight. */
export const SETTINGS_PATTERNS = [
    'tenant.admin.settings.*',
    'tenant.admin.administration.*',
    'tenant.admin.operations.*',
    'tenant.admin.connections.*',
    'tenant.admin.governance.*',
];
