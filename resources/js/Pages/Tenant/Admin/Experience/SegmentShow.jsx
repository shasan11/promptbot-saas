import ContactMembershipTable from '@/Components/Tenant/Customers/ContactMembershipTable';
import SegmentRules, { normalizeRules } from '@/Components/Tenant/Customers/SegmentRules';
import EngagementShell from '@/Components/Tenant/Engagement/EngagementShell';
import Button from '@/Components/UI/Button';
import FormField from '@/Components/UI/FormField';
import Input from '@/Components/UI/Input';
import Textarea from '@/Components/UI/Textarea';
import { Head, Link, useForm, usePage } from '@inertiajs/react';

export default function SegmentShow({ segment, contacts, ruleOptions }) {
    const permissions = usePage().props.auth?.permissions ?? [];
    const form = useForm({ name: segment.name, description: segment.description ?? '', conditions: normalizeRules(segment.conditions) });

    return (
        <EngagementShell title={segment.name} heading={segment.name} description={segment.description}>
            <Head title={segment.name} />
            <Link className="mb-4 inline-block text-sm font-semibold text-brand-700" href={route('tenant.admin.experience.index', { tab: 'segments' })}>Back to segments</Link>
            <div className="grid gap-5 xl:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
                <section className="space-y-3">
                    <div className="flex items-center justify-between gap-3">
                        <h2 className="font-semibold">Matching contacts ({contacts.total})</h2>
                        {permissions.includes('customers.export') && <a className="text-sm font-semibold text-brand-700" href={route('tenant.admin.experience.segments.export', segment.public_uuid)}>Export CSV</a>}
                    </div>
                    <ContactMembershipTable contacts={contacts} empty="No contacts match these rules." />
                </section>
                {permissions.includes('experience.manage') && (
                    <form className="space-y-4 rounded-xl border bg-white p-4" onSubmit={(event) => {
                        event.preventDefault();
                        form.put(route('tenant.admin.experience.segments.update', segment.public_uuid), { preserveScroll: true });
                    }}>
                        <FormField label="Segment name" required error={form.errors.name}><Input value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} /></FormField>
                        <FormField label="Description" error={form.errors.description}><Textarea value={form.data.description} onChange={(event) => form.setData('description', event.target.value)} rows={2} /></FormField>
                        <SegmentRules group={form.data.conditions} onChange={(value) => form.setData('conditions', value)} options={ruleOptions} errors={form.errors} />
                        <Button type="submit" variant="brand" loading={form.processing}>Save segment</Button>
                    </form>
                )}
            </div>
        </EngagementShell>
    );
}
