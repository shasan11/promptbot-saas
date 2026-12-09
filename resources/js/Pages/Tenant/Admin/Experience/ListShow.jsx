import ContactMembershipTable from '@/Components/Tenant/Customers/ContactMembershipTable';
import HelpCenterShell from '@/Components/Tenant/HelpCenter/HelpCenterShell';
import Button from '@/Components/UI/Button';
import FormField from '@/Components/UI/FormField';
import Input from '@/Components/UI/Input';
import Select from '@/Components/UI/Select';
import { Head, Link, useForm, usePage } from '@inertiajs/react';

export default function ListShow({ list, contacts, segments }) {
    const permissions = usePage().props.auth?.permissions ?? [];
    const canManage = list.active && permissions.includes('experience.manage') && permissions.includes('customers.update');
    const importForm = useForm({ file: null });
    const segmentForm = useForm({ segment: '' });

    return (
        <HelpCenterShell title={list.name} heading={list.name} description={list.description}>
            <Head title={list.name} />
            <Link className="mb-4 inline-block text-sm font-semibold text-brand-700" href={route('tenant.admin.experience.index', { tab: 'lists' })}>Back to lists</Link>
            <div className="grid gap-5 xl:grid-cols-[minmax(0,1fr)_320px]">
                <section className="space-y-3">
                    <div className="flex items-center justify-between gap-3">
                        <h2 className="font-semibold">Members ({contacts.total})</h2>
                        {permissions.includes('customers.export') && <a className="text-sm font-semibold text-brand-700" href={route('tenant.admin.experience.lists.export', list.public_uuid)}>Export CSV</a>}
                    </div>
                    <ContactMembershipTable contacts={contacts} empty="This list has no members yet." />
                </section>
                {canManage && <aside className="space-y-4">
                    <form className="space-y-3 rounded-xl border bg-white p-4" onSubmit={(event) => {
                        event.preventDefault();
                        segmentForm.post(route('tenant.admin.experience.lists.segment', list.public_uuid));
                    }}>
                        <FormField label="Add contacts from a segment" error={segmentForm.errors.segment}>
                            <Select required value={segmentForm.data.segment} onChange={(event) => segmentForm.setData('segment', event.target.value)}>
                                <option value="">{segments.length ? 'Select a segment' : 'No active segments'}</option>
                                {segments.map((segment) => <option key={segment.public_uuid} value={segment.public_uuid}>{segment.name}</option>)}
                            </Select>
                        </FormField>
                        <Button type="submit" variant="brand" size="sm" disabled={!segmentForm.data.segment} loading={segmentForm.processing}>Add matching contacts</Button>
                    </form>
                    {permissions.includes('customers.import') && <form className="space-y-3 rounded-xl border bg-white p-4" onSubmit={(event) => {
                        event.preventDefault();
                        importForm.post(route('tenant.admin.experience.lists.import', list.public_uuid), { onSuccess: () => importForm.reset() });
                    }}>
                        <FormField label="Import members from CSV" error={importForm.errors.file}>
                            <Input type="file" required accept=".csv,.txt" onChange={(event) => importForm.setData('file', event.target.files[0] ?? null)} />
                        </FormField>
                        <div className="flex flex-wrap items-center gap-3">
                            <Button type="submit" variant="brand" size="sm" disabled={!importForm.data.file} loading={importForm.processing}>Import CSV</Button>
                            <Link className="text-sm font-semibold text-brand-700" href={route('tenant.admin.customers.imports.index')}>Import history</Link>
                        </div>
                    </form>}
                </aside>}
            </div>
        </HelpCenterShell>
    );
}
