import Alert from '@/Components/UI/Alert';
import Toaster from '@/Components/UI/Toaster';
import ThemeToggle from '@/Components/UI/ThemeToggle';
import Avatar from '@/Components/UI/Avatar';
import BrandLogo from '@/Components/BrandLogo';
import SuperadminLayout from '@/Layouts/SuperadminLayout';
import { Menu as HeadlessMenu, Transition } from '@headlessui/react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    BarChart3,
    Bell,
    Bot,
    Cable,
    CalendarClock,
    CheckSquare,
    ChevronDown,
    CircleUserRound,
    Code2,
    Database,
    FlaskConical,
    Gauge,
    Globe2,
    Inbox,
    LayoutDashboard,
    Library,
    LogOut,
    Menu,
    Search,
    Settings,
    Sparkles,
    Star,
    TicketCheck,
    UsersRound,
    Workflow,
    X,
} from 'lucide-react';
import { Fragment, useEffect, useState } from 'react';
import { start as startDesktopNotifications } from '@/Lib/desktopNotifications';
import useDarkTheme from '@/Lib/useDarkTheme';


const DEFAULT_TENANT_PRIMARY = '#059669';

function tenantBrandVariables(primaryColor, secondaryColor) {
    const primary = /^#[0-9A-Fa-f]{6}$/.test(primaryColor ?? '')
        ? primaryColor
        : DEFAULT_TENANT_PRIMARY;
    const secondary = /^#[0-9A-Fa-f]{6}$/.test(secondaryColor ?? '')
        ? secondaryColor
        : '#0F172A';
    const rgb = (hex) => [1, 3, 5].map((offset) => Number.parseInt(hex.slice(offset, offset + 2), 16));
    const mix = (hex, target, amount) => rgb(hex)
        .map((channel, index) => Math.round(channel + (target[index] - channel) * amount))
        .join(' ');

    return {
        '--brand-50': mix(primary, [255, 255, 255], 0.94),
        '--brand-100': mix(primary, [255, 255, 255], 0.86),
        '--brand-200': mix(primary, [255, 255, 255], 0.72),
        '--brand-300': mix(primary, [255, 255, 255], 0.54),
        '--brand-400': mix(primary, [255, 255, 255], 0.28),
        '--brand-500': mix(primary, [255, 255, 255], 0.12),
        '--brand-600': rgb(primary).join(' '),
        '--brand-700': mix(primary, [0, 0, 0], 0.15),
        '--brand-800': mix(primary, [0, 0, 0], 0.3),
        '--brand-900': mix(primary, [0, 0, 0], 0.45),
        '--focus-ring': primary,
        '--tenant-secondary': secondary,
    };
}


