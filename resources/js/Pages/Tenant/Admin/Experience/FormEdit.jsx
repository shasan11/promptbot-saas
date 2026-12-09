import HelpCenterShell from '@/Components/Tenant/HelpCenter/HelpCenterShell';
import Button from '@/Components/UI/Button';
import FormField from '@/Components/UI/FormField';
import Input from '@/Components/UI/Input';
import Select from '@/Components/UI/Select';
import Switch from '@/Components/UI/Switch';
import Textarea from '@/Components/UI/Textarea';
import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowDown, ArrowUp, Plus } from 'lucide-react';

export default function FormEdit({ form, fields, teams, mappings, types }) {
    const state = useForm({
        name: form.name, description: form.description ?? '', active: form.active,
        success_message: form.success_message, default_team_id: form.default_team_id ?? '',
        fields: fields.map((field) => ({ ...field, options: field.options.join('\n') })),
    });
    const initialKeys = new Set(fields.map((field) => field.key));

    function updateField(key, values) {
        state.setData('fields', state.data.fields.map((field) => field.key === key ? { ...field, ...values } : field));
    }

    function moveField(index, offset) {
        const reordered = [...state.data.fields];
        const [field] = reordered.splice(index, 1);
        reordered.splice(index + offset, 0, field);
        state.setData('fields', reordered);
    }

    function removeField(field) {
        if (initialKeys.has(field.key) && !window.confirm(`Remove “${field.label}” from this form when you save?`)) return;
        state.setData('fields', state.data.fields.filter((item) => item.key !== field.key));
    }

    function save(event) {
        event.preventDefault();
        state.transform((data) => ({
            ...data,
            fields: data.fields.map((field) => ({
                ...field, options: field.type === 'select' ? field.options.split('\n').map((option) => option.trim()).filter(Boolean) : [],
            })),
        }));
        state.put(route('tenant.admin.experience.forms.update', form.public_uuid), { preserveScroll: true });
    }

    return (
        <HelpCenterShell title="Edit support form" heading={form.name}>
            <Head title="Edit support form" />
            <Link className="mb-4 inline-block text-sm font-semibold text-brand-700" href={route('tenant.admin.experience.index')}>Back to forms</Link>
            <form onSubmit={save} className="space-y-5">
                <section className="grid gap-4 rounded-xl border bg-white p-5 md:grid-cols-2">
                    <FormField label="Form name" required error={state.errors.name}><Input required value={state.data.name} onChange={(event) => state.setData('name', event.target.value)} /></FormField>
                    <FormField label="Receiving team" error={state.errors.default_team_id}>
                        <Select value={state.data.default_team_id} onChange={(event) => state.setData('default_team_id', event.target.value)}>
                            <option value="">Use ticket routing rules</option>
                            {teams.map((team) => <option key={team.id} value={team.id}>{team.name}</option>)}
                        </Select>
                    </FormField>
                    <FormField label="Description" error={state.errors.description}><Textarea rows={2} value={state.data.description} onChange={(event) => state.setData('description', event.target.value)} /></FormField>
                    <FormField label="Success message" required error={state.errors.success_message}><Textarea required rows={2} value={state.data.success_message} onChange={(event) => state.setData('success_message', event.target.value)} /></FormField>
                    <Switch label="Accept public submissions" checked={state.data.active} onChange={(value) => state.setData('active', value)} />
                </section>
                <section className="space-y-3">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <h2 className="font-semibold">Form fields</h2>
                        <Button variant="secondary" size="sm" icon={Plus} disabled={state.data.fields.length >= 40} onClick={() => {
                            state.setData('fields', [...state.data.fields, {
                                key: `field_${crypto.randomUUID().replaceAll('-', '')}`,
                                label: '', type: 'text', required: false, options: '', help_text: '', mapping: '',
                            }]);
                        }}>Add field</Button>
                    </div>
                    {state.errors.fields && <p className="text-sm text-red-600">{state.errors.fields}</p>}
                    {state.data.fields.map((field, index) => {
                        const error = (key) => state.errors[`fields.${index}.${key}`];
                        const update = (key, value) => updateField(field.key, { [key]: value });
                        const canMap = !['checkbox', 'date', 'file', 'number'].includes(field.type);
                        return (
                            <fieldset key={field.key} className="space-y-3 rounded-xl border bg-white p-4">
                                <legend className="px-1 text-sm font-semibold">{field.label || 'New field'}</legend>
                                <div className="flex flex-wrap justify-end gap-2">
                                    <Button size="sm" variant="secondary" icon={ArrowUp} disabled={index === 0} onClick={() => moveField(index, -1)}>Move up</Button>
                                    <Button size="sm" variant="secondary" icon={ArrowDown} disabled={index === state.data.fields.length - 1} onClick={() => moveField(index, 1)}>Move down</Button>
                                    <Button size="sm" variant="secondary" onClick={() => removeField(field)}>Remove field</Button>
                                </div>
                                <div className="grid gap-3 md:grid-cols-3">
                                    <FormField label="Label" required error={error('label')}><Input required value={field.label} onChange={(event) => update('label', event.target.value)} /></FormField>
                                    <FormField label="Type" error={error('type')}>
                                        <Select value={field.type} onChange={(event) => {
                                            const type = event.target.value;
                                            updateField(field.key, { type, mapping: ['checkbox', 'date', 'file', 'number'].includes(type) ? '' : field.mapping });
                                        }}>
                                            {[...types, ...(field.type === 'number' ? ['number'] : [])].map((type) => <option key={type} value={type}>{type[0].toUpperCase() + type.slice(1)}</option>)}
                                        </Select>
                                    </FormField>
                                    <FormField label="Map to" error={error('mapping')}>
                                        <Select disabled={!canMap} value={field.mapping ?? ''} onChange={(event) => update('mapping', event.target.value)}>
                                            <option value="">Submission only</option>
                                            {Object.entries(mappings).map(([value, label]) => <option key={value} value={value}>{label}</option>)}
                                        </Select>
                                    </FormField>
                                    <FormField label="Help text" className="md:col-span-2" error={error('help_text')}><Input value={field.help_text ?? ''} onChange={(event) => update('help_text', event.target.value)} /></FormField>
                                    <Switch label="Required" checked={field.required} onChange={(value) => update('required', value)} />
                                    {field.type === 'select' && <FormField label="Options" hint="Enter one option per line." className="md:col-span-3" required error={error('options') || Object.entries(state.errors).find(([key]) => key.startsWith(`fields.${index}.options.`))?.[1]}>
                                        <Textarea required rows={3} value={field.options} onChange={(event) => update('options', event.target.value)} />
                                    </FormField>}
                                </div>
                            </fieldset>
                        );
                    })}
                </section>
                <Button type="submit" variant="brand" loading={state.processing}>Save form</Button>
            </form>
        </HelpCenterShell>
    );
}
