import CustomersShell from '@/Components/Tenant/Customers/CustomersShell';
import Button from '@/Components/UI/Button';
import FormField from '@/Components/UI/FormField';
import Input from '@/Components/UI/Input';
import Select from '@/Components/UI/Select';
import Textarea from '@/Components/UI/Textarea';
import { Head, useForm } from '@inertiajs/react';
import { Building2, Globe2, Mail, Plus, Save, Tags, Trash2, UserRound, UsersRound } from 'lucide-react';

function DynamicField({ field, value, onChange, error }) {
    if (field.field_type === 'textarea') return <Textarea value={value || ''} onChange={(event) => onChange(event.target.value)} error={!!error} />;
    if (field.field_type === 'boolean') return <Select value={value ?? ''} onChange={(event) => onChange(event.target.value === '' ? null : event.target.value === 'true')}><option value="">Not set</option><option value="true">Yes</option><option value="false">No</option></Select>;
    if (field.field_type === 'single_select') return <Select value={value || ''} onChange={(event) => onChange(event.target.value)}><option value="">Select…</option>{(field.options || []).map((option) => <option key={option}>{option}</option>)}</Select>;
    const type = ['date', 'datetime'].includes(field.field_type) ? (field.field_type === 'date' ? 'date' : 'datetime-local') : ['integer', 'decimal', 'currency'].includes(field.field_type) ? 'number' : field.field_type === 'email' ? 'email' : field.field_type === 'url' ? 'url' : 'text';
    return <Input type={type} value={value || ''} onChange={(event) => onChange(event.target.value)} error={!!error} placeholder={field.placeholder || ''} />;
}

function FormSection({ icon: Icon, title, description, children, className = '' }) {
    return (
        <section className={`overflow-hidden rounded-xl border border-slate-200 bg-white shadow-soft ${className}`}>
            <header className="flex items-start gap-3 border-b border-slate-100 px-4 py-3.5">
                <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-brand-50 text-brand-700"><Icon className="h-4 w-4" /></span>
                <div><h2 className="text-sm font-bold text-slate-900">{title}</h2><p className="mt-0.5 text-xs leading-5 text-slate-500">{description}</p></div>
            </header>
            <div className="grid gap-4 p-4 sm:grid-cols-2">{children}</div>
        </section>
    );
}