const primaryNavigation = [
    {
        label: 'Dashboard',
        routeName: 'tenant.admin.dashboard',
        active: 'tenant.admin.dashboard',
        icon: LayoutDashboard,
    },
    {
        label: 'Inbox',
        routeName: 'tenant.admin.inbox.index',
        active: 'tenant.admin.inbox.*',
        icon: Inbox,
        permission: 'inbox.view',
        badgeKey: 'inbox',
    },
    {
        label: 'Tickets',
        routeName: 'tenant.admin.tickets.index',
        active: 'tenant.admin.tickets.*',
        icon: TicketCheck,
        permission: 'tickets.view',
    },
    {
        label: 'Tasks',
        routeName: 'tenant.admin.tasks.index',
        active: 'tenant.admin.tasks.*',
        icon: CheckSquare,
        permission: 'tasks.view',
    },
    {
        label: 'Customers',
        routeName: 'tenant.admin.customers.index',
        active: 'tenant.admin.customers.*',
        icon: UsersRound,
        permissions: ['customers.view', 'companies.view', 'customers.import', 'tags.manage', 'custom_fields.manage'],
    },
    {
        label: 'Customer Channels',
        destinations: [
            { permission: 'channels.view', routeName: 'tenant.admin.channels.index' },
            { permission: 'experience.view', routeName: 'tenant.admin.experience.index' },
        ],
        active: ['tenant.admin.channels.*', 'tenant.admin.experience.*'],
        icon: Globe2,
        permissions: ['channels.view', 'experience.view'],
    },
    {
        label: 'Knowledge',
        active: 'tenant.admin.knowledge.*',
        icon: Library,
        permissions: ['knowledge.view', 'knowledge.sources.view', 'knowledge.retrieval.test', 'knowledge.analytics.view', 'knowledge.settings.manage'],
        children: [
            { label: 'Overview', routeName: 'tenant.admin.knowledge.index', active: 'tenant.admin.knowledge.index', icon: LayoutDashboard, permission: 'knowledge.view' },
            { label: 'Knowledge bases', routeName: 'tenant.admin.knowledge.bases.index', active: ['tenant.admin.knowledge.bases.*', 'tenant.admin.knowledge.collections.*'], icon: Library, permission: 'knowledge.view' },
            {
                label: 'Content', routeName: 'tenant.admin.knowledge.sources.index', icon: Database, permission: 'knowledge.sources.view',
                active: [
                    'tenant.admin.knowledge.sources.*', 'tenant.admin.knowledge.documents.*', 'tenant.admin.knowledge.websites.*',
                    'tenant.admin.knowledge.faqs.*', 'tenant.admin.knowledge.articles.*', 'tenant.admin.knowledge.text-sources.*',
                ],
            },
            { label: 'Test knowledge', routeName: 'tenant.admin.knowledge.playground.index', active: 'tenant.admin.knowledge.playground.*', icon: FlaskConical, permission: 'knowledge.retrieval.test' },
            {
                label: 'Insights', icon: BarChart3, permissions: ['knowledge.analytics.view', 'knowledge.sources.view'],
                destinations: [
                    { permission: 'knowledge.analytics.view', routeName: 'tenant.admin.knowledge.analytics.index' },
                    { permission: 'knowledge.sources.view', routeName: 'tenant.admin.knowledge.processing.index' },
                ],
                active: ['tenant.admin.knowledge.analytics.*', 'tenant.admin.knowledge.processing.*', 'tenant.admin.knowledge.failed.*'],
            },
            { label: 'Settings', routeName: 'tenant.admin.knowledge.settings.edit', active: 'tenant.admin.knowledge.settings.*', icon: Settings, permission: 'knowledge.settings.manage' },
        ],
    },
    {
        label: 'AI',
        routeName: 'tenant.admin.ai.index',
        active: 'tenant.admin.ai.*',
        icon: Sparkles,
        permission: 'ai.view',
    },
    {
        label: 'Operations',
        active: ['tenant.admin.operations.*', 'tenant.admin.automation.*', 'tenant.admin.reports.*', 'tenant.admin.quality.*', 'tenant.admin.workforce.*'],
        icon: Gauge,
        permissions: ['operations.view', 'automation.view', 'reports.view', 'quality.view', 'workforce.view'],
        children: [
            { label: 'Overview', routeName: 'tenant.admin.operations.index', active: 'tenant.admin.operations.*', icon: Gauge, permission: 'operations.view' },
            { label: 'Automation', routeName: 'tenant.admin.automation.index', active: 'tenant.admin.automation.*', icon: Workflow, permission: 'automation.view' },
            { label: 'Reports', routeName: 'tenant.admin.reports.index', active: 'tenant.admin.reports.index', icon: BarChart3, permission: 'reports.view' },
            { label: 'Bot performance', routeName: 'tenant.admin.reports.bot-performance', active: 'tenant.admin.reports.bot-performance', icon: Bot, permission: 'reports.view' },
            { label: 'Quality', routeName: 'tenant.admin.quality.index', active: 'tenant.admin.quality.*', icon: Star, permission: 'quality.view' },
            { label: 'Workforce', routeName: 'tenant.admin.workforce.index', active: 'tenant.admin.workforce.*', icon: CalendarClock, permission: 'workforce.view' },
        ],
    },
    {
        label: 'Platform',
        destinations: [
            { permission: 'connections.view', routeName: 'tenant.admin.connections.overview' },
            { permission: 'governance.view', routeName: 'tenant.admin.governance.index' },
        ],
        active: ['tenant.admin.connections.*', 'tenant.admin.governance.*'],
        icon: Cable,
        permissions: ['connections.view', 'governance.view'],
    },
];

const administrationItem = {
    label: 'Configuration',
    destinations: [
        { permission: 'users.view', routeName: 'tenant.admin.administration.users.index' },
        { permission: 'invitations.view', routeName: 'tenant.admin.administration.invitations.index' },
        { permission: 'teams.view', routeName: 'tenant.admin.administration.teams.index' },
        { permission: 'departments.view', routeName: 'tenant.admin.administration.departments.index' },
        { permission: 'roles.view', routeName: 'tenant.admin.administration.roles.index' },
        { permission: 'workspace.view', routeName: 'tenant.admin.administration.workspace.edit' },
    ],
    active: 'tenant.admin.administration.*',
    icon: Settings,
    permissions: ['users.view', 'invitations.view', 'teams.view', 'departments.view', 'roles.view', 'workspace.view'],
};


