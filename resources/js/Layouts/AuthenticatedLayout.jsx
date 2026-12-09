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
    CalendarClock,
    CheckSquare,
    CircleUserRound,
    Inbox,
    LayoutDashboard,
    Library,
    LifeBuoy,
    LogOut,
    Menu,
    MessagesSquare,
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
import { SETTINGS_PATTERNS, visibleSettingsSections } from '@/Components/Tenant/Settings/settingsNavigation';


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


/*
 * The sidebar picks a section; the section's own tabs or rail pick the page
 * inside it. So every entry here is one destination with one URL — no
 * submenus, and nothing that points into another page's tabs. Groups are
 * named so a first-time user can tell daily work from setup at a glance.
 * Settings is not in this list: it is pinned at the foot of the sidebar and
 * built from the shared Settings map.
 */
const navigationGroups = [
    {
        label: null,
        items: [
            { label: 'Home', routeName: 'tenant.admin.dashboard', active: 'tenant.admin.dashboard', icon: LayoutDashboard },
        ],
    },
    {
        label: 'Support',
        items: [
            { label: 'Inbox', routeName: 'tenant.admin.inbox.index', active: 'tenant.admin.inbox.*', icon: Inbox, permission: 'inbox.view', badgeKey: 'inbox' },
            { label: 'Tickets', routeName: 'tenant.admin.tickets.index', active: 'tenant.admin.tickets.*', icon: TicketCheck, permission: 'tickets.view' },
            { label: 'Tasks', routeName: 'tenant.admin.tasks.index', active: 'tenant.admin.tasks.*', icon: CheckSquare, permission: 'tasks.view' },
            { label: 'Customers', routeName: 'tenant.admin.customers.index', active: 'tenant.admin.customers.*', icon: UsersRound, permissions: ['customers.view', 'companies.view', 'customers.import', 'tags.manage', 'custom_fields.manage'] },
        ],
    },
    {
        label: 'AI & automation',
        items: [
            { label: 'AI replies', feature: 'aiEnabled', routeName: 'tenant.admin.ai.index', active: 'tenant.admin.ai.*', icon: Sparkles, permission: 'ai.view' },
            {
                label: 'Knowledge',
                active: 'tenant.admin.knowledge.*',
                icon: Library,
                // Opens the first Knowledge tab this user may see; the tabs take it from there.
                destinations: [
                    { permission: 'knowledge.view', routeName: 'tenant.admin.knowledge.index' },
                    { permission: 'knowledge.sources.view', routeName: 'tenant.admin.knowledge.sources.index' },
                    { permission: 'knowledge.retrieval.test', routeName: 'tenant.admin.knowledge.playground.index' },
                    { permission: 'knowledge.analytics.view', routeName: 'tenant.admin.knowledge.analytics.index' },
                    { permission: 'knowledge.settings.manage', routeName: 'tenant.admin.knowledge.settings.edit' },
                ],
                permissions: ['knowledge.view', 'knowledge.sources.view', 'knowledge.retrieval.test', 'knowledge.analytics.view', 'knowledge.settings.manage'],
            },
            { label: 'Automation', routeName: 'tenant.admin.automation.index', active: 'tenant.admin.automation.*', icon: Workflow, permission: 'automation.view' },
        ],
    },
    {
        label: 'Customer channels',
        items: [
            { label: 'Channels', routeName: 'tenant.admin.channels.index', active: ['tenant.admin.channels.*', 'tenant.admin.bot-profiles.*'], icon: MessagesSquare, permission: 'channels.view' },
            { label: 'Help center & forms', routeName: 'tenant.admin.experience.index', active: 'tenant.admin.experience.*', icon: LifeBuoy, permission: 'experience.view' },
        ],
    },
    {
        label: 'Manage',
        items: [
            { label: 'Reports', routeName: 'tenant.admin.reports.index', active: 'tenant.admin.reports.*', icon: BarChart3, permission: 'reports.view' },
            { label: 'Quality', routeName: 'tenant.admin.quality.index', active: 'tenant.admin.quality.*', icon: Star, permission: 'quality.view' },
            { label: 'Workforce', routeName: 'tenant.admin.workforce.index', active: 'tenant.admin.workforce.*', icon: CalendarClock, permission: 'workforce.view' },
        ],
    },
];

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


function canSeeNavigation(item, permissions) {
    return item.permissions
        ? item.permissions.some((permission) => permissions.includes(permission))
        : !item.permission || permissions.includes(item.permission);
}

function NavItem({ label, href, icon: Icon, isActive, onNavigate, badge = 0 }) {
    return (
        <Link
            href={href}
            onClick={onNavigate}
            aria-current={isActive ? 'page' : undefined}
            className={`group relative flex h-11 min-w-0 items-center gap-2.5 rounded-lg pl-2.5 pr-2 text-[13px] transition-colors duration-150 lg:h-9 ${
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
                {label}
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

function isRouteActive(active) {
    return [active].flat().some((pattern) => route().current(pattern));
}

function Sidebar({ tenant, user, avatarUrl, onNavigate, showBrand = false, badges = {} }) {
    const { auth } = usePage().props;
    const permissions = auth?.permissions || [];
    const groups = navigationGroups
        .map((group) => ({
            ...group,
            items: group.items.filter((item) => (!item.feature || tenant?.[item.feature]) && canSeeNavigation(item, permissions)),
        }))
        .filter((group) => group.items.length > 0);
    const itemRoute = (item) => item.destinations?.find((destination) => permissions.includes(destination.permission))?.routeName || item.routeName;

    // Settings opens the Settings page itself (its Overview tab), never a
    // page inside it. Shown when the user can reach at least one setting.
    const canSeeSettings = visibleSettingsSections(permissions).length > 0;

    return (
        <div className="flex h-full flex-col bg-white">
            {showBrand && (
                <div className="flex h-16 shrink-0 items-center border-b border-slate-100 px-4">
                    <Brand tenant={tenant} />
                </div>
            )}

            <nav className="sidebar-scroll min-h-0 flex-1 overflow-y-auto overflow-x-hidden overscroll-contain px-2.5 py-3" aria-label="Main navigation">
                <div className="space-y-4">
                    {groups.map((group, index) => {
                        const headingId = group.label ? `nav-group-${index}` : undefined;

                        return (
                            <div key={group.label || index} role="group" aria-labelledby={headingId}>
                                {group.label && (
                                    <p id={headingId} className="mb-1 px-2.5 text-[11px] font-semibold uppercase tracking-[0.08em] text-slate-500">
                                        {group.label}
                                    </p>
                                )}
                                <div className="space-y-0.5">
                                    {group.items.map((item) => (
                                        <NavItem
                                            key={item.label}
                                            label={item.label}
                                            href={route(itemRoute(item))}
                                            icon={item.icon}
                                            isActive={isRouteActive(item.active)}
                                            onNavigate={onNavigate}
                                            badge={item.badgeKey ? badges[item.badgeKey] || 0 : 0}
                                        />
                                    ))}
                                </div>
                            </div>
                        );
                    })}
                </div>
            </nav>

            {canSeeSettings && (
                <div className="shrink-0 border-t border-slate-100 px-2.5 py-2">
                    <NavItem
                        label="Settings"
                        href={route('tenant.admin.settings.index')}
                        icon={Settings}
                        isActive={isRouteActive(SETTINGS_PATTERNS)}
                        onNavigate={onNavigate}
                    />
                </div>
            )}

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
