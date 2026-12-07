import ModuleActions from '@/Components/Tenant/ModuleActions';
import Button from '@/Components/UI/Button';
import FormField from '@/Components/UI/FormField';
import Input from '@/Components/UI/Input';
import Modal from '@/Components/UI/Modal';
import Select from '@/Components/UI/Select';
import Switch from '@/Components/UI/Switch';
import Textarea from '@/Components/UI/Textarea';
import { Link, useForm } from '@inertiajs/react';
import { useState } from 'react';

export function SavedReportEditor({ filters, columns, timezone, report, close, url }) {
    const form = useForm({
        name: report?.name ?? '',
        filters: { from: filters.from ?? '', to: filters.to ?? '', rolling: filters.rolling ?? false },
        columns: report?.columns ?? Object.keys(columns),
        schedule: report?.schedule ?? '',
        recipients: report?.recipients?.join('\n') ?? '',
    });
    const setFilter = (key, value) => form.setData('filters', { ...form.data.filters, [key]: value });
    const firstError = Object.values(form.errors)[0];
    return (
        <Modal open title={report ? 'Edit saved report' : 'Save this report view'} onClose={close} size="lg">
            <form className="space-y-4" onSubmit={(event) => {
                event.preventDefault();
                form.transform((data) => ({
                    ...data,
                    recipients: data.recipients.split(/[,;\n]/).map((email) => email.trim()).filter(Boolean),
                }));
                if (report) form.put(url, { preserveScroll: true, onSuccess: close });
                else form.post(route('tenant.admin.reports.saved.store'), { preserveScroll: true, onSuccess: close });
            }}>
                {firstError && <p role="alert" className="text-sm text-rose-700">{firstError}</p>}
                <FormField label="Report name" required error={form.errors.name}><Input required maxLength={255} value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} /></FormField>
                <div className="grid gap-3 sm:grid-cols-2">
                    <FormField label="From" error={form.errors['filters.from']}><Input type="date" required value={form.data.filters.from} onChange={(event) => setFilter('from', event.target.value)} /></FormField>
                    <FormField label="Through" error={form.errors['filters.to']}><Input type="date" required value={form.data.filters.to} onChange={(event) => setFilter('to', event.target.value)} /></FormField>
                </div>
                <Switch label="Roll the date window forward when emailed" checked={form.data.filters.rolling} onChange={(value) => setFilter('rolling', value)} />
                <fieldset className="grid gap-2 rounded-lg border p-3 sm:grid-cols-2">
                    <legend className="px-1 text-sm font-medium">CSV columns</legend>
                    {Object.entries(columns).map(([key, label]) => <label className="flex items-center gap-2 text-sm" key={key}>
                        <input type="checkbox" checked={form.data.columns.includes(key)} onChange={(event) => form.setData('columns', event.target.checked ? [...form.data.columns, key] : form.data.columns.filter((column) => column !== key))} />
                        {label}
                    </label>)}
                </fieldset>
                <FormField label="Email schedule" hint={`Reports are sent at 08:00 in ${timezone}. Weekly reports start on Monday.`} error={form.errors.schedule}>
                    <Select value={form.data.schedule} onChange={(event) => form.setData('schedule', event.target.value)}>
                        <option value="">No scheduled email</option><option value="daily">Daily</option><option value="weekly">Weekly</option>
                    </Select>
                </FormField>
                {form.data.schedule && <FormField label="Recipients" required hint="Enter one email address per line." error={form.errors.recipients}>
                    <Textarea rows={3} required value={form.data.recipients} onChange={(event) => form.setData('recipients', event.target.value)} />
                </FormField>}
                <Button type="submit" variant="brand" loading={form.processing}>Save report</Button>
            </form>
        </Modal>
    );
}

export default function SavedReports({ reports, columns, timezone }) {
    const [show, setShow] = useState(false);
    return <section className="mt-6 rounded-lg border bg-white p-4">
        <div className="flex items-center justify-between gap-3">
            <h2 className="font-semibold">Saved reports</h2>
            {reports.length > 0 && <Button size="sm" variant="secondary" onClick={() => setShow((value) => !value)} aria-expanded={show}>{show ? 'Hide reports' : 'Show reports'}</Button>}
        </div>
        {!reports.length && <p className="mt-2 text-sm text-slate-600">Save a view to reuse its date filters and schedule a CSV email.</p>}
        {show && <div className="mt-4 grid gap-3 md:grid-cols-2">
            {reports.map((report) => <article className="rounded-lg border p-3" key={report.public_uuid}>
                <h3 className="font-medium">{report.name}</h3>
                <p className="mt-1 text-sm text-slate-600">
                    {report.filters?.from} – {report.filters?.to}{report.schedule ? ` · ${report.schedule} email` : ''}
                </p>
                <Link className="mt-2 inline-block text-sm font-semibold text-brand-700" href={route('tenant.admin.reports.index', { from: report.filters?.from, to: report.filters?.to })}>Open view</Link>
                <ModuleActions record={report} label="saved report" routeBase="tenant.admin.reports.saved" toggle={false}
                    edit={(close, url) => <SavedReportEditor report={report} filters={report.filters ?? {}} columns={columns} timezone={timezone} close={close} url={url} />} />
            </article>)}
        </div>}
    </section>;
}