function Brand({ tenant, onDark = false }) {
    // A workspace may upload one logo or two. The dark-ground file is used on
    // a surface that is dark whatever the theme, and whenever the dark theme
    // is on — the header and sidebar both go dark with it. The light logo is
    // the fallback rather than nothing: an awkward logo beats an empty header.
    const isDark = useDarkTheme();
    const wantsDark = onDark || isDark;
    const source = wantsDark
        ? tenant?.logoDarkUrl || tenant?.logoUrl
        : tenant?.logoUrl;

    if (!source) {
        return (
            <Link href={route('tenant.admin.dashboard')} className="flex min-w-0 items-center">
                <BrandLogo onDark={wantsDark} className="h-9 w-auto max-w-[11rem]" />
            </Link>
        );
    }

    return (
        <Link href={route('tenant.admin.dashboard')} className="flex min-w-0 items-center">
            <img
                src={source}
                alt={tenant.companyName || 'Workspace logo'}
                className="h-9 w-auto max-w-[11rem] object-contain"
            />
        </Link>
    );
}


function NavItem({ item, onNavigate, badge = 0 }) {
    const Icon = item.icon;
    const permissions = usePage().props.auth?.permissions || [];
    const routeName = item.destinations?.find((destination) => permissions.includes(destination.permission))?.routeName || item.routeName;
    const patterns = Array.isArray(item.active) ? item.active : [item.active];
    const isActive = patterns.some((pattern) => route().current(pattern));
    const visibleChildren = item.children?.filter((child) => child.permissions
        ? child.permissions.some((permission) => permissions.includes(permission))
        : !child.permission || permissions.includes(child.permission)) || [];
    const [expanded, setExpanded] = useState(isActive);

    useEffect(() => {
        if (isActive) setExpanded(true);
    }, [isActive]);

    if (visibleChildren.length) {
        return (
            <div className="space-y-1">
                <button
                    type="button"
                    onClick={() => setExpanded((value) => !value)}
                    aria-expanded={expanded}
                    className={`group relative flex h-9 w-full min-w-0 items-center gap-2.5 rounded-lg pl-2.5 pr-2 text-left text-[13px] transition-colors duration-150 ${
                        isActive
                            ? 'bg-brand-50 font-semibold text-brand-700'
                            : 'font-medium text-slate-600 hover:bg-slate-100/70 hover:text-slate-900'
                    }`}
                >
                    {isActive && <span className="absolute left-0 top-1/2 h-4 w-[3px] -translate-y-1/2 rounded-r-full bg-brand-600" aria-hidden="true" />}
                    <Icon className={`h-4 w-4 shrink-0 ${isActive ? 'text-brand-600' : 'text-slate-400 group-hover:text-slate-600'}`} strokeWidth={2} aria-hidden="true" />
                    <span className="min-w-0 flex-1 truncate">{item.label}</span>
                    <ChevronDown className={`h-4 w-4 shrink-0 text-slate-400 transition-transform duration-200 ${expanded ? 'rotate-180' : ''}`} aria-hidden="true" />
                </button>

                {expanded && (
                    <div className="ml-4 space-y-0.5 border-l border-slate-200 py-1 pl-2">
                        {visibleChildren.map((child) => {
                            const ChildIcon = child.icon;
                            const childRoute = child.destinations?.find((destination) => permissions.includes(destination.permission))?.routeName || child.routeName;
                            const childPatterns = Array.isArray(child.active) ? child.active : [child.active];
                            const childActive = childPatterns.some((pattern) => route().current(pattern));

                            return (
                                <Link
                                    key={child.label}
                                    href={route(childRoute)}
                                    onClick={onNavigate}
                                    aria-current={childActive ? 'page' : undefined}
                                    className={`flex h-8 min-w-0 items-center gap-2 rounded-md px-2 text-[12px] transition-colors ${
                                        childActive ? 'bg-brand-50 font-semibold text-brand-700' : 'font-medium text-slate-500 hover:bg-slate-100/70 hover:text-slate-900'
                                    }`}
                                >
                                    <ChildIcon className={`h-3.5 w-3.5 shrink-0 ${childActive ? 'text-brand-600' : 'text-slate-400'}`} strokeWidth={2} aria-hidden="true" />
                                    <span className="truncate">{child.label}</span>
                                </Link>
                            );
                        })}
                    </div>
                )}
            </div>
        );
    }

    return (
        <Link
            href={route(routeName)}
            onClick={onNavigate}
            aria-current={isActive ? 'page' : undefined}
            className={`group relative flex h-9 min-w-0 items-center gap-2.5 rounded-lg pl-2.5 pr-2 text-[13px] transition-colors duration-150 ${
                isActive
                    ? 'bg-brand-50 font-semibold text-brand-700'
                    : 'font-medium text-slate-600 hover:bg-slate-100/70 hover:text-slate-900'
            }`}
        >
            {isActive && (
                <span
                    className="absolute left-0 top-1/2 h-4 w-[3px] -translate-y-1/2 rounded-r-full bg-brand-600"
                    aria-hidden="true"
                />
            )}

            <Icon
                className={`h-4 w-4 shrink-0 transition-colors duration-150 ${
                    isActive ? 'text-brand-600' : 'text-slate-400 group-hover:text-slate-600'
                }`}
                strokeWidth={2}
                aria-hidden="true"
            />

            <span className="min-w-0 flex-1 truncate">
                {item.label}
            </span>

            {badge > 0 && (
                <span
                    className={`shrink-0 rounded-full px-1.5 text-[10px] font-bold leading-[18px] ${
                        isActive ? 'bg-brand-600 text-white' : 'bg-slate-200 text-slate-700'
                    }`}
                    aria-label={`${badge} unread`}
                >
                    {badge > 99 ? '99+' : badge}
                </span>
            )}
        </Link>
    );
}


