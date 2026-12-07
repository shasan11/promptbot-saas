import EngagementShell from '@/Components/Tenant/Engagement/EngagementShell';
import Button from '@/Components/UI/Button';
import FormField from '@/Components/UI/FormField';
import Input from '@/Components/UI/Input';
import Select from '@/Components/UI/Select';
import Switch from '@/Components/UI/Switch';
import Textarea from '@/Components/UI/Textarea';
import { Head, Link, useForm } from '@inertiajs/react';

export default function SurveyEdit({ survey, channels }) {
    const form = useForm({
        name: survey.name,
        question: survey.question,
        resource_type: survey.resource_type,
        scale: Number(survey.scale),
        active: Boolean(survey.active),
        delay_minutes: Number(survey.delay_minutes),
        channel_uuids: survey.channel_uuids?.filter((uuid) => channels.some((channel) => channel.public_uuid === uuid)) ?? null,
    });
    const selected = form.data.channel_uuids ?? channels.map((channel) => channel.public_uuid);

    function toggleChannel(uuid) {
        form.setData('channel_uuids', selected.includes(uuid) ? selected.filter((item) => item !== uuid) : [...selected, uuid]);
    }

    return (
        <EngagementShell active="experience" title="Edit survey" heading="Edit CSAT survey">
            <Head title="Edit CSAT survey" />
            <Link className="mb-4 inline-block text-sm font-semibold text-brand-700" href={route('tenant.admin.experience.index', { tab: 'csat' })}>Back to surveys</Link>
            <form className="max-w-2xl space-y-4 rounded-xl border bg-white p-5" onSubmit={(event) => {
                event.preventDefault();
                form.put(route('tenant.admin.experience.csat.update', survey.public_uuid), { preserveScroll: true });
            }}>
                <FormField label="Survey name" required error={form.errors.name}><Input required value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} /></FormField>
                <FormField label="Question" required error={form.errors.question}><Textarea required rows={3} value={form.data.question} onChange={(event) => form.setData('question', event.target.value)} /></FormField>
                <div className="grid gap-4 sm:grid-cols-3">
                    <FormField label="Send after resolving" error={form.errors.resource_type}><Select value={form.data.resource_type} onChange={(event) => form.setData('resource_type', event.target.value)}><option value="conversation">Conversation</option><option value="ticket">Ticket</option></Select></FormField>
                    <FormField label="Rating scale" error={form.errors.scale}><Select value={form.data.scale} onChange={(event) => form.setData('scale', Number(event.target.value))}>{[3, 5, 10].map((scale) => <option key={scale} value={scale}>{scale} points</option>)}</Select></FormField>
                    <FormField label="Send delay (minutes)" error={form.errors.delay_minutes}><Input type="number" required min={0} max={10080} value={form.data.delay_minutes} onChange={(event) => form.setData('delay_minutes', event.target.value)} /></FormField>
                </div>
                <Switch label="Survey enabled" checked={form.data.active} onChange={(value) => form.setData('active', value)} />
                <fieldset className="space-y-3 rounded-lg border p-4">
                    <legend className="px-1 text-sm font-medium">Delivery channels</legend>
                    <Switch label="All current and future channels" checked={form.data.channel_uuids === null} onChange={(value) => form.setData('channel_uuids', value ? null : selected)} />
                    {form.data.channel_uuids !== null && channels.map((channel) => (
                        <Switch key={channel.public_uuid} label={channel.name} checked={selected.includes(channel.public_uuid)} onChange={() => toggleChannel(channel.public_uuid)} />
                    ))}
                    {Object.entries(form.errors).filter(([key]) => key.startsWith('channel_uuids')).map(([key, error]) => <p key={key} className="text-sm text-red-600">{error}</p>)}
                </fieldset>
                <Button type="submit" variant="brand" loading={form.processing}>Save survey</Button>
            </form>
        </EngagementShell>
    );
}
