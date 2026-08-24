import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import PageLoading from '@/Components/UI/PageLoading';
import { Link, usePage } from '@inertiajs/react';

/**
 * A workspace with its own left-hand rail, for areas that are a long list of
 * settings rather than a handful of peer screens.
 *
 * The horizontal shell runs out of room once a section has ten-plus
 * destinations grouped under headings: the tabs start scrolling sideways, the
 * groups collapse into one undifferentiated row, and you lose any sense of
 * where you are. A vertical rail keeps the whole map visible and lets the
 * groups keep their names.
 */
export default function VerticalWorkspaceShell({
    workspace,
    caption,
    title,
    description,
    actions,
    toolbar,
    items = [],
    sections = [],
    children,
    flush = false,
    bare = false,
}) {
    const permissions = usePage().props.auth?.permissions || [];
    const groups = sections.length ? sections : [{ label: null, items }];
    const allowed = (item) => !item.permission
        || permissions.includes(item.permission)
        || item.permissions?.some((permission) => permissions.includes(permission));
    const href = (item) => {
        const permittedRoute = item.routesByPermission?.find((candidate) => permissions.includes(candidate.permission));
        return route(permittedRoute?.route || item.route || item.routeName, item.routeParams || undefined);
    };
    const isActive = (item) => item.patterns?.length
        ? item.patterns.some((pattern) => route().current(pattern))
        : route().current(item.pattern || item.active);

    const visibleGroups = groups
        .map((group) => ({ ...group, items: group.items.filter(allowed) }))
        .filter((group) => group.items.length > 0);

    const flat = visibleGroups.flatMap((group) => group.items);

    return (
        <AuthenticatedLayout title={workspace}>
            <div className="grid gap-5 lg:grid-cols-[11rem_minmax(0,1fr)] lg:gap-7">
                {/* Mobile: one scrolling row of pills, so the rail never eats the screen. */}
                <nav className="sidebar-scroll -mx-1 flex gap-1.5 overflow-x-auto px-1 pb-1 lg:hidden" aria-label={`${workspace} navigation`}>
                    {flat.map((item) => {
                        const Icon = item.icon;
                        const active = isActive(item);

                        return (
                            <Link
                                key={`${item.route || item.routeName}-${item.label}`}
                                href={href(item)}
                                aria-current={active ? 'page' : undefined}
                                className={`flex shrink-0 items-center gap-1.5 rounded-lg px-3 py-2 text-xs font-semibold transition ${
                                    active
                                        ? 'bg-white text-brand-700 shadow-soft ring-1 ring-slate-200'
                                        : 'text-slate-500 hover:bg-white/70 hover:text-slate-900'
                                }`}
                            >
                                {Icon && <Icon className="h-3.5 w-3.5" aria-hidden="true" />}
                                {item.label}
                            </Link>
                        );
                    })}
                </nav>

                <aside className="hidden lg:block">
                    <div className="sticky top-0">
                        <div className="px-2 pb-3">
                            <h2 className="text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-400">{workspace}</h2>
                            {caption && <p className="mt-1 text-[11px] leading-4 text-slate-400">{caption}</p>}
                        </div>

                        <div className="space-y-3">
                            {visibleGroups.map((group, index) => (
                                <div key={group.label || index} className={index > 0 ? 'border-t border-slate-200/70 pt-3' : undefined}>
                                    {group.label && (
                                        <p className="mb-1 px-2 text-[10px] font-medium text-slate-400">
                                            {group.label}
                                        </p>
                                    )}

                                    <nav className="space-y-0.5" aria-label={group.label || `${workspace} navigation`}>
                                        {group.items.map((item) => {
                                            const Icon = item.icon;
                                            const active = isActive(item);

                                            return (
                                                <Link
                                                    key={`${item.route || item.routeName}-${item.label}`}
                                                    href={href(item)}
                                                    aria-current={active ? 'page' : undefined}
                                                    className={`group relative flex h-[30px] items-center gap-2 rounded-md pl-2 pr-1.5 text-[12.5px] tracking-[-0.005em] transition-colors ${
                                                        active
                                                            ? 'bg-brand-500/[0.09] font-semibold text-brand-700 dark:text-brand-400'
                                                            : 'font-medium text-slate-500 hover:bg-slate-500/[0.06] hover:text-slate-900'
                                                    }`}
                                                >
                                                    {active && (
                                                        <span
                                                            className="absolute -left-1.5 top-1/2 h-3 w-0.5 -translate-y-1/2 rounded-full bg-brand-600"
                                                            aria-hidden="true"
                                                        />
                                                    )}

                                                    {Icon && (
                                                        <Icon
                                                            className={`h-3.5 w-3.5 shrink-0 transition-colors ${
                                                                active ? 'text-brand-600 dark:text-brand-400' : 'text-slate-400 group-hover:text-slate-600'
                                                            }`}
                                                            strokeWidth={1.9}
                                                            aria-hidden="true"
                                                        />
                                                    )}

                                                    <span className="min-w-0 truncate">{item.label}</span>
                                                </Link>
                                            );
                                        })}
                                    </nav>
                                </div>
                            ))}
                        </div>
                    </div>
                </aside>

                <div className="min-w-0">
                    {bare ? (
                        <>
                            {(title || actions) && (
                                <div className="mb-5 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                                    <div className="min-w-0">
                                        <h1 className="text-xl font-bold tracking-tight text-slate-900">{title}</h1>
                                        {description && <p className="mt-1 max-w-2xl text-sm leading-6 text-slate-500">{description}</p>}
                                    </div>

                                    {actions && <div className="flex flex-wrap items-center gap-2">{actions}</div>}
                                </div>
                            )}

                            {toolbar && <div className="mb-4">{toolbar}</div>}

                            <PageLoading>{children}</PageLoading>
                        </>
                    ) : (
                    <div className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-soft">
                        {(title || actions) && (
                            <div className="flex flex-col gap-3 border-b border-slate-100 px-4 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-5">
                                <div className="min-w-0">
                                    <h1 className="truncate text-[17px] font-bold tracking-tight text-slate-900">{title}</h1>
                                    {description && <p className="mt-1 max-w-3xl text-sm leading-6 text-slate-500">{description}</p>}
                                </div>

                                {actions && (
                                    <div className="flex w-full flex-wrap items-center gap-2 sm:w-auto sm:shrink-0 [&>*]:w-full sm:[&>*]:w-auto">
                                        {actions}
                                    </div>
                                )}
                            </div>
                        )}

                        {toolbar && (
                            <div className="border-b border-slate-100 px-4 py-3 sm:px-5">{toolbar}</div>
                        )}

                        <div className={flush ? 'min-w-0' : 'min-w-0 p-4 sm:p-5'}>
                            <PageLoading>{children}</PageLoading>
                        </div>
                    </div>
                    )}
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
