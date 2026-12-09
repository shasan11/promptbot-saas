import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import PageLoading from '@/Components/UI/PageLoading';
import { canSeeItem, isItemActive, itemHref } from '@/Components/Tenant/Settings/settingsNavigation';
import { Link, usePage } from '@inertiajs/react';
import { ArrowLeft, LayoutGrid } from 'lucide-react';
import { useEffect, useRef } from 'react';

/** Sections (and their pages) this user may open. */
export function visibleSections(sections, permissions) {
    return sections
        .map((section) => ({ ...section, items: section.items.filter((item) => canSeeItem(item, permissions)) }))
        .filter((section) => section.items.length > 0);
}

/**
 * One area of the app (Settings, Knowledge, AI replies) as a single page with
 * tabs across the top: an Overview, then one tab per section. When a section
 * holds several pages they appear as a second, lighter row of tabs. There is
 * no side rail and no submenu: the sidebar opens the Overview, and everything
 * else is reached from these tabs.
 *
 * `sections` is the area's map — [{ label, icon, description, items: [...] }]
 * — with items in the shape settingsNavigation understands. `overview` is
 * optional: an area without an overview page opens on its first tab.
 * `hideHeader` is for pages that draw their own header inside the card.
 * `keepParams` names query parameters (search, filters) that tabs carry over
 * when they switch between views of the same list.
 */
export default function TabbedWorkspace({
    workspace,
    overview,
    sections: allSections,
    title,
    description,
    actions,
    toolbar,
    children,
    flush = false,
    bare = false,
    hideHeader = false,
    keepParams = [],
}) {
    const { props, url } = usePage();
    const tabsRef = useRef(null);
    const permissions = props.auth?.permissions || [];
    const sections = visibleSections(allSections, permissions);
    const flat = sections.flatMap((section) => section.items);
    const isActive = (item) => isItemActive(item, url, flat);

    // Switching between views of the list you are on keeps your search and
    // filters; going anywhere else starts clean. The page number never carries.
    const query = new URLSearchParams(url.split('?')[1] || '');
    const hrefFor = (item) => {
        const href = itemHref(item, permissions);
        if (!keepParams.length || !route().current(item.route)) return href;
        const target = new URL(href, window.location.origin);
        keepParams.forEach((key) => {
            const value = query.get(key);
            if (value) target.searchParams.set(key, value);
        });
        return target.toString();
    };

    const onOverview = Boolean(overview && route().current(overview.route));
    const activeSection = onOverview ? null : sections.find((section) => section.items.some(isActive));
    const activeItem = activeSection?.items.find(isActive);
    // A detail page (one user, one document) gets a way back to its list.
    const isDetail = activeItem
        && typeof title === 'string'
        && title !== activeItem.label
        && !route().current(activeItem.route, activeItem.matchParams);

    // On a narrow screen the tab rows scroll sideways; bring the current
    // section and page into view so you can see where you are.
    useEffect(() => {
        tabsRef.current?.querySelectorAll('[aria-current="page"]').forEach((link) => {
            const row = link.closest('nav');
            if (row && row.scrollWidth > row.clientWidth) {
                row.scrollLeft = link.offsetLeft - (row.clientWidth - link.offsetWidth) / 2;
            }
        });
    }, [url]);

    const tabs = [
        overview && canSeeItem(overview, permissions) && {
            key: 'overview', label: 'Overview', icon: LayoutGrid, href: route(overview.route), active: onOverview,
        },
        ...sections.map((section) => ({
            key: section.label,
            label: section.label,
            icon: section.icon,
            href: hrefFor(section.items[0]),
            active: section === activeSection,
        })),
    ].filter(Boolean);

    const header = (title || actions) && (
        <div className="min-w-0">
            {isDetail && (
                <Link
                    href={itemHref(activeItem, permissions)}
                    className="mb-1.5 inline-flex items-center gap-1 text-xs font-semibold text-slate-500 hover:text-slate-900"
                >
                    <ArrowLeft className="h-3.5 w-3.5" aria-hidden="true" />
                    {activeItem.label}
                </Link>
            )}
            <h2 className="text-lg font-bold tracking-tight text-slate-900">{title}</h2>
            {description && <p className="mt-1 max-w-3xl text-sm leading-6 text-slate-500">{description}</p>}
        </div>
    );

    return (
        <AuthenticatedLayout title={workspace}>
            <h1 className="sr-only">{workspace}</h1>

            <div ref={tabsRef}>
                {/* Sections */}
                <nav aria-label={workspace} className="sidebar-scroll -mx-1 mb-4 overflow-x-auto px-1">
                    <div className="flex min-w-max gap-1 border-b border-slate-200">
                        {tabs.map((tab) => {
                            const Icon = tab.icon;

                            return (
                                <Link
                                    key={tab.key}
                                    href={tab.href}
                                    aria-current={tab.active ? 'page' : undefined}
                                    className={`-mb-px flex min-h-[44px] shrink-0 items-center gap-2 border-b-2 px-3 text-[13px] font-semibold transition-colors ${
                                        tab.active
                                            ? 'border-brand-600 text-brand-700 dark:text-brand-400'
                                            : 'border-transparent text-slate-500 hover:border-slate-300 hover:text-slate-900'
                                    }`}
                                >
                                    {Icon && <Icon className={`h-4 w-4 ${tab.active ? 'text-brand-600 dark:text-brand-400' : 'text-slate-400'}`} strokeWidth={2} aria-hidden="true" />}
                                    {tab.label}
                                </Link>
                            );
                        })}
                    </div>
                </nav>

                {/* Pages inside the current section */}
                {activeSection && activeSection.items.length > 1 ? (
                    <nav aria-label={activeSection.label} className="sidebar-scroll -mx-1 mb-6 overflow-x-auto px-1">
                        <div className="inline-flex min-w-max gap-1 rounded-xl border border-slate-200 bg-slate-50 p-1">
                            {activeSection.items.map((item) => {
                                const active = item === activeItem;

                                return (
                                    <Link
                                        key={`${item.label}-${item.tab || ''}`}
                                        href={hrefFor(item)}
                                        aria-current={active ? 'page' : undefined}
                                        className={`flex min-h-[36px] shrink-0 items-center rounded-lg px-3 text-[13px] font-semibold transition ${
                                            active
                                                ? 'bg-white text-slate-900 shadow-soft'
                                                : 'text-slate-500 hover:text-slate-900'
                                        }`}
                                    >
                                        {item.label}
                                    </Link>
                                );
                            })}
                        </div>
                    </nav>
                ) : <div className="mb-2" />}
            </div>

            {bare ? (
                <>
                    {(title || actions) && (
                        <div className="mb-5 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                            {header}
                            {actions && <div className="flex flex-wrap items-center gap-2">{actions}</div>}
                        </div>
                    )}

                    {toolbar && <div className="mb-4">{toolbar}</div>}

                    <PageLoading>{children}</PageLoading>
                </>
            ) : (
                <div className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-soft">
                    {!hideHeader && (title || actions) && (
                        <div className="flex flex-col gap-3 border-b border-slate-100 px-4 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-5">
                            {header}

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
        </AuthenticatedLayout>
    );
}
