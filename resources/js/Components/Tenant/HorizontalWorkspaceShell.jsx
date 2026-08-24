import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Link, usePage } from '@inertiajs/react';
import PageLoading from '@/Components/UI/PageLoading';

export default function HorizontalWorkspaceShell({ workspace, title, description, actions, items = [], sections = [], children, flush = false }) {
    const permissions = usePage().props.auth?.permissions || [];
    const source = sections.length ? sections.flatMap((section) => section.items) : items;
    const visible = source.filter((item) => !item.permission || permissions.includes(item.permission) || item.permissions?.some((permission) => permissions.includes(permission)));
    const href = (item) => {
        const permittedRoute = item.routesByPermission?.find((candidate) => permissions.includes(candidate.permission));
        return route(permittedRoute?.route || item.route || item.routeName, item.routeParams || undefined);
    };

    return (
        <AuthenticatedLayout title={workspace}>
            <div className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-soft">
                <nav
                    className="flex gap-0.5 overflow-x-auto border-b border-slate-200 px-2 sm:px-3"
                    aria-label={`${workspace} navigation`}
                >
                    {visible.map((item) => {
                        const Icon = item.icon;
                        const active = item.patterns?.length
                            ? item.patterns.some((pattern) => route().current(pattern))
                            : route().current(item.pattern || item.active);

                        return (
                            <Link
                                key={`${item.route || item.routeName}-${item.label}`}
                                href={href(item)}
                                aria-current={active ? 'page' : undefined}
                                className={`relative flex shrink-0 items-center gap-2 px-3 py-3.5 text-[13px] font-semibold transition-colors ${
                                    active ? 'text-brand-700' : 'text-slate-500 hover:text-slate-900'
                                }`}
                            >
                                {Icon && (
                                    <Icon
                                        className={`h-4 w-4 ${active ? 'text-brand-600' : 'text-slate-400'}`}
                                        strokeWidth={2}
                                        aria-hidden="true"
                                    />
                                )}
                                {item.label}

                                <span
                                    className={`absolute inset-x-2 bottom-0 h-0.5 rounded-t-full transition-colors ${
                                        active ? 'bg-brand-600' : 'bg-transparent'
                                    }`}
                                    aria-hidden="true"
                                />
                            </Link>
                        );
                    })}
                </nav>

                {!flush && (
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

                {/* Every screen built on this shell gets a loading state, rather
                    than each one having to remember. Only engages on slow GET
                    navigations — see PageLoading. */}
                <div className={flush ? 'flex min-h-0 flex-1 flex-col' : 'min-w-0 p-4 sm:p-5'}>
                    <PageLoading>{children}</PageLoading>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
