import Button from '@/Components/UI/Button';
import FormField from '@/Components/UI/FormField';
import Input from '@/Components/UI/Input';
import Select from '@/Components/UI/Select';
import { Head, useForm, usePage } from '@inertiajs/react';
export default function SupportForm({ form, fields }) {
    const state = useForm(Object.fromEntries(fields.map((field) => [
        field.key, field.type === 'checkbox' ? false : field.type === 'file' ? null : '',
    ]))),
        flash = usePage().props.flash;
    return (
        <main className="min-h-screen bg-slate-50 px-4 py-12">
            <Head title={form.name} />
            <form
                className="mx-auto max-w-xl space-y-4 rounded-xl border bg-white p-6 shadow-sm"
                onSubmit={(e) => {
                    e.preventDefault();
                    const element = e.currentTarget;
                    state.post(route('tenant.forms.submit', form.slug), {
                        onSuccess: () => {
                            state.reset();
                            element.reset();
                        },
                    });
                }}
            >
                <div>
                    <h1 className="text-2xl font-bold">{form.name}</h1>
                    <p className="mt-1 text-sm text-slate-500">{form.description}</p>
                </div>
                {flash?.status && (
                    <p className="rounded bg-emerald-50 p-3 text-sm text-emerald-700">
                        {flash.status}
                    </p>
                )}
                {fields.map((field) => <FormField key={field.key} label={field.label} required={field.required} hint={field.help_text} error={state.errors[field.key]}>
                    <PublicField field={field} value={state.data[field.key]} onChange={(value) => state.setData(field.key, value)} />
                </FormField>)}
                <Button type="submit" variant="brand" disabled={state.processing}>
                    Submit request
                </Button>
            </form>
        </main>
    );
}

function PublicField({ field, value, onChange, ...controlProps }) {
    const textProps = { ...controlProps, required: field.required, value, onChange: (event) => onChange(event.target.value) };
    if (field.type === 'textarea') return <textarea className="min-h-32 w-full rounded-md border p-3" {...textProps} />;
    if (field.type === 'select') return <Select {...textProps}>
        <option value="">Select an option</option>
        {field.options.map((option) => <option key={option} value={option}>{option}</option>)}
    </Select>;
    if (field.type === 'checkbox') return <input {...controlProps} className="h-4 w-4 rounded" type="checkbox" required={field.required} checked={value} onChange={(event) => onChange(event.target.checked)} />;
    if (field.type === 'file') return <Input {...controlProps} type="file" required={field.required} onChange={(event) => onChange(event.target.files[0] ?? null)} />;
    return <Input type={field.type} {...textProps} />;
}
PublicField.isFormControl = true;
