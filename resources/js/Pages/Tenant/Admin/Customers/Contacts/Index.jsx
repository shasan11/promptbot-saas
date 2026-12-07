import Pagination from '@/Components/UI/Pagination';
import CustomersShell from '@/Components/Tenant/Customers/CustomersShell';
import Avatar from '@/Components/UI/Avatar';
import Badge from '@/Components/UI/Badge';
import Button from '@/Components/UI/Button';
import EmptyState from '@/Components/UI/EmptyState';
import SearchInput from '@/Components/UI/SearchInput';
import Select from '@/Components/UI/Select';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { CheckCircle2, Crown, Download, Plus, SlidersHorizontal, Upload, UserRoundX, UsersRound, X } from 'lucide-react';
import { useState } from 'react';

const tones = { active: 'brand', vip: 'warning', blocked: 'danger', inactive: 'neutral' };

function Metric({ icon: Icon, label, value, tone = 'brand' }) {
    const styles = { brand: 'bg-brand-50 text-brand-700', emerald: 'bg-emerald-50 text-emerald-700', amber: 'bg-amber-50 text-amber-700', slate: 'bg-slate-100 text-slate-600' };
    return <div className="flex min-w-0 items-center gap-3 rounded-xl border border-slate-200 bg-white p-3.5 shadow-soft"><span className={`flex h-9 w-9 shrink-0 items-center justify-center rounded-lg ${styles[tone]}`}><Icon className="h-4 w-4" /></span><div className="min-w-0"><p className="truncate text-[11px] font-semibold text-slate-500">{label}</p><p className="mt-0.5 text-lg font-bold tracking-tight text-slate-950">{Number(value || 0).toLocaleString()}</p></div></div>;
}