const workspaceNavigation = [
    {
        patterns: ['tenant.admin.connections.*', 'tenant.admin.governance.*'],
        label: 'Platform workspace',
        items: [
            { label: 'Connections', routeName: 'tenant.admin.connections.overview', active: 'tenant.admin.connections.*', permission: 'connections.view', icon: Cable },
            { label: 'Developer', routeName: 'tenant.admin.governance.index', active: 'tenant.admin.governance.*', permission: 'governance.view', icon: Code2 },
        ],
    },
];

function WorkspaceNavigation({ permissions = [] }) {
    const workspace = workspaceNavigation.find((group) =>
        group.patterns.some((pattern) => route().current(pattern)),
    );

    if (!workspace) return null;

    const items = workspace.items.filter((item) =>
        permissions.includes(item.permission),
    );

    return (
        <div className="mb-6 min-w-0 rounded-xl border border-slate-200/80 bg-white px-2 shadow-sm">
            <nav
                className="flex gap-1 overflow-x-auto p-1"
                aria-label={workspace.label}
            >
                {items.map((item) => {
                    const Icon = item.icon;
                    const active = route().current(item.active);

                    return (
                        <Link
                            key={item.routeName}
                            href={route(item.routeName)}
                            className={`flex shrink-0 items-center gap-2 rounded-lg px-3 py-2 text-sm font-medium transition-colors ${
                                active
                                    ? 'bg-brand-50 text-brand-800'
                                    : 'text-slate-500 hover:bg-slate-50 hover:text-slate-900'
                            }`}
                        >
                            <Icon
                                className={`h-4 w-4 ${
                                    active ? 'text-brand-600' : 'text-slate-400'
                                }`}
                                strokeWidth={1.8}
                                aria-hidden="true"
                            />
                            {item.label}
                        </Link>
                    );
                })}
            </nav>
        </div>
    );
}


function Sidebar({ tenant, user, avatarUrl, onNavigate, showBrand = false, badges = {} }) {
    const { auth } = usePage().props;
    const canSee = (item) => item.permissions
        ? item.permissions.some((permission) => auth?.permissions?.includes(permission))
        : !item.permission || auth?.permissions?.includes(item.permission);
    // Configuration is just the last stop in the same list — a divider and a
    // second heading made one nav look like two.
    const visibleNavigation = [...primaryNavigation, administrationItem].filter(canSee);

    return (
        <div className="flex h-full flex-col bg-white">
            {showBrand && (
                <div className="flex h-16 shrink-0 items-center border-b border-slate-100 px-4">
                    <Brand tenant={tenant} />
                </div>
            )}

            <div className="sidebar-scroll min-h-0 flex-1 overflow-y-auto overflow-x-hidden overscroll-contain px-2.5 py-3">
                

                <nav className="space-y-1" aria-label="Tenant navigation">
                    {visibleNavigation.map((item) => (
                        <NavItem
                            key={item.label}
                            item={item}
                            onNavigate={onNavigate}
                            badge={item.badgeKey ? badges[item.badgeKey] || 0 : 0}
                        />
                    ))}
                </nav>
            </div>

            <div className="shrink-0 border-t border-slate-100 p-2.5">
                <Link
                    href={route('tenant.admin.profile.edit')}
                    onClick={onNavigate}
                    className="flex min-w-0 items-center gap-2.5 rounded-lg px-2 py-1.5 transition-colors hover:bg-slate-100/70"
                >
                    <span className="relative shrink-0">
                        <Avatar
                            name={user?.name}
                            src={avatarUrl}
                            size="sm"
                        />
                        <span
                            className="absolute -bottom-0.5 -right-0.5 h-2.5 w-2.5 rounded-full bg-emerald-500 ring-2 ring-white dark:ring-slate-900"
                            aria-hidden="true"
                        />
                    </span>

                    <div className="min-w-0 flex-1">
                        <p className="truncate text-[13px] font-semibold text-slate-800">
                            {user?.name || 'Team member'}
                        </p>
                        <p className="truncate text-[11px] text-slate-500">
                            {user?.email}
                        </p>
                    </div>
                </Link>
            </div>
        </div>
    );
}


