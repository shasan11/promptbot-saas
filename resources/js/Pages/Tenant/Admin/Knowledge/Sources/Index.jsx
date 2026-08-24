import KnowledgeShell from '@/Components/Knowledge/KnowledgeShell';
import KnowledgeStatusBadge from '@/Components/Knowledge/KnowledgeStatusBadge';
import AddKnowledgeDialog from '@/Components/Knowledge/AddKnowledgeDialog';
import SourceTypeBadge from '@/Components/Knowledge/SourceTypeBadge';
import Button from '@/Components/UI/Button';
import Pagination from '@/Components/UI/Pagination';
import EmptyState from '@/Components/UI/EmptyState';
import { FilterBar } from '@/Components/UI/FilterBar';
import SearchInput from '@/Components/UI/SearchInput';
import Select from '@/Components/UI/Select';
import { Link, router } from '@inertiajs/react';
import { Database, FileText, Plus, SlidersHorizontal } from 'lucide-react';
import { useState } from 'react';

export default function SourcesIndex({ sources, filters, bases, types, statuses, can }) {
    const [search, setSearch] = useState(filters.search || '');
    const [addOpen, setAddOpen] = useState(false);
    const [filtersOpen, setFiltersOpen] = useState(Boolean(filters.type || filters.status || filters.knowledge_base));

    const applyFilter = (changes) => router.get(route('tenant.admin.knowledge.sources.index'), { ...filters, ...changes }, {
        preserveState: true, preserveScroll: true, replace: true,
    });

    return (
        <KnowledgeShell
            title="Content library"
            description="Everything your AI can learn from, in one place."
            actions={can?.create && bases.length > 0 && <Button variant="brand" icon={Plus} onClick={() => setAddOpen(true)}>Add knowledge</Button>}
        >
            <div className="mb-5 rounded-2xl border border-slate-200 bg-gradient-to-r from-slate-50 to-brand-50/50 p-4 sm:flex sm:items-center sm:justify-between">
                <div className="flex items-start gap-3">
                    <span className="flex h-10 w-10 items-center justify-center rounded-xl bg-white text-brand-700 shadow-soft"><FileText className="h-5 w-5" aria-hidden="true" /></span>
                    <div>
                        <p className="text-sm font-semibold text-slate-900">{sources.total.toLocaleString()} knowledge source{sources.total === 1 ? '' : 's'}</p>
                        <p className="mt-0.5 text-xs leading-5 text-slate-500">Files, websites, FAQs, articles and direct notes all become searchable here.</p>
                    </div>
                </div>
                <button type="button" onClick={() => setFiltersOpen((value) => !value)} className="mt-3 inline-flex items-center gap-1.5 text-xs font-semibold text-slate-600 hover:text-slate-950 sm:mt-0">
                    <SlidersHorizontal className="h-3.5 w-3.5" aria-hidden="true" />
                    {filtersOpen ? 'Hide filters' : 'Filter library'}
                </button>
            </div>

            <FilterBar className={`mb-4 ${filtersOpen ? '' : 'sm:grid-cols-[minmax(0,1fr)]'}`}>
                <form onSubmit={(e) => { e.preventDefault(); applyFilter({ search }); }} className="min-w-[14rem] flex-1">
                    <SearchInput value={search} onChange={setSearch} onClear={() => { setSearch(''); applyFilter({ search: '' }); }} placeholder="Search sources" />
                </form>
                {filtersOpen && <div className="w-44">
                    <label htmlFor="src-base" className="sr-only">Filter by knowledge base</label>
                    <Select id="src-base" value={filters.knowledge_base || ''} onChange={(e) => applyFilter({ knowledge_base: e.target.value })}>
                        <option value="">All knowledge bases</option>
                        {bases.map((b) => <option key={b.uuid} value={b.uuid}>{b.name}</option>)}
                    </Select>
                </div>}
                {filtersOpen && <div className="w-40">
                    <label htmlFor="src-type" className="sr-only">Filter by type</label>
                    <Select id="src-type" value={filters.type || ''} onChange={(e) => applyFilter({ type: e.target.value })}>
                        <option value="">All types</option>
                        {types.map((t) => <option key={t.value} value={t.value}>{t.label}</option>)}
                    </Select>
                </div>}
                {filtersOpen && <div className="w-40">
                    <label htmlFor="src-status" className="sr-only">Filter by status</label>
                    <Select id="src-status" value={filters.status || ''} onChange={(e) => applyFilter({ status: e.target.value })}>
                        <option value="">All statuses</option>
                        {statuses.map((s) => <option key={s.value} value={s.value}>{s.label}</option>)}
                    </Select>
                </div>}
            </FilterBar>

            {sources.data.length === 0 ? (
                <EmptyState
                    icon={Database}
                    title="No sources found"
                    description="Add a document, website, answer or note and we will prepare it for your AI."
                    action={can?.create && bases.length > 0 && <Button variant="brand" icon={Plus} onClick={() => setAddOpen(true)}>Add knowledge</Button>}
                />
            ) : (
                <>
                    <div className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-soft">
                        <div className="overflow-x-auto">
                            <table className="min-w-full divide-y divide-slate-200 text-sm">
                                <thead className="bg-slate-50">
                                    <tr>
                                        {['Source', 'Type', 'Knowledge base', 'Documents', 'Chunks', 'Status', 'Last synced'].map((h) => (
                                            <th key={h} scope="col" className="px-4 py-3 text-left text-[11px] font-semibold uppercase tracking-[0.08em] text-slate-500">{h}</th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100">
                                    {sources.data.map((source) => (
                                        <tr key={source.uuid} className="hover:bg-slate-50">
                                            <td className="px-4 py-3">
                                                <Link href={route('tenant.admin.knowledge.sources.show', source.uuid)} className="font-medium text-slate-900 hover:text-brand-700">
                                                    {source.name}
                                                </Link>
                                                {source.last_error && <p className="mt-0.5 line-clamp-1 text-xs text-rose-600">{source.last_error}</p>}
                                            </td>
                                            <td className="px-4 py-3"><SourceTypeBadge type={source.source_type} /></td>
                                            <td className="px-4 py-3 text-slate-600">{source.knowledge_base?.name}</td>
                                            <td className="px-4 py-3 text-slate-600">{source.document_count}</td>
                                            <td className="px-4 py-3 text-slate-600">{source.chunk_count}</td>
                                            <td className="px-4 py-3"><KnowledgeStatusBadge status={source.status} /></td>
                                            <td className="px-4 py-3 text-xs text-slate-500">
                                                {source.last_successful_sync_at ? new Date(source.last_successful_sync_at).toLocaleString() : 'Never'}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <ul className="space-y-3 lg:hidden">
                        {sources.data.map((source) => (
                            <li key={source.uuid} className="rounded-xl border border-slate-200 bg-white p-4 shadow-soft">
                                <div className="flex items-start justify-between gap-3">
                                    <div className="min-w-0">
                                        <Link href={route('tenant.admin.knowledge.sources.show', source.uuid)} className="block truncate text-sm font-semibold text-slate-900 hover:text-brand-700">{source.name}</Link>
                                        <p className="mt-1 text-xs text-slate-500">{source.knowledge_base?.name} · {source.document_count} document{source.document_count === 1 ? '' : 's'}</p>
                                    </div>
                                    <KnowledgeStatusBadge status={source.status} />
                                </div>
                                <div className="mt-3"><SourceTypeBadge type={source.source_type} /></div>
                                {source.last_error && <p className="mt-3 text-xs leading-5 text-rose-600">{source.last_error}</p>}
                            </li>
                        ))}
                    </ul>
                    <Pagination links={sources.links} />
                </>
            )}
            <AddKnowledgeDialog open={addOpen} onClose={() => setAddOpen(false)} knowledgeBase={filters.knowledge_base} />
        </KnowledgeShell>
    );
}
