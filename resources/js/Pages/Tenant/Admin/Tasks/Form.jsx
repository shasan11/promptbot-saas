import Button from '@/Components/UI/Button';
import FormField from '@/Components/UI/FormField';
import Input from '@/Components/UI/Input';
import Select from '@/Components/UI/Select';
import Textarea from '@/Components/UI/Textarea';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, useForm } from '@inertiajs/react';
export default function Form({ task, preset, users, parentTasks, tags, relatedOptions }) {
    const edit = !!task,
        form = useForm({
            title: task?.title || '',
            description: task?.description || '',
            status: task?.status || 'todo',
            priority: task?.priority || 'normal',
            assigned_to: task?.assigned_to || '',
            due_at: task?.due_at ? task.due_at.slice(0, 16) : '',
            related_type: task?.related_type || preset.related_type || '',
            related_id: task?.related_id || preset.related_id || '',
            parent_task_id: task?.parent_task_id || '',
            tag_ids: task?.tags?.map((x) => x.id) || [],
        });
    const submit = (e) => {
        e.preventDefault();
        edit
            ? form.put(route('tenant.admin.tasks.update', task.public_uuid))
            : form.post(route('tenant.admin.tasks.store'));
    };
    const options = relatedOptions[form.data.related_type] || [];
    return (
        <AuthenticatedLayout
            title="Tasks"
            heading="{edit?'Edit task':'Create task'}"
            description="Link follow-up work to the customer context that created it."
        >
            <Head title={edit ? 'Edit task' : 'Create task'} />
            <form onSubmit={submit} className="mx-auto max-w-3xl space-y-5">
                <div className="grid gap-5 rounded-lg border bg-white p-5 shadow-soft md:grid-cols-2">
                    <FormField
                        label="Title"
                        required
                        error={form.errors.title}
                        className="md:col-span-2"
                    >
                        <Input
                            value={form.data.title}
                            onChange={(e) => form.setData('title', e.target.value)}
                        />
                    </FormField>
                    <FormField label="Description" className="md:col-span-2">
                        <Textarea
                            rows={6}
                            value={form.data.description}
                            onChange={(e) => form.setData('description', e.target.value)}
                        />
                    </FormField>
                    <FormField label="Status">
                        <Select
                            value={form.data.status}
                            onChange={(e) => form.setData('status', e.target.value)}
                        >
                            {['todo', 'in_progress', 'blocked', 'completed', 'cancelled'].map(
                                (x) => (
                                    <option key={x} value={x}>
                                        {x.replaceAll('_', ' ')}
                                    </option>
                                ),
                            )}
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
                    <FormField label="Assignee">
                        <Select
                            value={form.data.assigned_to}
                            onChange={(e) => form.setData('assigned_to', e.target.value)}
                        >
                            <option value="">Unassigned</option>
                            {users.map((x) => (
                                <option key={x.id} value={x.id}>
                                    {x.name}
                                </option>
                            ))}
                        </Select>
                    </FormField>
                    <FormField label="Due">
                        <Input
                            type="datetime-local"
                            value={form.data.due_at}
                            onChange={(e) => form.setData('due_at', e.target.value)}
                        />
                    </FormField>
                    <FormField label="Parent task">
                        <Select
                            value={form.data.parent_task_id}
                            onChange={(e) => form.setData('parent_task_id', e.target.value)}
                        >
                            <option value="">None</option>
                            {parentTasks
                                .filter((x) => x.id !== task?.id)
                                .map((x) => (
                                    <option key={x.id} value={x.id}>
                                        {x.title}
                                    </option>
                                ))}
                        </Select>
                    </FormField>
                    <FormField label="Related resource type">
                        <Select
                            value={form.data.related_type}
                            onChange={(e) =>
                                form.setData((d) => ({
                                    ...d,
                                    related_type: e.target.value,
                                    related_id: '',
                                }))
                            }
                        >
                            <option value="">None</option>
                            {Object.keys(relatedOptions).map((x) => (
                                <option key={x}>{x}</option>
                            ))}
                        </Select>
                    </FormField>
                    {form.data.related_type && (
                        <FormField label="Related resource" error={form.errors.related_id}>
                            <Select
                                value={form.data.related_id}
                                onChange={(e) => form.setData('related_id', e.target.value)}
                            >
                                <option value="">Select</option>
                                {options.map((x) => (
                                    <option key={x.id} value={x.id}>
                                        {x.label}
                                    </option>
                                ))}
                            </Select>
                        </FormField>
                    )}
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
                </div>
                <div className="flex justify-end gap-2">
                    <Button href={route('tenant.admin.tasks.index')} variant="secondary">
                        Cancel
                    </Button>
                    <Button type="submit" variant="brand" loading={form.processing}>
                        {edit ? 'Save task' : 'Create task'}
                    </Button>
                </div>
            </form>
        </AuthenticatedLayout>
    );
}
