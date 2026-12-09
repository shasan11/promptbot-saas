import ModuleActions, { choices } from '@/Components/Tenant/ModuleActions';
import Badge from '@/Components/UI/Badge';
import Button from '@/Components/UI/Button';
import FormField from '@/Components/UI/FormField';
import Input from '@/Components/UI/Input';
import Modal from '@/Components/UI/Modal';
import Select from '@/Components/UI/Select';
import Switch from '@/Components/UI/Switch';
import Textarea from '@/Components/UI/Textarea';
import WorkforceShell, { WORKFORCE_SECTIONS } from '@/Components/Tenant/Workforce/WorkforceShell';
import { isItemActive } from '@/Components/Tenant/Settings/settingsNavigation';
import { Head, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';

function LeaveReview({ record }) {
    const [decision, setDecision] = useState(null);
    const form = useForm({ cancel_overlapping_shifts: false });
    return <>
        <div className="flex flex-wrap gap-2">
            <Button size="sm" variant="secondary" onClick={() => setDecision('approve')}>Approve</Button>
            <Button size="sm" variant="secondary" onClick={() => setDecision('reject')}>Reject</Button>
        </div>
        {decision && <Modal open title={decision === 'approve' ? 'Approve time off' : 'Reject time off'} onClose={() => setDecision(null)} size="sm">
            <p className="text-sm text-slate-600">{record.user_name} requested time off from {record.starts_on} to {record.ends_on}.</p>
            <form className="mt-4 space-y-4" onSubmit={(event) => {
                event.preventDefault();
                form.put(route(`tenant.admin.workforce.time-off.${decision}`, record.public_uuid), { preserveScroll: true, onSuccess: () => setDecision(null) });
            }}>
                {decision === 'approve' && <Switch label="Cancel overlapping shifts" checked={form.data.cancel_overlapping_shifts} onChange={(value) => form.setData('cancel_overlapping_shifts', value)} />}
                {Object.values(form.errors)[0] && <p role="alert" className="text-sm text-rose-700">{Object.values(form.errors)[0]}</p>}
                <Button type="submit" variant="brand" loading={form.processing}>{decision === 'approve' ? 'Approve request' : 'Reject request'}</Button>
            </form>
        </Modal>}
    </>;
}

const SECTIONS = WORKFORCE_SECTIONS.flatMap((group) => group.items);

export default function Index({ shifts, timeOff, users, onlyAssignOnShift }) {
    const page = usePage();
    // The section comes from ?tab=, so each one can be linked to.
    const section = SECTIONS.find((item) => isItemActive(item, page.url, SECTIONS)) || SECTIONS[0];
    const tab = section.tab;
    const canManage = page.props.auth?.permissions?.includes('workforce.manage');
    const browserZone = Intl.DateTimeFormat().resolvedOptions().timeZone;
    const schedule = useForm({ user_id: '', starts_at: '', ends_at: '', timezone: browserZone, notes: '' });
    const leave = useForm({ starts_on: '', ends_on: '', type: 'vacation', reason: '' });
    const copy = useForm({ week_start: '' });
    const routing = useForm({ only_assign_on_shift: onlyAssignOnShift });
    const fields = [
        { name: 'user_id', label: 'Agent', options: choices(users, 'Select agent') },
        { name: 'starts_at', label: 'Starts', type: 'datetime-local', required: true },
        { name: 'ends_at', label: 'Ends', type: 'datetime-local', required: true },
        { name: 'timezone', label: 'Timezone', required: true, hint: 'Use an IANA timezone such as Asia/Dubai.' },
        { name: 'notes', label: 'Notes', type: 'textarea' },
    ];
    const approved = timeOff.filter((record) => record.status === 'approved');
    return <WorkforceShell title={section.label} description={section.description}>
        <Head title={`Workforce · ${section.label}`} />
        {tab === 'schedule' && <>
        {canManage && <section className="mb-5 rounded-lg border bg-white p-4">
            <Switch label="Only assign to agents on shift" checked={routing.data.only_assign_on_shift} disabled={routing.processing} onChange={(value) => {
                routing.setData('only_assign_on_shift', value);
                routing.transform(() => ({ only_assign_on_shift: value })).put(route('tenant.admin.workforce.routing.update'), {
                    preserveScroll: true, onError: () => routing.setData('only_assign_on_shift', onlyAssignOnShift),
                });
            }} />
            {routing.errors.only_assign_on_shift && <p role="alert" className="mt-2 text-sm text-rose-700">{routing.errors.only_assign_on_shift}</p>}
        </section>}
        <div className="max-w-xl">
            {canManage && <form className="space-y-3 rounded-lg border bg-white p-4" onSubmit={(event) => {
                event.preventDefault();
                schedule.post(route('tenant.admin.workforce.shifts.store'), { preserveScroll: true, onSuccess: () => schedule.reset('starts_at', 'ends_at', 'notes') });
            }}>
                <h2 className="font-semibold">Schedule a shift</h2>
                {fields.map(({ name, label, type, options, required, hint }) => <FormField key={name} label={label} required={required} hint={hint} error={schedule.errors[name]}>
                    {options ? <Select value={schedule.data[name]} onChange={(event) => schedule.setData(name, event.target.value)}>
                        {options.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
                    </Select> : type === 'textarea' ? <Textarea rows={2} value={schedule.data[name]} onChange={(event) => schedule.setData(name, event.target.value)} />
                        : <Input type={type ?? 'text'} required={required} value={schedule.data[name]} onChange={(event) => schedule.setData(name, event.target.value)} />}
                </FormField>)}
                <Button type="submit" variant="brand" loading={schedule.processing}>Save shift</Button>
            </form>}
        </div>
        <section className="mt-6 space-y-4">
            <h2 className="font-semibold">Upcoming shifts and time off</h2>
            {canManage && <form className="flex flex-wrap items-end gap-3 rounded-lg border bg-white p-4" onSubmit={(event) => {
                event.preventDefault();
                copy.post(route('tenant.admin.workforce.shifts.copy-week'), { preserveScroll: true });
            }}>
                <FormField label="Week to copy" hint="Choose any day in the week that starts Monday." error={copy.errors.week_start}>
                    <Input type="date" required value={copy.data.week_start} onChange={(event) => copy.setData('week_start', event.target.value)} />
                </FormField>
                <Button type="submit" variant="secondary" loading={copy.processing}>Copy to following week</Button>
            </form>}
            <div className="grid gap-3 lg:grid-cols-2">
                <div className="space-y-2">
                    <h3 className="font-medium">Shifts</h3>
                    {shifts.map((shift) => <article className="rounded-lg border bg-white p-3" key={shift.public_uuid}>
                        <div className="flex flex-wrap items-center justify-between gap-2"><h4 className="font-medium">{shift.user_name}</h4><Badge>{shift.status}</Badge></div>
                        <p className="mt-1 text-sm text-slate-600">{shift.starts_local.replace('T', ' ')} – {shift.ends_local.replace('T', ' ')} · {shift.timezone}</p>
                        {canManage && shift.status === 'scheduled' && <ModuleActions record={shift} label="shift" routeBase="tenant.admin.workforce.shifts"
                            toggle={false} deleteLabel="Cancel" confirmDeleteLabel="Cancel shift" deleteMessage="This shift will be removed from routing coverage."
                            edit={{ initial: { user_id: shift.user_id, starts_at: shift.starts_local, ends_at: shift.ends_local, timezone: shift.timezone, notes: shift.notes ?? '' }, fields }} />}
                    </article>)}
                    {!shifts.length && <p className="text-sm text-slate-600">No shifts scheduled.</p>}
                </div>
                <div className="space-y-2">
                    <h3 className="font-medium">Approved time off</h3>
                    {approved.map((record) => <article className="rounded-lg border bg-white p-3" key={record.public_uuid}>
                        <h4 className="font-medium">{record.user_name}</h4><p className="mt-1 text-sm text-slate-600">{record.starts_on} – {record.ends_on}</p>
                    </article>)}
                    {!approved.length && <p className="text-sm text-slate-600">No approved time off.</p>}
                </div>
            </div>
        </section>
        </>}
        {tab === 'time-off' && <>
        <div className="max-w-xl">
            <form className="space-y-3 rounded-lg border bg-white p-4" onSubmit={(event) => {
                event.preventDefault();
                leave.post(route('tenant.admin.workforce.time-off.store'), { preserveScroll: true, onSuccess: () => leave.reset() });
            }}>
                <h2 className="font-semibold">Request time off</h2>
                <FormField label="From" error={leave.errors.starts_on}><Input type="date" required value={leave.data.starts_on} onChange={(event) => leave.setData('starts_on', event.target.value)} /></FormField>
                <FormField label="Through" error={leave.errors.ends_on}><Input type="date" required value={leave.data.ends_on} onChange={(event) => leave.setData('ends_on', event.target.value)} /></FormField>
                <FormField label="Type" error={leave.errors.type}><Select value={leave.data.type} onChange={(event) => leave.setData('type', event.target.value)}>
                    {['vacation', 'sick', 'personal', 'other'].map((type) => <option key={type}>{type}</option>)}
                </Select></FormField>
                <FormField label="Reason" error={leave.errors.reason}><Textarea rows={2} value={leave.data.reason} onChange={(event) => leave.setData('reason', event.target.value)} /></FormField>
                <Button type="submit" variant="brand" loading={leave.processing}>Submit request</Button>
            </form>
        </div>
        <section className="mt-6 space-y-3">
            <h2 className="font-semibold">Time-off requests</h2>
            {timeOff.map((record) => <article className="flex flex-wrap items-center justify-between gap-3 rounded-lg border bg-white p-3" key={record.public_uuid}>
                <div><h3 className="font-medium">{record.user_name}</h3><p className="text-sm text-slate-600">{record.starts_on} – {record.ends_on}{record.type ? ` · ${record.type}` : ''}</p></div>
                <Badge>{record.status}</Badge>
                {canManage && record.status === 'pending' && <LeaveReview record={record} />}
            </article>)}
            {!timeOff.length && <p className="text-sm text-slate-600">No time-off requests yet.</p>}
        </section>
        </>}
    </WorkforceShell>;
}