export default function Form({ contact, companies = [], owners = [], tags = [], customFields = [], customValues = {} }) {
    const editing = Boolean(contact);
    const form = useForm({
        first_name: contact?.first_name || '', last_name: contact?.last_name || '', display_name: contact?.display_name || '',
        email: contact?.email || '', secondary_email: contact?.secondary_email || '', phone: contact?.phone || '', secondary_phone: contact?.secondary_phone || '',
        country: contact?.country || '', timezone: contact?.timezone || '', preferred_language: contact?.preferred_language || '',
        status: contact?.status || 'active', source: contact?.source || 'manual', owner_id: contact?.owner_id || '', company_id: contact?.company_id || '',
        external_id: contact?.external_id || '', tag_ids: contact?.tags?.map((item) => item.id) || [], contact_points: contact?.contact_points || [], custom_fields: customValues,
    });

    const submit = (event) => { event.preventDefault(); editing ? form.put(route('tenant.admin.customers.contacts.update', contact.public_uuid)) : form.post(route('tenant.admin.customers.contacts.store')); };
    const setPoint = (index, key, value) => form.setData('contact_points', form.data.contact_points.map((point, pointIndex) => pointIndex === index ? { ...point, [key]: value } : point));
    const addPoint = () => form.setData('contact_points', [...form.data.contact_points, { type: 'email', label: '', value: '', is_primary: false }]);
    const removePoint = (index) => form.setData('contact_points', form.data.contact_points.filter((_, pointIndex) => pointIndex !== index));

    return (
        <CustomersShell title={editing ? `Edit ${contact.display_name}` : 'Add contact'} description="Maintain clean customer identity and routing data.">
            <Head title={editing ? 'Edit contact' : 'Add contact'} />
            <form onSubmit={submit} className="mx-auto max-w-6xl space-y-4">
                <div className="grid items-start gap-4 xl:grid-cols-2">
                    <FormSection icon={UserRound} title="Identity" description="The customer’s primary identity and lifecycle status.">
                        <FormField label="First name" error={form.errors.first_name}><Input value={form.data.first_name} onChange={(event) => form.setData('first_name', event.target.value)} error={!!form.errors.first_name} /></FormField>
                        <FormField label="Last name" error={form.errors.last_name}><Input value={form.data.last_name} onChange={(event) => form.setData('last_name', event.target.value)} error={!!form.errors.last_name} /></FormField>
                        <FormField label="Display name" error={form.errors.display_name} hint="Generated from the name when left blank."><Input value={form.data.display_name} onChange={(event) => form.setData('display_name', event.target.value)} error={!!form.errors.display_name} /></FormField>
                        <FormField label="Status" error={form.errors.status}><Select value={form.data.status} onChange={(event) => form.setData('status', event.target.value)}><option value="active">Active</option><option value="vip">VIP</option><option value="inactive">Inactive</option><option value="blocked">Blocked</option></Select></FormField>
                    </FormSection>

                    <FormSection icon={Mail} title="Contact methods" description="Where your team can reliably reach this customer.">
                        <FormField label="Primary email" error={form.errors.email}><Input type="email" value={form.data.email} onChange={(event) => form.setData('email', event.target.value)} error={!!form.errors.email} /></FormField>
                        <FormField label="Secondary email" error={form.errors.secondary_email}><Input type="email" value={form.data.secondary_email} onChange={(event) => form.setData('secondary_email', event.target.value)} error={!!form.errors.secondary_email} /></FormField>
                        <FormField label="Primary phone" error={form.errors.phone}><Input value={form.data.phone} onChange={(event) => form.setData('phone', event.target.value)} error={!!form.errors.phone} /></FormField>
                        <FormField label="Secondary phone" error={form.errors.secondary_phone}><Input value={form.data.secondary_phone} onChange={(event) => form.setData('secondary_phone', event.target.value)} error={!!form.errors.secondary_phone} /></FormField>
                    </FormSection>

                    <FormSection icon={Building2} title="Organization and ownership" description="Connect the contact to the right account and teammate.">
                        <FormField label="Company"><Select value={form.data.company_id} onChange={(event) => form.setData('company_id', event.target.value)}><option value="">No company</option>{companies.map((company) => <option key={company.id} value={company.id}>{company.name}</option>)}</Select></FormField>
                        <FormField label="Owner"><Select value={form.data.owner_id} onChange={(event) => form.setData('owner_id', event.target.value)}><option value="">Unassigned</option>{owners.map((owner) => <option key={owner.id} value={owner.id}>{owner.name}</option>)}</Select></FormField>
                        <FormField label="Source" error={form.errors.source}><Input value={form.data.source} onChange={(event) => form.setData('source', event.target.value)} placeholder="manual, import, web chat…" /></FormField>
                        <FormField label="External ID" error={form.errors.external_id}><Input value={form.data.external_id} onChange={(event) => form.setData('external_id', event.target.value)} /></FormField>
                    </FormSection>

                    <FormSection icon={Globe2} title="Locale" description="Regional preferences used for communication and routing.">
                        <FormField label="Country code" hint="ISO two-letter code" error={form.errors.country}><Input maxLength={2} value={form.data.country} onChange={(event) => form.setData('country', event.target.value.toUpperCase())} error={!!form.errors.country} placeholder="US" /></FormField>
                        <FormField label="Timezone" error={form.errors.timezone}><Input value={form.data.timezone} onChange={(event) => form.setData('timezone', event.target.value)} error={!!form.errors.timezone} placeholder="Asia/Dubai" /></FormField>
                        <FormField label="Preferred language" error={form.errors.preferred_language} className="sm:col-span-2"><Input value={form.data.preferred_language} onChange={(event) => form.setData('preferred_language', event.target.value)} placeholder="en" /></FormField>
                    </FormSection>
                </div>

                <FormSection icon={UsersRound} title="Additional contact points" description="Optional channel-specific addresses, numbers, or social identities." className="w-full">
                    <div className="sm:col-span-2">
                        {form.data.contact_points.length ? <div className="space-y-2">{form.data.contact_points.map((point, index) => <div key={index} className="grid gap-2 rounded-lg border border-slate-200 bg-slate-50/50 p-3 md:grid-cols-[9rem_1fr_1.4fr_auto]">
                            <Select value={point.type} onChange={(event) => setPoint(index, 'type', event.target.value)}><option value="email">Email</option><option value="phone">Phone</option><option value="whatsapp">WhatsApp</option><option value="social">Social</option></Select>
                            <Input value={point.label || ''} onChange={(event) => setPoint(index, 'label', event.target.value)} placeholder="Label" />
                            <Input value={point.value || ''} onChange={(event) => setPoint(index, 'value', event.target.value)} placeholder="Address, number or handle" error={!!form.errors[`contact_points.${index}.value`]} />
                            <button type="button" onClick={() => removePoint(index)} className="flex h-10 w-10 items-center justify-center rounded-lg text-slate-400 hover:bg-rose-50 hover:text-rose-600" aria-label="Remove contact point"><Trash2 className="h-4 w-4" /></button>
                        </div>)}</div> : <p className="rounded-lg border border-dashed border-slate-200 p-4 text-center text-xs text-slate-500">No additional contact points.</p>}
                        <Button type="button" variant="secondary" size="sm" icon={Plus} onClick={addPoint} className="mt-3">Add contact point</Button>
                    </div>
                </FormSection>

                <FormSection icon={Tags} title="Tags" description="Use labels to segment, route, and recognize customers." className="w-full">
                    <div className="sm:col-span-2"><div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-4">{tags.map((tag) => <label key={tag.id} className={`flex cursor-pointer items-center gap-2 rounded-lg border px-3 py-2.5 text-sm font-medium transition ${form.data.tag_ids.includes(tag.id) ? 'border-brand-300 bg-brand-50 text-brand-700' : 'border-slate-200 text-slate-600 hover:bg-slate-50'}`}><input type="checkbox" checked={form.data.tag_ids.includes(tag.id)} onChange={(event) => form.setData('tag_ids', event.target.checked ? [...form.data.tag_ids, tag.id] : form.data.tag_ids.filter((id) => id !== tag.id))} className="rounded border-slate-300 text-brand-600 focus:ring-brand-500" />{tag.name}</label>)}</div>{tags.length === 0 && <p className="text-xs text-slate-500">No active tags are configured.</p>}</div>
                </FormSection>

                {customFields.length > 0 && <FormSection icon={Tags} title="Custom fields" description="Workspace-specific customer attributes." className="w-full">{customFields.map((field) => <FormField key={field.public_uuid} label={field.label} error={form.errors[`custom_fields.${field.key}`]} hint={field.help_text}><DynamicField field={field} value={form.data.custom_fields[field.key]} onChange={(value) => form.setData('custom_fields', { ...form.data.custom_fields, [field.key]: value })} error={form.errors[`custom_fields.${field.key}`]} /></FormField>)}</FormSection>}

                <div className="sticky bottom-3 z-10 flex items-center justify-end gap-2 rounded-xl border border-slate-200 bg-white/95 px-4 py-3 shadow-soft-lg backdrop-blur"><Button href={route('tenant.admin.customers.contacts.index')} variant="secondary">Cancel</Button><Button type="submit" variant="brand" icon={Save} loading={form.processing}>{editing ? 'Save changes' : 'Create contact'}</Button></div>
            </form>
        </CustomersShell>
    );
}
