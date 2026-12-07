import Button from '@/Components/UI/Button';
import FormField from '@/Components/UI/FormField';
import Input from '@/Components/UI/Input';
import Modal from '@/Components/UI/Modal';
import Select from '@/Components/UI/Select';
import Textarea from '@/Components/UI/Textarea';
import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';

const fieldValue = (data, path) => path.split('.').reduce((object, key) => object?.[key], data);

function withValue(data, [key, ...rest], value) {
    return { ...data, [key]: rest.length ? withValue(data?.[key], rest, value) : value };
}

export function ModuleEditor({ title, initial, fields, url, close }) {
    const form = useForm(initial);
    const firstError = Object.values(form.errors)[0];
    return (
        <Modal open title={title} onClose={close} size="lg">
            <form className="space-y-4" onSubmit={(event) => {
                event.preventDefault();
                const payload = { ...form.data };
                form.clearErrors();
                for (const field of fields.filter((item) => item.type === 'json')) {
                    try {
                        payload[field.name] = payload[field.name] ? JSON.parse(payload[field.name]) : null;
                    } catch {
                        form.setError(field.name, 'Enter valid JSON.');
                        return;
                    }
                }
                form.transform(() => payload).put(url, { preserveScroll: true, onSuccess: close });
            }}>
                {firstError && <p role="alert" className="text-sm text-rose-700">{firstError}</p>}
                {fields.filter((field) => field.show?.(form.data) ?? true).map((field) => (
                    <FormField key={field.name} label={field.label} required={field.required} error={form.errors[field.name]} hint={field.hint}>
                        <EditorField field={field} value={fieldValue(form.data, field.name)} data={form.data} onChange={(value) => form.setData(withValue(form.data, field.name.split('.'), value))} />
                    </FormField>
                ))}
                <div className="flex justify-end gap-2">
                    <Button variant="secondary" onClick={close}>Cancel</Button>
                    <Button type="submit" variant="brand" loading={form.processing}>Save changes</Button>
                </div>
            </form>
        </Modal>
    );
}

function EditorField({ field, data, value, onChange, ...props }) {
    const options = typeof field.options === 'function' ? field.options(data) : field.options;
    if (options) {
        return (
            <Select {...props} value={value ?? ''} onChange={(event) => onChange(event.target.value)}>
                {options.map((option) => <option key={option.value ?? option} value={option.value ?? option}>{option.label ?? option}</option>)}
            </Select>
        );
    }
    const common = { ...props, value: value ?? '', required: field.required, onChange: (event) => onChange(event.target.value) };
    if (field.type === 'textarea' || field.type === 'json') return <Textarea rows={field.rows ?? 4} {...common} />;
    return <Input type={field.type ?? 'text'} min={field.min} max={field.max} {...common} />;
}
EditorField.isFormControl = true;

export default function ModuleActions({
    record, routeBase, label, edit, editUrl, toggle = true, destinations, children, onDelete,
    deleteMessage, hasSubmissions = false, deleteLabel = 'Delete', confirmDeleteLabel = 'Delete permanently',
}) {
    const [dialog, setDialog] = useState('');
    const [busy, setBusy] = useState(false);
    const [notice, setNotice] = useState('');
    const [destination, setDestination] = useState('');
    const [permanent, setPermanent] = useState(false);
    const target = (action) => route(`${routeBase}.${action}`, record.public_uuid);
    const close = () => setDialog('');
    const mutate = (method, action, data = {}) => {
        setNotice('');
        router[method](target(action), data, {
            preserveScroll: true,
            onStart: () => setBusy(true),
            onFinish: () => setBusy(false),
            onSuccess: () => {
                if (action === 'destroy') onDelete?.();
                close();
            },
            onError: (errors) => setNotice(Object.values(errors)[0] ?? 'The change could not be saved.'),
        });
    };

    function remove() {
        setNotice('');
        router.delete(target('destroy'), {
            preserveScroll: true,
            data: permanent ? { confirm_submissions: true } : {},
            onStart: () => setBusy(true),
            onFinish: () => setBusy(false),
            onSuccess: () => { close(); onDelete?.(); },
            onError: (errors) => { close(); setNotice(Object.values(errors)[0]); },
        });
    }

    return (
        <div className="mt-3 space-y-2">
            <div className="flex flex-wrap gap-2">
                {editUrl && <Button href={editUrl} size="sm" variant="secondary">Edit</Button>}
                {edit && <Button size="sm" variant="secondary" onClick={() => setDialog('edit')}>Edit</Button>}
                {toggle && <Button size="sm" variant="secondary" disabled={busy} onClick={() => mutate('put', 'toggle', { active: !record.active })}>{record.active ? 'Pause' : 'Resume'}</Button>}
                {destinations?.length > 0 && <Button size="sm" variant="secondary" onClick={() => { setDestination(''); setNotice(''); setDialog('reassign'); }}>Reassign open work</Button>}
                <Button size="sm" variant="ghost" disabled={busy} onClick={() => { setPermanent(false); setNotice(''); setDialog('delete'); }}>{deleteLabel}</Button>
                {children}
            </div>
            {notice && !dialog && <p role="alert" className="text-sm text-rose-700">{notice}</p>}
            {dialog === 'edit' && (typeof edit === 'function'
                ? edit(close, target('update'))
                : <ModuleEditor title={`Edit ${label}`} initial={edit.initial} fields={edit.fields} url={target('update')} close={close} />)}
            {dialog === 'delete' && <Modal open title={`${deleteLabel} ${label}?`} size="sm" onClose={close}
                footer={<><Button variant="secondary" disabled={busy} onClick={close}>Go back</Button><Button variant={hasSubmissions && !permanent ? 'brand' : 'danger'} loading={busy} onClick={remove}>{hasSubmissions && !permanent ? 'Pause form' : confirmDeleteLabel}</Button></>}>
                <p className="text-sm text-slate-600">{deleteMessage ?? `This will remove ${record.name ?? record.title ?? `this ${label}`}.`}</p>
                {hasSubmissions && <label className="mt-4 flex items-center gap-2 text-sm"><input type="checkbox" checked={permanent} onChange={(event) => setPermanent(event.target.checked)} /> Permanently delete the form and its submissions</label>}
            </Modal>}
            {dialog === 'reassign' && <Modal open title="Reassign open work" onClose={close}
                footer={<><Button variant="secondary" disabled={busy} onClick={close}>Cancel</Button><Button variant="brand" loading={busy} disabled={!destination} onClick={() => mutate('put', 'reassign', { destination })}>Reassign</Button></>}>
                <FormField label={`Destination ${label}`} error={notice}>
                    <Select value={destination} onChange={(event) => setDestination(event.target.value)}>
                        <option value="">Choose an active destination</option>
                        {destinations.map((option) => <option key={option.public_uuid} value={option.public_uuid}>{option.name}</option>)}
                    </Select>
                </FormField>
            </Modal>}
        </div>
    );
}

export const choices = (records, blank) => [
    ...(blank ? [{ value: '', label: blank }] : []),
    ...records.map((record) => ({ value: record.id, label: record.name })),
];
