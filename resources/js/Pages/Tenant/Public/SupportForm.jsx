import Button from '@/Components/UI/Button';
import FormField from '@/Components/UI/FormField';
import Input from '@/Components/UI/Input';
import { Head, useForm, usePage } from '@inertiajs/react';
export default function SupportForm({ form, fields }) {
    const state = useForm(Object.fromEntries(fields.map((x) => [x.key, '']))),
        flash = usePage().props.flash;
    return (
        <main className="min-h-screen bg-slate-50 px-4 py-12">
            <Head title={form.name} />
            <form
                className="mx-auto max-w-xl space-y-4 rounded-xl border bg-white p-6 shadow-sm"
                onSubmit={(e) => {
                    e.preventDefault();
                    state.post(route('tenant.forms.submit', form.slug));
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
                {fields.map((x) => (
                    <FormField key={x.key} label={x.label} error={state.errors[x.key]}>
                        {x.type === 'textarea' ? (
                            <textarea
                                className="min-h-32 w-full rounded-md border p-3"
                                required={x.required}
                                value={state.data[x.key]}
                                onChange={(e) => state.setData(x.key, e.target.value)}
                            />
                        ) : (
                            <Input
                                type={x.type}
                                required={x.required}
                                value={state.data[x.key]}
                                onChange={(e) => state.setData(x.key, e.target.value)}
                            />
                        )}
                    </FormField>
                ))}
                <Button type="submit" variant="brand" disabled={state.processing}>
                    Submit request
                </Button>
            </form>
        </main>
    );
}
