import Button from '@/Components/UI/Button';
import Select from '@/Components/UI/Select';
import Input from '@/Components/UI/Input';
import Textarea from '@/Components/UI/Textarea';
import ConnectionsShell from '@/Components/Tenant/Connections/ConnectionsShell';
import IntegrationSelect from '@/Components/Tenant/Connections/IntegrationSelect';
import { VISIBILITY_LABELS } from '@/Components/Tenant/Connections/ConnectionBadges';
import { Head, useForm } from '@inertiajs/react';
import { Check, LockKeyhole, PlugZap, ShieldCheck, Sparkles } from 'lucide-react';

function uniqueValues(values) {
    return [...new Set(values.filter(Boolean))];
}

function fieldDefaults(fields = []) {
    return Object.fromEntries(fields.filter((field) => field.default !== undefined).map((field) => [field.key, field.default]));
}

// One setting or credential field from the server's form schema.
function SchemaField({ field, value, onChange, error }) {
    const common = { value: value ?? '', onChange: (event) => onChange(event.target.value), className: 'mt-2', placeholder: field.placeholder || '' };
    let control;

    if (field.type === 'select') {
        control = <Select {...common}>{field.options.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}</Select>;
    } else if (field.type === 'headers') {
        control = <Textarea {...common} rows={3} placeholder={'X-Account-Id: 1234\nX-Api-Version: 2'} />;
    } else {
        control = <Input {...common} type={field.type === 'password' ? 'password' : field.type === 'number' ? 'number' : field.type === 'url' ? 'url' : 'text'} autoComplete={field.type === 'password' ? 'new-password' : 'off'} required={field.required} />;
    }

    return (
        <label className={field.type === 'headers' || field.type === 'url' ? 'md:col-span-2' : ''}>
            <span className="text-xs font-bold text-slate-700">{field.label} {field.required && <span className="text-rose-500">*</span>}</span>
            {control}
            {field.help && <p className="mt-1.5 text-xs text-slate-500">{field.help}</p>}
            {error && <p className="mt-1.5 text-xs text-rose-600">{error}</p>}
        </label>
    );
}

