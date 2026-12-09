import { itemHref } from '@/Components/Tenant/Settings/settingsNavigation';
import { visibleSections } from '@/Components/Tenant/TabbedWorkspace';
import { Link, usePage } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';

/**
 * Every section of an area and every page in it, each with a line saying
 * what it is for. Shown on an area's Overview tab, so someone new can find a
 * page without already knowing where it lives.
 */
export default function WorkspaceDirectory({ sections: allSections, heading, className = '' }) {
    const permissions = usePage().props.auth?.permissions || [];
    const sections = visibleSections(allSections, permissions);

    if (!sections.length) return null;

    return (
        <section className={className} aria-label={heading || 'Everything in this area'}>
            {heading && <h3 className="mb-3 text-[15px] font-semibold text-slate-900">{heading}</h3>}

            <div className="grid gap-4 md:grid-cols-2 2xl:grid-cols-3">
                {sections.map((section) => {
                    const Icon = section.icon;
                    const id = `directory-${section.label.replace(/\W+/g, '-').toLowerCase()}`;

                    return (
                        <section
                            key={section.label}
                            aria-labelledby={id}
                            className="flex min-w-0 flex-col rounded-xl border border-slate-200 bg-white shadow-soft"
                        >
                            <div className="flex items-start gap-3 border-b border-slate-100 px-4 py-4">
                                {Icon && (
                                    <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-brand-50 text-brand-700 dark:text-brand-400">
                                        <Icon className="h-[18px] w-[18px]" strokeWidth={2} aria-hidden="true" />
                                    </span>
                                )}
                                <div className="min-w-0">
                                    <h4 id={id} className="text-[15px] font-semibold text-slate-900">{section.label}</h4>
                                    {section.description && <p className="mt-0.5 text-[13px] leading-5 text-slate-500">{section.description}</p>}
                                </div>
                            </div>

                            <ul className="divide-y divide-slate-100 p-1.5">
                                {section.items.map((item) => {
                                    const ItemIcon = item.icon;

                                    return (
                                        <li key={`${item.label}-${item.tab || ''}`}>
                                            <Link
                                                href={itemHref(item, permissions)}
                                                className="group flex min-h-[44px] items-center gap-3 rounded-lg px-2.5 py-2 transition-colors hover:bg-slate-50"
                                            >
                                                {ItemIcon && <ItemIcon className="h-4 w-4 shrink-0 text-slate-400 group-hover:text-brand-600" strokeWidth={2} aria-hidden="true" />}
                                                <span className="min-w-0 flex-1">
                                                    <span className="block text-[13px] font-semibold text-slate-800 group-hover:text-slate-950">{item.label}</span>
                                                    {item.description && <span className="block truncate text-xs text-slate-500">{item.description}</span>}
                                                </span>
                                                <ChevronRight className="h-4 w-4 shrink-0 text-slate-300 group-hover:text-slate-500" aria-hidden="true" />
                                            </Link>
                                        </li>
                                    );
                                })}
                            </ul>
                        </section>
                    );
                })}
            </div>
        </section>
    );
}