/**
 * Navbar User Menu
 *
 * Only the avatar is visible in the navbar.
 * Username/email are displayed inside the dropdown.
 */
function UserMenu({ user, avatarUrl, onDark = false }) {
    return (
        <HeadlessMenu
            as="div"
            className="relative shrink-0"
        >

            <HeadlessMenu.Button
                type="button"
                aria-label="Open user menu"
                className={`flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2 ${
                    onDark
                        ? 'border-white/15 bg-white/5 hover:border-white/30 hover:bg-white/10 focus-visible:ring-offset-slate-950'
                        : 'border-slate-200 bg-white hover:border-slate-300 hover:bg-slate-50'
                }`}
            >
                <span className="flex shrink-0 items-center justify-center">
                    <Avatar
                        name={user?.name}
                        src={avatarUrl}
                        size="sm"
                    />
                </span>
            </HeadlessMenu.Button>


            <Transition
                as={Fragment}
                enter="transition ease-out duration-100"
                enterFrom="translate-y-1 opacity-0"
                enterTo="translate-y-0 opacity-100"
                leave="transition ease-in duration-75"
                leaveFrom="opacity-100"
                leaveTo="opacity-0"
            >

                <HeadlessMenu.Items
                    className="
                        absolute right-0 z-50 mt-2
                        w-64
                        overflow-hidden
                        rounded-xl
                        border border-slate-200
                        bg-white
                        shadow-[0_16px_40px_rgb(15_23_42_/_0.12)]
                        focus:outline-none
                    "
                >

                    {/* Account details */}
                    <div className="border-b border-slate-100 px-3 py-2.5">
                        <p className="truncate text-sm font-semibold text-slate-800">
                            {user?.name || 'Team member'}
                        </p>

                        <p className="mt-0.5 truncate text-xs text-slate-500">
                            {user?.email || 'Signed in'}
                        </p>
                    </div>


                    {/* Actions */}
                    <div className="p-1.5">
                        <HeadlessMenu.Item>
                            {({ active }) => (
                                <Link
                                    href={route('tenant.admin.profile.edit')}
                                    className={`flex w-full items-center gap-2 rounded-md px-2.5 py-2 text-left text-sm text-slate-700 ${active ? 'bg-slate-50' : ''}`}
                                >
                                    <CircleUserRound className="h-4 w-4 shrink-0" aria-hidden="true" />
                                    <span>My profile</span>
                                </Link>
                            )}
                        </HeadlessMenu.Item>

                        <div className="my-1 h-px bg-slate-100" />

                        <HeadlessMenu.Item>
                            {({ active }) => (
                                <button
                                    type="button"
                                    onClick={() =>
                                        router.post(
                                            route('tenant.logout'),
                                        )
                                    }
                                    className={`
                                        flex w-full
                                        items-center gap-2
                                        rounded-md
                                        px-2.5 py-2
                                        text-left text-sm
                                        text-rose-600
                                        ${
                                            active
                                                ? 'bg-rose-50'
                                                : ''
                                        }
                                    `}
                                >
                                    <LogOut
                                        className="h-4 w-4 shrink-0"
                                        aria-hidden="true"
                                    />

                                    <span>
                                        Log out
                                    </span>
                                </button>
                            )}
                        </HeadlessMenu.Item>
                    </div>

                </HeadlessMenu.Items>

            </Transition>

        </HeadlessMenu>
    );
}


function NavbarSearch({ onDark = false }) {
    const [query, setQuery] = useState('');

    const submit = (event) => {
        event.preventDefault();

        const value = query.trim();

        if (value) {
            router.get(
                route('tenant.admin.search'),
                { q: value },
            );
        }
    };

    return (
        <form
            onSubmit={submit}
            role="search"
            className="relative w-full"
        >
            <Search
                className="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"
                aria-hidden="true"
            />

            <input
                type="search"
                value={query}
                onChange={(event) =>
                    setQuery(event.target.value)
                }
                placeholder="Search contacts, tickets, conversations…"
                aria-label="Search workspace"
                className={`h-10 w-full rounded-xl border pl-10 pr-3 text-sm transition-all focus:ring-4 ${
                    onDark
                        ? 'border-white/10 bg-white/5 text-white placeholder:text-slate-500 focus:border-white/25 focus:bg-white/10 focus:ring-white/10'
                        : 'border-slate-200 bg-white text-slate-900 placeholder:text-slate-400 shadow-soft focus:border-brand-300 focus:ring-brand-100/70'
                }`}
            />
        </form>
    );
}


