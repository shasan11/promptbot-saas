import Button from '@/Components/UI/Button';
import FormField from '@/Components/UI/FormField';
import Input from '@/Components/UI/Input';
import Select from '@/Components/UI/Select';
import Textarea from '@/Components/UI/Textarea';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, useForm } from '@inertiajs/react';
export default function Form({
    ticket,
    preset,
    contacts,
    companies,
    conversations,
    channels,
    teams,
    users,
    statuses,
    categories,
    tags,
    customFields,
    customValues,
}) {
    const edit = !!ticket,
        form = useForm({
            subject: ticket?.subject || '',
            description: ticket?.description || '',
            contact_id: ticket?.contact_id || preset.contact_id || '',
            company_id: ticket?.company_id || '',
            conversation_id: ticket?.conversation_id || preset.conversation_id || '',
            channel_id: ticket?.channel_id || '',
            team_id: ticket?.team_id || '',
            assignee_id: ticket?.assignee_id || '',
            priority: ticket?.priority || 'normal',
            status_id:
                ticket?.status_id || statuses.find((x) => x.is_default)?.id || statuses[0]?.id,
            category_id: ticket?.category_id || '',
            source: ticket?.source || 'manual',
            tag_ids: ticket?.tags?.map((x) => x.id) || [],
            custom_fields: customValues || {},
        });
    const submit = (e) => {
        e.preventDefault();
        edit
            ? form.put(route('tenant.admin.tickets.update', ticket.public_uuid))
            : form.post(route('tenant.admin.tickets.store'));
    };
    return (
        <AuthenticatedLayout
            title="Tickets"
            heading="{edit?`Edit ${ticket.ticket_number}`:'Create ticket'}"
            description="Capture ownership, priority, category, and customer context."
        >
            <Head title={edit ? 'Edit ticket' : 'Create ticket'} />
            <form onSubmit={submit} className="mx-auto max-w-4xl space-y-5">
                <div className="grid gap-5 rounded-lg border bg-white p-5 shadow-soft md:grid-cols-2">
                    <FormField
                        label="Subject"
                        required
                        error={form.errors.subject}
                        className="md:col-span-2"
                    >
                        <Input
                            value={form.data.subject}
                            onChange={(e) => form.setData('subject', e.target.value)}
                        />
                    </FormField>
                    <FormField label="Description" className="md:col-span-2">
                        <Textarea
                            rows={7}
                            value={form.data.description}
                            onChange={(e) => form.setData('description', e.target.value)}
                        />
                    </FormField>
                    <FormField label="Customer" required>
                        <Select
                            value={form.data.contact_id}
                            onChange={(e) => {
                                const id = e.target.value,
                                    c = contacts.find((x) => String(x.id) === id);
                                form.setData((d) => ({
                                    ...d,
                                    contact_id: id,
                                    company_id: c?.company_id || d.company_id,
                                }));
                            }}
                        >
                            <option value="">Select customer</option>
                            {contacts.map((x) => (
                                <option key={x.id} value={x.id}>
                                    {x.display_name} — {x.email || 'no email'}
                                </option>
                            ))}
                        </Select>
                    </FormField>
                    <FormField label="Company">
                        <Select
                            value={form.data.company_id}
                            onChange={(e) => form.setData('company_id', e.target.value)}
                        >
                            <option value="">No company</option>
                            {companies.map((x) => (
                                <option key={x.id} value={x.id}>
                                    {x.name}
                                </option>
                            ))}
                        </Select>
                    </FormField>
                    <FormField label="Status">
                        <Select
                            value={form.data.status_id}
                            onChange={(e) => form.setData('status_id', e.target.value)}
                        >
                            {statuses.map((x) => (
                                <option key={x.id} value={x.id}>
                                    {x.name}
                                </option>
                            ))}
                        </Select>
                    </FormField>
                    <FormField label="Priority">
                        <Select
                            value={form.data.priority}
                            onChange={(e) => form.setData('priority', e.target.value)}
                        >
                            {['low', 'normal', 'high', 'urgent'].map((x) => (
                                <option key={x}>{x}</option>
                            ))}
                        </Select>
                    </FormField>
                    <FormField label="Team">
                        <Select
                            value={form.data.team_id}
                            onChange={(e) => form.setData('team_id', e.target.value)}
                        >
                            <option value="">No team</option>
                            {teams.map((x) => (
                                <option key={x.id} value={x.id}>
                                    {x.name}
                                </option>
                            ))}
                        </Select>
                    </FormField>
                    <FormField label="Assignee">
                        <Select
                            value={form.data.assignee_id}
                            onChange={(e) => form.setData('assignee_id', e.target.value)}
                        >
                            <option value="">Unassigned</option>
                            {users.map((x) => (
                                <option key={x.id} value={x.id}>
                                    {x.name}
                                </option>
                            ))}
                        </Select>
                    </FormField>
                    <FormField label="Category">
                        <Select
                            value={form.data.category_id}
                            onChange={(e) => form.setData('category_id', e.target.value)}
                        >
                            <option value="">Uncategorized</option>
                            {categories.map((x) => (
                                <option key={x.id} value={x.id}>
                                    {x.parent ? `${x.parent.name} / ` : ''}
                                    {x.name}
                                </option>
                            ))}
                        </Select>
                    </FormField>
                    <FormField label="Linked conversation">
                        <Select
                            value={form.data.conversation_id}
                            onChange={(e) => form.setData('conversation_id', e.target.value)}
                        >
                            <option value="">None</option>
                            {conversations.map((x) => (
                                <option key={x.id} value={x.id}>
                                    {x.subject || `Conversation ${x.public_uuid.slice(0, 8)}`}
                                </option>
                            ))}
                        </Select>
                    </FormField>
                    <FormField label="Channel">
                        <Select
                            value={form.data.channel_id}
                            onChange={(e) => form.setData('channel_id', e.target.value)}
                        >
                            <option value="">None</option>
                            {channels.map((x) => (
                                <option key={x.id} value={x.id}>
                                    {x.name}
                                </option>
                            ))}
                        </Select>
                    </FormField>
                    <FormField label="Tags">
                        <div className="flex flex-wrap gap-2">
                            {tags.map((x) => (
                                <label key={x.id} className="rounded border px-2 py-1 text-sm">
                                    <input
                                        type="checkbox"
                                        className="mr-2"
                                        checked={form.data.tag_ids.includes(x.id)}
                                        onChange={(e) =>
                                            form.setData(
                                                'tag_ids',
                                                e.target.checked
                                                    ? [...form.data.tag_ids, x.id]
                                                    : form.data.tag_ids.filter((id) => id !== x.id),
                                            )
                                        }
                                    />
                                    {x.name}
                                </label>
                            ))}
                        </div>
                    </FormField>
                    {customFields.map((f) => (
                        <FormField
                            key={f.public_uuid}
                            label={f.label}
                            error={form.errors[`custom_fields.${f.key}`]}
                        >
                            <Input
                                value={form.data.custom_fields[f.key] ?? ''}
                                onChange={(e) =>
                                    form.setData('custom_fields', {
                                        ...form.data.custom_fields,
                                        [f.key]: e.target.value,
                                    })
                                }
                            />
                        </FormField>
                    ))}
                </div>
                <div className="flex justify-end gap-2">
                    <Button href={route('tenant.admin.tickets.index')} variant="secondary">
                        Cancel
                    </Button>
                    <Button type="submit" variant="brand" loading={form.processing}>
                        {edit ? 'Save ticket' : 'Create ticket'}
                    </Button>
                </div>
            </form>
        </AuthenticatedLayout>
    );
}