export default function Create({ integrations, selectedIntegration, connectionTypes, authTypes, environments, formSchema = { configuration: {}, credentials: {}, connectionTypes: {} }, defaultVisibility = 'workspace', visibilityOptions = ['workspace', 'owner_only'] }) {
    // Apps marked "Coming soon" cannot be connected, so never preselect one.
    const initialIntegration = (selectedIntegration?.is_available !== false && selectedIntegration)
        || integrations.find((integration) => integration.is_available !== false)
        || null;
    const form = useForm({
        connection_integration_id: initialIntegration?.id || '',
        name: selectedIntegration && initialIntegration === selectedIntegration ? `${selectedIntegration.name} connection` : '',
        description: '',
        connection_type: formSchema.connectionTypes?.[initialIntegration?.key] || 'application',
        auth_type: initialIntegration?.auth_methods?.[0] || 'none',
        environment: 'sandbox',
        visibility: defaultVisibility,
        provider_account_name: '',
        usage: ['knowledge_base'],
        configuration: { read_only: true, ...fieldDefaults(formSchema.configuration?.[initialIntegration?.key]) },
        credential: {},
    });
    const currentIntegration = integrations.find((integration) => String(integration.id) === String(form.data.connection_integration_id)) || initialIntegration;
    const configurationFields = formSchema.configuration?.[currentIntegration?.key] || [];
    const credentialFields = formSchema.credentials?.[form.data.auth_type] || [];
    const forcedType = formSchema.connectionTypes?.[currentIntegration?.key];
    const setConfiguration = (key, value) => form.setData('configuration', { ...form.data.configuration, [key]: value });
    const setCredential = (key, value) => form.setData('credential', { ...form.data.credential, [key]: value });
    const supportedAuthTypes = currentIntegration?.auth_methods?.length ? currentIntegration.auth_methods : authTypes;
    const oauthPolicy = currentIntegration?.credential_schema?.oauth || null;
    const requiredScopes = uniqueValues((form.data.usage || []).flatMap((usage) => oauthPolicy?.required_scopes_by_usage?.[usage] || []));
    const recommendedScopes = uniqueValues([...(oauthPolicy?.default_scopes || []), ...requiredScopes]);
    const scopeDescriptions = oauthPolicy?.scope_descriptions || {};

    const submit = (event) => {
        event.preventDefault();
        form.post(route('tenant.admin.connections.store'));
    };

    const updateIntegration = (value) => {
        const integration = integrations.find((item) => String(item.id) === String(value));
        form.setData({
            ...form.data,
            connection_integration_id: value,
            auth_type: integration?.auth_methods?.[0] || 'none',
            name: integration ? `${integration.name} connection` : form.data.name,
            connection_type: formSchema.connectionTypes?.[integration?.key] || form.data.connection_type,
            configuration: { read_only: true, ...fieldDefaults(formSchema.configuration?.[integration?.key]) },
            credential: {},
        });
    };

    const updateAuthType = (value) => {
        form.setData({ ...form.data, auth_type: value, credential: {} });
    };

    return (
        <ConnectionsShell title="Add connection" description="Create a secure, workspace-owned connection in a few guided steps.">
            <Head title="Add connection" />
            <form onSubmit={submit} className="grid gap-5 xl:grid-cols-[minmax(0,1fr)_340px]">
                <div className="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-soft">
                    <div className="flex items-center gap-3 border-b border-slate-100 bg-slate-50/70 px-5 py-4 sm:px-6">
                        <span className="flex h-10 w-10 items-center justify-center rounded-xl bg-brand-50 text-brand-700"><PlugZap className="h-5 w-5" /></span>
                        <div><h2 className="text-sm font-bold text-slate-950">Connection details</h2><p className="mt-0.5 text-xs text-slate-500">Choose the app, environment, and account identity.</p></div>
                    </div>
                    <div className="grid gap-5 p-5 md:grid-cols-2 sm:p-6">
                        <div className="md:col-span-2">
                            <label className="text-xs font-bold text-slate-700" id="app-picker-label">App <span className="text-rose-500">*</span></label>
                            <div className="mt-2">
                                <IntegrationSelect integrations={integrations} value={form.data.connection_integration_id} onChange={updateIntegration} aria-labelledby="app-picker-label" />
                            </div>
                            {currentIntegration?.description && <p className="mt-2 text-xs leading-5 text-slate-500">{currentIntegration.description}</p>}
                        </div>
                        <label>
                            <span className="text-xs font-bold text-slate-700">Connection name <span className="text-rose-500">*</span></span>
                            <Input value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} className="mt-2" placeholder="e.g. Support workspace" required />
                            {form.errors.name && <p className="mt-1.5 text-xs text-rose-600">{form.errors.name}</p>}
                        </label>
                        <label>
                            <span className="text-xs font-bold text-slate-700">Connected account</span>
                            <Input value={form.data.provider_account_name} onChange={(event) => form.setData('provider_account_name', event.target.value)} className="mt-2" placeholder="Workspace or account name" />
                        </label>
                        {!forcedType && (
                            <label>
                                <span className="text-xs font-bold text-slate-700">Connection type</span>
                                <Select value={form.data.connection_type} onChange={(event) => form.setData('connection_type', event.target.value)} className="mt-2">{connectionTypes.map((item) => <option key={item} value={item}>{item.replaceAll('_', ' ')}</option>)}</Select>
                            </label>
                        )}
                        <label>
                            <span className="text-xs font-bold text-slate-700">Authentication</span>
                            <Select value={form.data.auth_type} onChange={(event) => updateAuthType(event.target.value)} className="mt-2">{supportedAuthTypes.map((item) => <option key={item} value={item}>{item.replaceAll('_', ' ')}</option>)}</Select>
                            {form.errors.auth_type && <p className="mt-1.5 text-xs text-rose-600">{form.errors.auth_type}</p>}
                        </label>
                        {configurationFields.map((field) => (
                            <SchemaField key={`configuration-${field.key}`} field={field} value={form.data.configuration?.[field.key]} onChange={(value) => setConfiguration(field.key, value)} error={form.errors[`configuration.${field.key}`]} />
                        ))}
                        {credentialFields.map((field) => (
                            <SchemaField key={`credential-${field.key}`} field={field} value={form.data.credential?.[field.key]} onChange={(value) => setCredential(field.key, value)} error={form.errors[`credential.${field.key}`]} />
                        ))}
                        <label>
                            <span className="text-xs font-bold text-slate-700">Environment</span>
                            <Select value={form.data.environment} onChange={(event) => form.setData('environment', event.target.value)} className="mt-2">{environments.map((item) => <option key={item} value={item}>{item}</option>)}</Select>
                        </label>
                        <label>
                            <span className="text-xs font-bold text-slate-700">Who can see it</span>
                            <Select value={form.data.visibility} onChange={(event) => form.setData('visibility', event.target.value)} className="mt-2">{visibilityOptions.map((item) => <option key={item} value={item}>{VISIBILITY_LABELS[item] || item}</option>)}</Select>
                            {form.errors.visibility && <p className="mt-1.5 text-xs text-rose-600">{form.errors.visibility}</p>}
                        </label>
                        <label className="md:col-span-2">
                            <span className="text-xs font-bold text-slate-700">Description <span className="font-normal text-slate-400">(optional)</span></span>
                            <Textarea value={form.data.description} onChange={(event) => form.setData('description', event.target.value)} className="mt-2" rows={3} placeholder="What will this connection be used for?" />
                        </label>
                    </div>
                    <div className="flex items-center justify-between gap-3 border-t border-slate-100 bg-slate-50/60 px-5 py-4 sm:px-6">
                        <div className="hidden items-center gap-2 text-xs text-slate-500 sm:flex"><LockKeyhole className="h-4 w-4 text-brand-600" /> Credentials are encrypted at rest</div>
                        <div className="ml-auto flex gap-2">
                        <Button href={route('tenant.admin.connections.apps.index')} variant="secondary">Browse apps</Button>
                        <Button type="submit" variant="brand" icon={PlugZap} loading={form.processing}>Create connection</Button>
                        </div>
                    </div>
                </div>
                <aside className="space-y-4">
                    <div className="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-soft">
                        <div className="border-b border-slate-100 px-5 py-4"><div className="flex items-center gap-2"><Sparkles className="h-4 w-4 text-brand-600" /><h2 className="text-sm font-bold text-slate-950">Setup journey</h2></div><p className="mt-1 text-xs text-slate-500">You can complete advanced settings after creation.</p></div>
                        <ol className="p-4">
                        {['Choose app and account', 'Authenticate securely', 'Discover available resources', 'Choose usage and sync', 'Review and activate'].map((step, index) => (
                            <li key={step} className="relative flex gap-3 pb-4 last:pb-0">
                                {index < 4 && <span className="absolute left-[13px] top-7 h-[calc(100%-20px)] w-px bg-slate-200" />}
                                <span className={`relative z-10 flex h-7 w-7 shrink-0 items-center justify-center rounded-full text-[11px] font-bold ${index === 0 ? 'bg-brand-600 text-white' : 'bg-slate-100 text-slate-500'}`}>{index === 0 ? <Check className="h-3.5 w-3.5" /> : index + 1}</span>
                                <div className="pt-1"><p className={`text-xs font-semibold ${index === 0 ? 'text-brand-800' : 'text-slate-600'}`}>{step}</p>{index === 0 && <p className="mt-0.5 text-[11px] text-slate-400">You are here</p>}</div>
                            </li>
                        ))}
                        </ol>
                    </div>
                    {form.data.auth_type === 'oauth2' && oauthPolicy ? (
                        <div className="rounded-lg border border-brand-200 bg-brand-50 p-4">
                            <div className="flex items-center gap-2 font-semibold text-brand-900">
                                <ShieldCheck className="h-4 w-4" /> OAuth scopes
                            </div>
                            <ul className="mt-3 space-y-2">
                                {recommendedScopes.map((scope) => (
                                    <li key={scope} className="rounded-md bg-white p-2">
                                        <p className="break-all font-mono text-xs text-slate-800">{scope}</p>
                                        <p className="mt-1 text-xs text-slate-500">{scopeDescriptions[scope] || scope}</p>
                                    </li>
                                ))}
                            </ul>
                            <p className="mt-3 text-xs text-brand-800">After you save, sign in with {currentIntegration?.name} from the connection page to grant these permissions. Changing them later means signing in again.</p>
                        </div>
                    ) : null}
                </aside>
            </form>
        </ConnectionsShell>
    );
}