function notificationContent(notification) {
    if (
        typeof notification.data === 'object' &&
        notification.data !== null
    ) {
        return notification.data;
    }

    try {
        return JSON.parse(notification.data || '{}');
    } catch {
        return {};
    }
}


function NotificationMenu({ notifications, polledUnread = null, onDark = false }) {
    const recent = notifications?.recent || [];
    const shared = notifications?.unreadCount || 0;
    // Inertia's shared props only refresh on a page visit, so the badge would
    // sit stale on a screen someone is working in. The layout's poller reports
    // the live count; it wins once it has an answer.
    const unreadCount = polledUnread === null ? shared : Math.max(polledUnread, 0);

    const markRead = (id) =>
        router.put(
            route(
                'tenant.admin.notifications.read',
                id,
            ),
            {},
            {
                preserveScroll: true,
            },
        );

    const markAllRead = () =>
        router.put(
            route(
                'tenant.admin.notifications.read-all',
            ),
            {},
            {
                preserveScroll: true,
            },
        );

    return (
        <HeadlessMenu
            as="div"
            className="relative shrink-0"
        >

            {/* Notification button */}
            <HeadlessMenu.Button
                aria-label={`Notifications${
                    unreadCount
                        ? `, ${unreadCount} unread`
                        : ''
                }`}
                className={`relative flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2 ${
                    onDark
                        ? 'border-white/15 bg-white/5 text-slate-300 hover:border-white/30 hover:bg-white/10 hover:text-white focus-visible:ring-offset-slate-950'
                        : 'border-slate-200 bg-white text-slate-500 hover:border-slate-300 hover:bg-slate-50 hover:text-slate-900'
                }`}
            >
                <Bell
                    className="h-[18px] w-[18px]"
                    aria-hidden="true"
                />

                {unreadCount > 0 && (
                    <span
                        className="
                            absolute right-0 top-0
                            min-w-[17px]
                            rounded-full
                            bg-rose-600
                            px-1
                            text-center
                            text-[10px]
                            font-bold
                            leading-[17px]
                            text-white
                        "
                    >
                        {unreadCount > 99
                            ? '99+'
                            : unreadCount}
                    </span>
                )}
            </HeadlessMenu.Button>


            {/* Notification dropdown */}
            <Transition
                as={Fragment}
                enter="transition ease-out duration-100"
                enterFrom="translate-y-1 opacity-0"
                enterTo="translate-y-0 opacity-100"
                leave="transition ease-in duration-75"
                leaveFrom="opacity-100"
                leaveTo="opacity-0"
            >
                <HeadlessMenu.Items
                    className="
                        absolute right-0 z-50 mt-2
                        w-[min(22rem,calc(100vw-1.5rem))]
                        overflow-hidden
                        rounded-xl
                        border border-slate-200
                        bg-white
                        shadow-[0_16px_40px_rgb(15_23_42_/_0.12)]
                        focus:outline-none
                    "
                >

                    {/* Header */}
                    <div className="flex items-center justify-between gap-3 border-b border-slate-100 px-4 py-3">

                        <div className="min-w-0">
                            <p className="text-sm font-semibold text-slate-900">
                                Notifications
                            </p>

                            <p className="truncate text-xs text-slate-500">
                                {unreadCount
                                    ? `${unreadCount} unread`
                                    : 'You are all caught up'}
                            </p>
                        </div>


                        {unreadCount > 0 && (
                            <button
                                type="button"
                                onClick={markAllRead}
                                className="
                                    shrink-0
                                    whitespace-nowrap
                                    text-xs
                                    font-semibold
                                    text-brand-700
                                    hover:text-brand-800
                                "
                            >
                                Mark all read
                            </button>
                        )}

                    </div>


                    {/* Notification list */}
                    <div className="max-h-80 overflow-y-auto">

                        {recent.length ? (
                            recent.map(
                                (notification) => {
                                    const data =
                                        notificationContent(
                                            notification,
                                        );

                                    return (
                                        <HeadlessMenu.Item
                                            key={
                                                notification.id
                                            }
                                        >
                                            {({
                                                active,
                                            }) => (
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        markRead(
                                                            notification.id,
                                                        )
                                                    }
                                                    className={`
                                                        flex w-full
                                                        gap-3
                                                        border-b
                                                        border-slate-100
                                                        px-4 py-3
                                                        text-left
                                                        last:border-0
                                                        ${
                                                            active
                                                                ? 'bg-slate-50'
                                                                : ''
                                                        }
                                                    `}
                                                >
                                                    <span
                                                        className={`
                                                            mt-1
                                                            h-2 w-2
                                                            shrink-0
                                                            rounded-full
                                                            ${
                                                                notification.read_at
                                                                    ? 'bg-slate-200'
                                                                    : 'bg-brand-500'
                                                            }
                                                        `}
                                                    />

                                                    <span className="min-w-0 flex-1">

                                                        <span className="block truncate text-sm font-medium text-slate-800">
                                                            {data.title ||
                                                                notification.type.replaceAll(
                                                                    '_',
                                                                    ' ',
                                                                )}
                                                        </span>

                                                        <span className="mt-0.5 block line-clamp-2 text-xs leading-5 text-slate-500">
                                                            {data.message ||
                                                                data.policy ||
                                                                'Open notifications for more details.'}
                                                        </span>

                                                    </span>
                                                </button>
                                            )}
                                        </HeadlessMenu.Item>
                                    );
                                },
                            )
                        ) : (
                            <p className="px-4 py-8 text-center text-sm text-slate-500">
                                No notifications yet.
                            </p>
                        )}

                    </div>


                    <Link
                        href={route(
                            'tenant.admin.notifications.index',
                        )}
                        className="
                            block
                            border-t border-slate-100
                            px-4 py-3
                            text-center
                            text-xs
                            font-semibold
                            text-brand-700
                            hover:bg-slate-50
                        "
                    >
                        View all notifications
                    </Link>

                </HeadlessMenu.Items>
            </Transition>

        </HeadlessMenu>
    );
}


