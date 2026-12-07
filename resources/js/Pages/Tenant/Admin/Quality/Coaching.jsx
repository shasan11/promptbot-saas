import Button from '@/Components/UI/Button';
import FormField from '@/Components/UI/FormField';
import Input from '@/Components/UI/Input';
import Modal from '@/Components/UI/Modal';
import Textarea from '@/Components/UI/Textarea';
import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';

export function StartCoaching({ review }) {
    const [open, setOpen] = useState(false);
    const form = useForm({ title: '', notes: '', scheduled_at: '', action_items: '' });
    const close = () => setOpen(false);
    return <>
        <Button size="sm" variant="secondary" onClick={() => setOpen(true)}>Create coaching session</Button>
        {open && <Modal open title="Create coaching session" description={`Agent ${review.agent_name}`} onClose={close}>
            <form className="space-y-3" onSubmit={(event) => {
                event.preventDefault();
                form.transform((data) => ({
                    ...data,
                    scheduled_at: data.scheduled_at ? new Date(data.scheduled_at).toISOString() : null,
                    action_items: data.action_items.split('\n').map((line) => line.trim()).filter(Boolean),
                })).post(route('tenant.admin.quality.coaching.store', review.public_uuid), {
                    preserveScroll: true, onSuccess: () => { form.reset(); close(); },
                });
            }}>
                <FormField label="Session title" required error={form.errors.title}><Input required value={form.data.title} onChange={(event) => form.setData('title', event.target.value)} /></FormField>
                <FormField label="Scheduled for" error={form.errors.scheduled_at}><Input type="datetime-local" value={form.data.scheduled_at} onChange={(event) => form.setData('scheduled_at', event.target.value)} /></FormField>
                <FormField label="Notes" error={form.errors.notes}><Textarea rows={3} value={form.data.notes} onChange={(event) => form.setData('notes', event.target.value)} /></FormField>
                <FormField label="Action items" required hint="Enter one action item per line." error={form.errors.action_items || Object.entries(form.errors).find(([key]) => key.startsWith('action_items.'))?.[1]}>
                    <Textarea rows={3} required value={form.data.action_items} onChange={(event) => form.setData('action_items', event.target.value)} />
                </FormField>
                <Button type="submit" variant="brand" loading={form.processing}>Create session</Button>
            </form>
        </Modal>}
    </>;
}

export default function Coaching({ sessions, canManage }) {
    return <section className="mt-6 space-y-3">
        <h2 className="font-semibold">Coaching sessions</h2>
        {!sessions.length && <p className="text-sm text-slate-600">No coaching sessions yet.</p>}
        {sessions.map((session) => <article key={session.public_uuid} className="space-y-2 rounded-lg border bg-white p-4">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div><h3 className="font-medium">{session.title}</h3><p className="text-sm text-slate-600">{session.agent_name}{session.scheduled_at ? ` · ${new Date(session.scheduled_at).toLocaleString()}` : ''}</p></div>
                {session.completed_at ? <span className="text-sm font-medium text-emerald-700">Completed</span> : canManage &&
                    <Button size="sm" variant="secondary" onClick={() => router.put(route('tenant.admin.quality.coaching.complete', session.public_uuid), {}, { preserveScroll: true })}>Mark completed</Button>}
            </div>
            {session.notes && <p className="whitespace-pre-wrap text-sm text-slate-600">{session.notes}</p>}
            {!!session.action_items?.length && <ul className="list-disc space-y-1 pl-5 text-sm">{session.action_items.map((item, index) => <li key={index}>{typeof item === 'string' ? item : item.title}</li>)}</ul>}
        </article>)}
    </section>;
}
