import Badge from '@/Components/UI/Badge';
import Button from '@/Components/UI/Button';
import { FieldControl, ImageField } from '@/Components/UI/SettingsFields';
import AdministrationShell from '@/Components/Tenant/Administration/AdministrationShell';
import { Head, useForm } from '@inertiajs/react';

export default function Edit({ group, title, description, fields, canUpdate }) {
    const imageFields = fields.filter((f) => f.type === 'image');
    const initial = Object.fromEntries([
        ...fields.filter((f) => f.type !== 'image').map((f) => [f.key, f.value ?? '']),
        ...imageFields.map((f) => [f.key, null]),
        ...imageFields.map((f) => [`remove_${f.key}`, false]),
    ]);
    const { data, setData, post, transform, processing, errors, recentlySuccessful, isDirty } = useForm(initial);

    const submit = (event) => {
        event.preventDefault();
        if (!canUpdate) return;
        transform((formData) => ({ ...formData, _method: 'put' }));
        post(route('tenant.admin.administration.workspace.update', group), {
            forceFormData: true,
            preserveScroll: true,
            preserveState: false,
        });
    };

    return (
        <AdministrationShell
            title={title}
            description={description}
            actions={(recentlySuccessful || !canUpdate) && (
                <>
                    {recentlySuccessful && <Badge tone="brand">Saved</Badge>}
                    {!canUpdate && <Badge tone="neutral">Read only</Badge>}
                </>
            )}
        >
            <Head title={`Workspace · ${title}`} />

            <form onSubmit={submit}>
                <div className="grid gap-5 md:grid-cols-2">
                    {fields.map((field) => (
                        <label key={field.key} className={field.type === 'textarea' || field.type === 'image' ? 'block md:col-span-2' : 'block'}>
                            <span className="text-xs font-semibold text-slate-700">{field.label}</span>

                            {field.type === 'image' ? (
                                <ImageField
                                    field={field}
                                    file={data[field.key]}
                                    removeChecked={data[`remove_${field.key}`]}
                                    disabled={!canUpdate}
                                    onFile={(file) => { setData(field.key, file); if (file) setData(`remove_${field.key}`, false); }}
                                    onRemoveToggle={(checked) => setData(`remove_${field.key}`, checked)}
                                />
                            ) : (
                                <div className="mt-2"><FieldControl field={field} value={data[field.key]} disabled={!canUpdate} onChange={(value) => setData(field.key, value)} /></div>
                            )}

                            {field.help && <p className="mt-1 text-xs text-slate-500">{field.help}</p>}
                            {errors[field.key] && <p className="mt-1 text-xs font-semibold text-rose-600 dark:text-rose-400">{errors[field.key]}</p>}
                        </label>
                    ))}
                </div>

                {canUpdate && (
                    <div className="mt-6 flex items-center justify-end gap-3 border-t border-slate-100 pt-4">
                        {isDirty && <span className="mr-auto text-xs font-medium text-amber-700 dark:text-amber-300">You have unsaved changes</span>}
                        <Button type="submit" variant="brand" loading={processing} disabled={!isDirty}>Save {title.toLowerCase()}</Button>
                    </div>
                )}
            </form>
        </AdministrationShell>
    );
}
