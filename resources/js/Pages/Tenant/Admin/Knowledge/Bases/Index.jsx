import KnowledgeShell from '@/Components/Knowledge/KnowledgeShell';
import KnowledgeStatusBadge from '@/Components/Knowledge/KnowledgeStatusBadge';
import Pagination from '@/Components/UI/Pagination';
import EmptyState from '@/Components/UI/EmptyState';
import { FilterBar } from '@/Components/UI/FilterBar';
import SearchInput from '@/Components/UI/SearchInput';
import Select from '@/Components/UI/Select';
import { Link, router } from '@inertiajs/react';
import { ArrowUpRight, BookOpen, Library, Plus } from 'lucide-react';
import { useState } from 'react';

export default function KnowledgeBasesIndex({ bases, filters, statuses, languages, can }) {
    const [search, setSearch] = useState(filters.search || '');

    const applyFilter = (changes) => {
        router.get(
            route('tenant.admin.knowledge.bases.index'),
            { ...filters, ...changes },
            { preserveState: true, preserveScroll: true, replace: true }
        );
    };

    return (
        <KnowledgeShell
            title="Knowledge bases"
            description="Each knowledge base is a container of related information, with its own retrieval settings and access rules."
            actions={can?.create && (
                <Link
                    href={route('tenant.admin.knowledge.bases.create')}
                    className="inline-flex items-center gap-1.5 rounded-md bg-brand-600 px-3 py-2 text-sm font-semibold text-white shadow-soft transition-colors hover:bg-brand-700"
                >
                    <Plus className="h-4 w-4" aria-hidden="true" />
                    Create knowledge base
                </Link>
            )}
        >
            <div className="mb-6 rounded-2xl border border-slate-200 bg-gradient-to-br from-white via-white to-brand-50/80 p-5 shadow-soft sm:flex sm:items-center sm:justify-between">
                <div className="flex items-start gap-3">
                    <span className="flex h-11 w-11 items-center justify-center rounded-xl bg-brand-600 text-white shadow-soft"><BookOpen className="h-5 w-5" aria-hidden="true" /></span>
                    <div>
                        <p className="text-base font-bold text-slate-950">Your AI’s source of truth</p>
                        <p className="mt-1 max-w-xl text-sm leading-6 text-slate-500">Create separate knowledge bases for each team, product, customer or use case.</p>
                    </div>
                </div>
                <p className="mt-3 text-sm font-semibold text-slate-600 sm:mt-0"><span className="text-slate-950">{bases.total.toLocaleString()}</span> knowledge base{bases.total === 1 ? '' : 's'}</p>
            </div>

            <FilterBar className="mb-5">
                <form
                    onSubmit={(event) => { event.preventDefault(); applyFilter({ search }); }}
                    className="min-w-[16rem] flex-1"
                >
                    {/* SearchInput hands back the value, not the event. */}
                    <SearchInput
                        value={search}
                        onChange={setSearch}
                        onClear={() => { setSearch(''); applyFilter({ search: '' }); }}
                        placeholder="Search by name, description or tag"
                    />
                </form>

                <div className="w-44">
                    <label htmlFor="kb-status" className="sr-only">Filter by status</label>
                    <Select id="kb-status" value={filters.status || ''} onChange={(event) => applyFilter({ status: event.target.value })}>
                        <option value="">All statuses</option>
                        {statuses.map((status) => <option key={status.value} value={status.value}>{status.label}</option>)}
                    </Select>
                </div>

                <div className="w-44">
                    <label htmlFor="kb-language" className="sr-only">Filter by language</label>
                    <Select id="kb-language" value={filters.language || ''} onChange={(event) => applyFilter({ language: event.target.value })}>
                        <option value="">All languages</option>
                        {Object.entries(languages).map(([code, label]) => <option key={code} value={code}>{label}</option>)}
                    </Select>
                </div>
            </FilterBar>

            {bases.data.length === 0 ? (
                <EmptyState
                    icon={Library}
                    title={filters.search || filters.status ? 'No knowledge bases match those filters' : 'No knowledge bases yet'}
                    description={filters.search || filters.status
                        ? 'Try clearing the filters to see everything you have access to.'
                        : 'Create your first knowledge base to give your AI agents reliable information.'}
                    action={can?.create && !filters.search && !filters.status && (
                        <Link
                            href={route('tenant.admin.knowledge.bases.create')}
                            className="inline-flex items-center gap-1.5 rounded-md bg-brand-600 px-3 py-2 text-sm font-semibold text-white shadow-soft transition-colors hover:bg-brand-700"
                        >
                            <Plus className="h-4 w-4" aria-hidden="true" />
                            Create knowledge base
                        </Link>
                    )}
                />
            ) : (
                <div className="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-soft">
                    <div className="overflow-x-auto">
                        <table className="min-w-[860px] w-full border-collapse text-left">
                            <thead className="border-b border-slate-200 bg-slate-50/80">
                                <tr className="text-[11px] font-bold uppercase tracking-[0.1em] text-slate-500">
                                    <th className="px-5 py-3.5">Knowledge base</th>
                                    <th className="px-4 py-3.5 text-center">Sources</th>
                                    <th className="px-4 py-3.5 text-center">Documents</th>
                                    <th className="px-4 py-3.5 text-center">Chunks</th>
                                    <th className="px-4 py-3.5">Access</th>
                                    <th className="px-4 py-3.5">Status</th>
                                    <th className="px-5 py-3.5 text-right">Updated</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100">
                                {bases.data.map((base) => (
                                    <tr key={base.uuid} className="group transition-colors hover:bg-brand-50/35">
                                        <td className="px-5 py-4">
                                            <Link href={route('tenant.admin.knowledge.bases.show', base.uuid)} className="flex items-center gap-3 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                                                <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-brand-50 text-brand-700 group-hover:bg-brand-100"><Library className="h-4 w-4" aria-hidden="true" /></span>
                                                <span className="min-w-0">
                                                    <span className="flex items-center gap-2 text-sm font-bold text-slate-950 group-hover:text-brand-700">{base.name}<ArrowUpRight className="h-3.5 w-3.5 text-slate-300 opacity-0 transition group-hover:opacity-100" aria-hidden="true" /></span>
                                                    <span className="mt-0.5 block max-w-sm truncate text-xs text-slate-500">{base.description || 'No description yet'}</span>
                                                </span>
                                            </Link>
                                        </td>
                                        <td className="px-4 py-4 text-center text-sm font-semibold text-slate-700">{base.source_count}</td>
                                        <td className="px-4 py-4 text-center text-sm font-semibold text-slate-700">{base.document_count}</td>
                                        <td className="px-4 py-4 text-center text-sm font-semibold text-slate-700">{base.chunk_count.toLocaleString()}</td>
                                        <td className="px-4 py-4 text-sm text-slate-600">{base.visibility === 'workspace' ? 'Workspace' : `${base.access_grants_count} grants`}</td>
                                        <td className="px-4 py-4"><KnowledgeStatusBadge status={base.status} /></td>
                                        <td className="whitespace-nowrap px-5 py-4 text-right text-xs font-medium text-slate-500">{new Date(base.updated_at).toLocaleDateString()}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                    <div className="border-t border-slate-100 px-4 py-1 sm:px-5"><Pagination links={bases.links} /></div>
                </div>
            )}
        </KnowledgeShell>
    );
}
