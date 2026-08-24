import Badge from '@/Components/UI/Badge';
import Button from '@/Components/UI/Button';
import { FieldControl, ImageField } from '@/Components/UI/SettingsFields';
import AdministrationShell from '@/Components/Tenant/Administration/AdministrationShell';
import { Head, Link, useForm } from '@inertiajs/react';

export default function Edit({ group, groups, title, description, fields, canUpdate }) {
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
            title="Workspace settings"
            description="How this workspace introduces itself: identity, branding and localisation."
            toolbar={(
                <div className="sidebar-scroll -mx-1 overflow-x-auto px-1">
                    <div className="inline-flex gap-1 rounded-xl border border-slate-200 bg-slate-50 p-1">
                        {groups.map((item) => (
                            <Link
                                key={item.key}
                                href={route('tenant.admin.administration.workspace.edit', item.key)}
                                aria-current={item.key === group ? 'page' : undefined}
                                className={`whitespace-nowrap rounded-lg px-3 py-1.5 text-[13px] font-semibold transition ${
                                    item.key === group
                                        ? 'bg-white text-slate-900 shadow-soft'
                                        : 'text-slate-500 hover:text-slate-800'
                                }`}
                            >
                                {item.title}
                            </Link>
                        ))}
                    </div>
                </div>
            )}
        >
            <Head title={`Workspace · ${title}`} />

            <form onSubmit={submit}>
                <div className="mb-5 flex flex-wrap items-start justify-between gap-3 border-b border-slate-100 pb-4">
                    <div>
                        <h2 className="text-sm font-semibold text-slate-900">{title}</h2>
                        <p className="mt-1 max-w-2xl text-xs leading-5 text-slate-500">{description}</p>
                    </div>
                    {recentlySuccessful && <Badge tone="brand">Saved</Badge>}
                    {!canUpdate && <Badge tone="neutral">Read only</Badge>}
                </div>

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
