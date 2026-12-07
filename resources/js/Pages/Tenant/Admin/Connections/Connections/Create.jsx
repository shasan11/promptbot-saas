import Button from '@/Components/UI/Button';
import Select from '@/Components/UI/Select';
import Input from '@/Components/UI/Input';
import Textarea from '@/Components/UI/Textarea';
import ConnectionsShell from '@/Components/Tenant/Connections/ConnectionsShell';
import IntegrationSelect from '@/Components/Tenant/Connections/IntegrationSelect';
import { VISIBILITY_LABELS } from '@/Components/Tenant/Connections/ConnectionBadges';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Check, KeyRound, LockKeyhole, PlugZap, ShieldCheck, Sparkles } from 'lucide-react';

function uniqueValues(values) {
    return [...new Set(values.filter(Boolean))];
}

export default function Create({ integrations, selectedIntegration, connectionTypes, authTypes, environments, defaultVisibility = 'workspace', visibilityOptions = ['workspace', 'owner_only'] }) {
    const { flash } = usePage().props;
    const form = useForm({
        connection_integration_id: selectedIntegration?.id || integrations[0]?.id || '',
        name: selectedIntegration ? `${selectedIntegration.name} connection` : '',
        description: '',
        connection_type: 'application',
        auth_type: selectedIntegration?.auth_methods?.[0] || integrations[0]?.auth_methods?.[0] || 'none',
        environment: 'sandbox',
        visibility: defaultVisibility,
        provider_account_name: '',
        usage: ['knowledge_base'],
        configuration: { read_only: true },
        credential: {},
    });
    const currentIntegration = integrations.find((integration) => String(integration.id) === String(form.data.connection_integration_id)) || selectedIntegration || integrations[0];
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
        });
    };

    const startOAuth = () => {
        router.post(route('tenant.admin.connections.oauth.start'), {
            connection_integration_id: currentIntegration.id,
            scopes: recommendedScopes,
            redirect_path: '/connections/create',
        }, { preserveScroll: true });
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
                        <label>
                            <span className="text-xs font-bold text-slate-700">Connection type</span>
                            <Select value={form.data.connection_type} onChange={(event) => form.setData('connection_type', event.target.value)} className="mt-2">{connectionTypes.map((item) => <option key={item} value={item}>{item.replaceAll('_', ' ')}</option>)}</Select>
                        </label>
                        <label>
                            <span className="text-xs font-bold text-slate-700">Authentication</span>
                            <Select value={form.data.auth_type} onChange={(event) => form.setData('auth_type', event.target.value)} className="mt-2">{supportedAuthTypes.map((item) => <option key={item} value={item}>{item.replaceAll('_', ' ')}</option>)}</Select>
                        </label>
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
                            <p className="mt-3 text-xs text-brand-800">Changing scopes later requires reauthorization.</p>
                            <button type="button" onClick={startOAuth} className="mt-3 inline-flex h-9 w-full items-center justify-center gap-2 rounded-md bg-brand-600 px-3 text-sm font-semibold text-white hover:bg-brand-700">
                                <KeyRound className="h-4 w-4" /> Prepare OAuth
                            </button>
                        </div>
                    ) : null}
                    {flash?.oauth_authorization ? (
                        <div className="rounded-lg border border-brand-200 bg-brand-50 p-4 text-xs text-brand-900">
                            <p className="font-semibold">OAuth authorization prepared</p>
                            <p className="mt-1">State expires in {flash.oauth_authorization.expires_in_minutes} minutes. Provider redirect wiring can use PKCE method {flash.oauth_authorization.code_challenge_method}.</p>
                        </div>
                    ) : null}
                </aside>
            </form>
        </ConnectionsShell>
    );
}