export default function AuthenticatedLayout({
    header,
    title,
    children,
    flush = false,
}) {
    const { auth, tenant, flash } = usePage().props;
    const [mobileOpen, setMobileOpen] = useState(false);
    // One poll drives every live counter in the chrome: the bell and the
    // sidebar's inbox badge. Owned here rather than inside the bell so both
    // read the same payload instead of opening a request each.
    const [feed, setFeed] = useState(null);
    const isTenant = auth?.guard === 'tenant';

    // Declared before the non-tenant early return: hooks cannot be conditional.
    useEffect(() => {
        if (!isTenant) return undefined;

        return startDesktopNotifications(route('tenant.admin.notifications.feed'), setFeed);
    }, [isTenant]);

    if (!isTenant) {
        return (
            <SuperadminLayout header={header}>
                {children}
            </SuperadminLayout>
        );
    }

    const user = auth.user;
    // The shared prop is right on arrival; the poll keeps it honest after that.
    const inboxUnread = feed?.inbox_unread ?? tenant?.inboxUnread ?? 0;
    const canSearch =
        auth.permissions?.includes('customers.view') ||
        auth.permissions?.includes('inbox.view');

    return (
        <div
            style={tenantBrandVariables(tenant?.primaryColor, tenant?.secondaryColor)}
            className="flex h-screen w-full max-w-full flex-col overflow-hidden app-ground text-slate-900"
        >
            <Head>
                <meta name="theme-color" content={tenant?.primaryColor || DEFAULT_TENANT_PRIMARY} />
            </Head>

            <style>{`
                .sidebar-scroll {
                    scrollbar-width: thin;
                    scrollbar-color: transparent transparent;
                }

                .sidebar-scroll:hover {
                    scrollbar-color: rgb(203 213 225) transparent;
                }

                .sidebar-scroll::-webkit-scrollbar {
                    width: 5px;
                }

                .sidebar-scroll::-webkit-scrollbar-track {
                    background: transparent;
                }

                .sidebar-scroll::-webkit-scrollbar-thumb {
                    border-radius: 9999px;
                    background-color: transparent;
                    transition: background-color 150ms ease;
                }

                .sidebar-scroll:hover::-webkit-scrollbar-thumb {
                    background-color: rgb(203 213 225);
                }

                .sidebar-scroll:hover::-webkit-scrollbar-thumb:hover {
                    background-color: rgb(148 163 184);
                }
            `}</style>

            {/* Mobile navigation drawer */}
            <div
                className={`fixed inset-0 z-50 lg:hidden ${
                    mobileOpen ? 'pointer-events-auto' : 'pointer-events-none'
                }`}
                aria-hidden={!mobileOpen}
            >
                <button
                    type="button"
                    aria-label="Close navigation"
                    onClick={() => setMobileOpen(false)}
                    className={`absolute inset-0 bg-slate-950/35 backdrop-blur-[2px] transition-opacity duration-200 ${
                        mobileOpen ? 'opacity-100' : 'opacity-0'
                    }`}
                />

                <aside
                    className={`relative h-full w-[min(16rem,calc(100vw-10rem))] bg-white shadow-[0_24px_70px_rgb(15_23_42_/_0.22)] transition-transform duration-200 ease-out ${
                        mobileOpen ? 'translate-x-0' : '-translate-x-full'
                    }`}
                >
                    <button
                        type="button"
                        aria-label="Close menu"
                        onClick={() => setMobileOpen(false)}
                        className="absolute right-3 top-3 z-10 flex h-9 w-9 items-center justify-center rounded-xl border border-slate-200 bg-white text-slate-500 shadow-sm transition-colors hover:bg-slate-50 hover:text-slate-900"
                    >
                        <X className="h-4 w-4" />
                    </button>

                    <Sidebar
                        tenant={tenant}
                        user={user}
                        avatarUrl={auth.avatarUrl}
                        onNavigate={() => setMobileOpen(false)}
                        showBrand
                        badges={{ inbox: inboxUnread }}
                    />
                </aside>
            </div>

            {/* Global top bar — spans the full width above the sidebar. */}
            <header className="z-40 h-16 shrink-0 border-b border-slate-200 bg-white text-slate-900">
                <div className="flex h-full min-w-0 items-center gap-3 px-3 sm:px-5 lg:px-6 xl:px-8">
                    <button
                        type="button"
                        aria-label="Open navigation"
                        aria-expanded={mobileOpen}
                        onClick={() => setMobileOpen(true)}
                        className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-slate-200 bg-white text-slate-600 shadow-soft transition-colors hover:bg-slate-50 hover:text-slate-900 lg:hidden"
                    >
                        <Menu className="h-[18px] w-[18px]" />
                    </button>

                    <div className="flex min-w-0 shrink-0 items-center lg:w-[12.75rem]">
                        <Brand tenant={tenant} />
                    </div>

                    <div className="hidden h-6 w-px shrink-0 bg-slate-300 lg:block" aria-hidden="true" />

                    <div className="hidden min-w-0 lg:block">
                        <p className="truncate text-[15px] font-semibold tracking-[-0.01em] text-slate-900">
                            {title || 'Workspace'}
                        </p>
                        <div className="mt-0.5 flex items-center gap-1.5 text-xs text-slate-500">
                            <span className="h-1.5 w-1.5 rounded-full bg-brand-500" />
                            <span className="truncate">
                                {tenant?.companyName || 'Workspace'}
                            </span>
                        </div>
                    </div>

                    <div className="flex-1" />

                    {canSearch && (
                        <div className="hidden w-[clamp(16rem,26vw,28rem)] lg:block">
                            <NavbarSearch />
                        </div>
                    )}

                    <div className="flex shrink-0 items-center justify-end gap-2">
                        {canSearch && (
                            <Link
                                href={route('tenant.admin.search')}
                                aria-label="Search workspace"
                                className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-slate-200 bg-white text-slate-500 shadow-soft transition-colors hover:bg-slate-50 hover:text-slate-900 lg:hidden"
                            >
                                <Search className="h-[18px] w-[18px]" />
                            </Link>
                        )}

                        <ThemeToggle />

                        <NotificationMenu notifications={tenant?.notifications} polledUnread={feed ? feed.unread_count ?? 0 : null} />

                        <div className="hidden h-5 w-px shrink-0 bg-slate-300 sm:block" aria-hidden="true" />

                        <UserMenu
                            user={user}
                            avatarUrl={auth.avatarUrl}
                        />
                    </div>
                </div>
            </header>

            <div className="flex min-h-0 flex-1">
                {/* White sidebar against the greyer header, so the two surfaces read apart. */}
                <aside className="z-30 hidden w-[13rem] shrink-0 overflow-hidden border-r border-slate-200/80 bg-white lg:block">                    
                    <Sidebar
                        tenant={tenant}
                        user={user}
                        avatarUrl={auth.avatarUrl}
                        badges={{ inbox: inboxUnread }}
                    />
                </aside>

                <div className="flex min-w-0 flex-1 flex-col">
                    <main className="sidebar-scroll min-h-0 min-w-0 flex-1 overflow-y-auto overflow-x-hidden overscroll-contain">
                        <div className={flush
                            ? 'min-h-full w-full'
                            : 'mx-auto w-full max-w-[1480px] px-4 py-5 sm:px-5 sm:py-6 lg:px-7 lg:py-7 xl:px-8 xl:py-8'}>
                            {flash?.status && (
                                <Alert tone="success" className="mb-4">
                                    {flash.status}
                                </Alert>
                            )}

                            {flash?.error && (
                                <Alert tone="danger" className="mb-4">
                                    {flash.error}
                                </Alert>
                            )}

                            {header && (
                                <div className="mb-5 min-w-0 sm:mb-6">
                                    {header}
                                </div>
                            )}

                            <WorkspaceNavigation permissions={auth.permissions || []} />

                            <div className="min-w-0">
                                {children}
                            </div>
                        </div>
                    </main>
                </div>
            </div>

            <Toaster />
        </div>
    );
}
