import Button from '@/Components/UI/Button';
import EmptyState from '@/Components/UI/EmptyState';
import { CapabilityList } from '@/Components/Tenant/Connections/ConnectionBadges';
import ConnectionsShell from '@/Components/Tenant/Connections/ConnectionsShell';
import IntegrationIcon from '@/Components/Tenant/Connections/IntegrationIcon';
import Pagination from '@/Components/UI/Pagination';
import SearchInput from '@/Components/UI/SearchInput';
import Select from '@/Components/UI/Select';
import { Head, Link, router } from '@inertiajs/react';
import { ArrowUpRight, CheckCircle2, SearchX, Sparkles } from 'lucide-react';
import { useState } from 'react';

export default function Index({ integrations, categories, filters }) {
    const [search, setSearch] = useState(filters.search || '');
    const [category, setCategory] = useState(filters.category || '');
    const applyFilters = (next = {}) => router.get(route('tenant.admin.connections.apps.index'), { search, category, ...next }, { preserveState: true, preserveScroll: true });
    const hasFilters = Boolean(filters.search || filters.category);

    return (
        <ConnectionsShell title="App catalog" description="Discover trusted integrations and connect the tools your team already relies on.">
            <Head title="App catalog" />

            <form onSubmit={(event) => { event.preventDefault(); applyFilters(); }} className="rounded-lg border border-slate-200 bg-white p-4 shadow-soft">
                <div className="flex flex-col gap-3 lg:flex-row lg:items-center">
                    <SearchInput value={search} onChange={setSearch} onClear={() => { setSearch(''); applyFilters({ search: '' }); }} placeholder="Search apps, providers or capabilities…" className="w-full lg:flex-1" />
                    <Select value={category} onChange={(event) => { setCategory(event.target.value); applyFilters({ category: event.target.value }); }} className="w-full lg:w-56">
                        <option value="">All categories</option>
                        {categories.map((item) => <option key={item} value={item}>{item}</option>)}
                    </Select>
                    <Button type="submit" variant="secondary">Search catalog</Button>
                    {hasFilters && <button type="button" onClick={() => { setSearch(''); setCategory(''); router.get(route('tenant.admin.connections.apps.index')); }} className="px-2 text-xs font-bold text-brand-700">Clear</button>}
                </div>
            </form>

            {integrations.data.length ? (
                <div className="mt-5 grid gap-4 md:grid-cols-2 2xl:grid-cols-3">
                    {integrations.data.map((integration) => {
                        const connected = Number(integration.connections_count || 0) > 0;
                        const comingSoon = integration.is_available === false;
                        return (
                            <Link key={integration.id} href={route('tenant.admin.connections.apps.show', integration.key)} className="group flex min-h-[220px] flex-col rounded-lg border border-slate-200 bg-white p-5 shadow-soft transition-colors hover:border-brand-200 hover:bg-slate-50/30">
                                <div className="flex items-start justify-between gap-3">
                                    <div className="flex items-center gap-3">
                                        <IntegrationIcon integrationKey={integration.key} name={integration.name} />
                                        <div className="min-w-0"><p className="truncate text-[15px] font-bold text-slate-950">{integration.name}</p><p className="mt-0.5 truncate text-xs text-slate-500">{integration.provider} · {integration.category}</p></div>
                                    </div>
                                    {comingSoon ? (
                                        <span className="rounded-full bg-slate-100 px-2 py-1 text-[10px] font-bold text-slate-600">Coming soon</span>
                                    ) : connected ? (
                                        <span className="inline-flex items-center gap-1 rounded-full bg-brand-50 px-2 py-1 text-[10px] font-bold text-brand-700"><CheckCircle2 className="h-3 w-3" /> Connected</span>
                                    ) : (
                                        <ArrowUpRight className="h-4 w-4 text-slate-300 transition group-hover:text-brand-600" />
                                    )}
                                </div>
                                <p className="mt-4 line-clamp-3 text-sm leading-5 text-slate-600">{integration.description}</p>
                                <div className="mt-4"><CapabilityList capabilities={integration.capabilities || []} limit={3} /></div>
                                <div className="mt-auto flex items-center justify-between border-t border-slate-100 pt-4 text-xs">
                                    <span className="font-medium text-slate-500">{integration.auth_methods?.join(' · ') || 'Custom authentication'}</span>
                                    {comingSoon && !connected ? (
                                        <span className="font-semibold text-slate-500">Not available yet</span>
                                    ) : (
                                        <span className="inline-flex items-center gap-1 font-bold text-brand-700">{connected ? 'Manage' : 'Connect'} <ArrowUpRight className="h-3.5 w-3.5" /></span>
                                    )}
                                </div>
                            </Link>
                        );
                    })}
                </div>
            ) : (
                <div className="mt-5 rounded-lg border border-slate-200 bg-white p-5 shadow-soft"><EmptyState icon={hasFilters ? SearchX : Sparkles} title={hasFilters ? 'No apps match your search' : 'The catalog is empty'} description={hasFilters ? 'Try a broader term or clear the selected category.' : 'Published integrations will appear here.'} /></div>
            )}
            <Pagination links={integrations.links} />
        </ConnectionsShell>
    );
}