export default function Index({ contacts, filters = {}, companies = [], owners = [], tags = [], summary = {}, contactLists = [] }) {
    const permissions = usePage().props.auth?.permissions || [];
    const [search, setSearch] = useState(filters.search || '');
    const [selection, setSelection] = useState([]);
    const [list, setList] = useState('');
    const [busy, setBusy] = useState(false);
    const visibleIds = contacts.data.map((contact) => contact.public_uuid);
    const selected = selection.filter((id) => visibleIds.includes(id));
    const canSelect = contactLists.length > 0 && !filters.archived;
    const activeFilters = ['search', 'status', 'company', 'owner', 'tag'].filter((key) => filters[key]).length;
    const apply = (next = {}) => router.get(route('tenant.admin.customers.contacts.index'), { ...filters, search, ...next }, { preserveState: true, preserveScroll: true, replace: true });
    const clearFilters = () => { setSearch(''); router.get(route('tenant.admin.customers.contacts.index'), {}, { replace: true, preserveScroll: true }); };

    function changeMembership(action) {
        if (action === 'remove_list' && !window.confirm(`Remove ${selected.length} selected contacts from this list?`)) return;
        router.post(route('tenant.admin.customers.contacts.bulk'), { ids: selected, action, value: list }, {
            preserveScroll: true,
            onStart: () => setBusy(true),
            onFinish: () => setBusy(false),
            onSuccess: () => setSelection([]),
        });
    }

    return (
        <CustomersShell title="Contacts" flush>
            <Head title="Contacts" />
            <div className="min-h-0 bg-slate-50/50 p-4 sm:p-5">
                <header className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                    <div><p className="text-xs font-bold uppercase tracking-[0.14em] text-brand-700">Customer directory</p><h1 className="mt-1 text-2xl font-bold tracking-tight text-slate-950">Contacts</h1><p className="mt-1 text-sm text-slate-500">A single, organized view of every customer relationship.</p></div>
                    <div className="flex flex-wrap gap-2">{permissions.includes('customers.export') && <Button href={route('tenant.admin.customers.exports.contacts')} variant="secondary" size="sm" icon={Download}>Export</Button>}{permissions.includes('customers.import') && <Button href={route('tenant.admin.customers.imports.index')} variant="secondary" size="sm" icon={Upload}>Import</Button>}{permissions.includes('customers.create') && <Button href={route('tenant.admin.customers.contacts.create')} variant="brand" size="sm" icon={Plus}>Add contact</Button>}</div>
                </header>

                <section className="mt-5 grid grid-cols-2 gap-3 xl:grid-cols-4" aria-label="Contact summary">
                    <Metric icon={UsersRound} label="All contacts" value={summary.total} />
                    <Metric icon={CheckCircle2} label="Active" value={summary.active} tone="emerald" />
                    <Metric icon={Crown} label="VIP customers" value={summary.vip} tone="amber" />
                    <Metric icon={UserRoundX} label="Unassigned" value={summary.unassigned} tone="slate" />
                </section>

                <section className="mt-4 rounded-xl border border-slate-200 bg-white p-3.5 shadow-soft" aria-label="Contact filters">
                    <div className="grid gap-3 md:grid-cols-2 xl:grid-cols-[minmax(18rem,1.4fr)_repeat(4,minmax(8rem,0.65fr))_auto] xl:items-center">
                        <form onSubmit={(event) => { event.preventDefault(); apply({ search: search.trim() }); }} className="min-w-0 md:col-span-2 xl:col-span-1"><SearchInput value={search} onChange={setSearch} onClear={() => { setSearch(''); apply({ search: '' }); }} placeholder="Search name, email, phone or ID…" className="w-full" /></form>
                        <Select value={filters.status || ''} onChange={(event) => apply({ status: event.target.value })}><option value="">All statuses</option><option value="active">Active</option><option value="vip">VIP</option><option value="inactive">Inactive</option><option value="blocked">Blocked</option></Select>
                        <Select value={filters.company || ''} onChange={(event) => apply({ company: event.target.value })}><option value="">All companies</option>{companies.map((company) => <option key={company.id} value={company.id}>{company.name}</option>)}</Select>
                        <Select value={filters.owner || ''} onChange={(event) => apply({ owner: event.target.value })}><option value="">All owners</option>{owners.map((owner) => <option key={owner.id} value={owner.id}>{owner.name}</option>)}</Select>
                        <Select value={filters.tag || ''} onChange={(event) => apply({ tag: event.target.value })}><option value="">All tags</option>{tags.map((tag) => <option key={tag.id} value={tag.id}>{tag.name}</option>)}</Select>
                        <button type="button" onClick={clearFilters} disabled={!activeFilters} className="inline-flex h-10 items-center justify-center gap-1.5 rounded-lg px-3 text-xs font-semibold text-slate-500 transition hover:bg-slate-100 hover:text-slate-900 disabled:cursor-not-allowed disabled:opacity-40"><X className="h-3.5 w-3.5" />Clear</button>
                    </div>
                </section>

                <section className="mt-4 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-soft">
                    {canSelect && selected.length > 0 && <div className="flex flex-wrap items-center gap-2 border-b px-4 py-3">
                        <span className="text-sm font-medium">{selected.length} selected</span>
                        <Select aria-label="Contact list" className="w-auto" value={list} onChange={(event) => setList(event.target.value)}>
                            <option value="">Choose contact list</option>
                            {contactLists.map((item) => <option key={item.public_uuid} value={item.public_uuid}>{item.name}</option>)}
                        </Select>
                        <Button size="sm" variant="brand" disabled={busy || !contactLists.find((item) => item.public_uuid === list)?.active} onClick={() => changeMembership('add_list')}>Add to list</Button>
                        <Button size="sm" variant="secondary" disabled={busy || !list} onClick={() => changeMembership('remove_list')}>Remove from list</Button>
                    </div>}
                    <div className="flex items-center justify-between gap-3 border-b border-slate-200 px-4 py-3"><div><h2 className="text-sm font-bold text-slate-900">Contact directory</h2><p className="mt-0.5 text-xs text-slate-500">Identity, company, ownership and relationship status</p></div><span className="inline-flex items-center gap-1.5 rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-600"><SlidersHorizontal className="h-3.5 w-3.5" />{contacts.total ?? contacts.data.length}</span></div>
                    {contacts.data.length ? (
                        <div className="overflow-x-auto"><table className="w-full min-w-[920px] table-fixed text-sm">
                            <thead className="border-b border-slate-200 bg-slate-50/80"><tr>{canSelect && <th scope="col" className="w-10 pl-4"><input type="checkbox" aria-label="Select all contacts on this page" checked={selected.length === visibleIds.length} onChange={(event) => setSelection(event.target.checked ? visibleIds : [])} /></th>}{[['Contact', '28%'], ['Company', '18%'], ['Owner', '16%'], ['Tags', '18%'], ['Status', '10%'], ['Activity', '10%']].map(([heading, width]) => <th key={heading} style={{ width }} className={`px-4 py-3 text-[10px] font-bold uppercase tracking-[0.1em] text-slate-400 ${heading === 'Activity' ? 'text-right' : 'text-left'}`}>{heading}</th>)}</tr></thead>
                            <tbody className="divide-y divide-slate-100">{contacts.data.map((contact) => <tr key={contact.public_uuid} className="group transition-colors hover:bg-brand-50/30">
                                {canSelect && <td className="pl-4"><input type="checkbox" aria-label={`Select ${contact.display_name}`} checked={selected.includes(contact.public_uuid)} onChange={(event) => setSelection(event.target.checked ? [...selected, contact.public_uuid] : selected.filter((id) => id !== contact.public_uuid))} /></td>}
                                <td className="px-4 py-3.5"><Link href={route('tenant.admin.customers.contacts.show', contact.public_uuid)} className="flex min-w-0 items-center gap-3"><Avatar name={contact.display_name} size="md" /><span className="min-w-0"><span className="block truncate font-bold text-slate-900 group-hover:text-brand-700">{contact.display_name}</span><span className="mt-0.5 block truncate text-xs text-slate-500">{contact.email || contact.phone || 'No contact point'}</span></span></Link></td>
                                <td className="px-4 py-3.5"><span className="block truncate font-medium text-slate-700">{contact.company?.name || '—'}</span></td>
                                <td className="px-4 py-3.5"><span className={`block truncate ${contact.owner?.name ? 'font-medium text-slate-700' : 'text-slate-400'}`}>{contact.owner?.name || 'Unassigned'}</span></td>
                                <td className="px-4 py-3.5"><div className="flex min-w-0 gap-1 overflow-hidden">{contact.tags.slice(0, 2).map((tag) => <Badge key={tag.public_uuid}>{tag.name}</Badge>)}{contact.tags.length > 2 && <Badge>+{contact.tags.length - 2}</Badge>}{contact.tags.length === 0 && <span className="text-xs text-slate-400">No tags</span>}</div></td>
                                <td className="px-4 py-3.5"><Badge tone={tones[contact.status] || 'neutral'}>{contact.status}</Badge></td>
                                <td className="whitespace-nowrap px-4 py-3.5 text-right text-xs font-medium text-slate-500">{contact.last_contacted_at ? new Date(contact.last_contacted_at).toLocaleDateString([], { month: 'short', day: 'numeric' }) : 'Never'}</td>
                            </tr>)}</tbody>
                        </table></div>
                    ) : <div className="flex min-h-[360px] items-center justify-center p-6"><EmptyState icon={UsersRound} title="No contacts found" description="Create or import contacts, or clear the selected filters." action={permissions.includes('customers.create') && <Button href={route('tenant.admin.customers.contacts.create')} variant="brand" icon={Plus}>Add contact</Button>} /></div>}
                    {contacts.data.length > 0 && <div className="border-t border-slate-200 bg-slate-50/40 px-4 py-3"><Pagination links={contacts.links} /></div>}
                </section>
            </div>
        </CustomersShell>
    );
}
