import { useState } from 'react';
import Button from '@/Components/UI/Button';
import { SectionCard } from '@/Components/UI/Card';
import { CapabilityList, HealthBadge, StatusBadge, VISIBILITY_LABELS } from '@/Components/Tenant/Connections/ConnectionBadges';
import ConnectionsShell from '@/Components/Tenant/Connections/ConnectionsShell';
import useConnectionPermissions from '@/Hooks/useConnectionPermissions';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Activity, KeyRound, Play, PlugZap, RotateCcw, SearchCheck, Trash2 } from 'lucide-react';

const OAUTH_FAILURES = {
    denied: 'Sign-in was cancelled, so nothing was connected.',
    expired: 'The sign-in link expired. Start again.',
    exchange: 'The provider did not accept the sign-in. The details are below.',
    provider: 'The provider returned an error. The details are below.',
};

function OAuthResult({ errors }) {
    const params = typeof window === 'undefined' ? new URLSearchParams() : new URLSearchParams(window.location.search);
    const result = params.get('oauth');

    if (errors?.connection_id) {
        return <div className="mb-5 rounded-md border border-rose-200 bg-rose-50 p-3 text-sm text-rose-800">{errors.connection_id}</div>;
    }

    if (result === 'connected') {
        return <div className="mb-5 rounded-md border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800">Account connected.</div>;
    }

    if (result === 'failed') {
        return <div className="mb-5 rounded-md border border-rose-200 bg-rose-50 p-3 text-sm text-rose-800">{OAUTH_FAILURES[params.get('reason')] || OAUTH_FAILURES.provider}</div>;
    }

    return null;
}

const USAGES = [
    ['knowledge_base', 'Knowledge base'],
    ['ai_agent_tool', 'AI agent tool'],
    ['workflow_automation', 'Workflows'],
    ['search', 'Search'],
    ['analytics', 'Analytics'],
];

// A discovered resource, with a small form to start syncing it.
function ResourceRow({ resource, inUse, canCreate, knowledgeBases, syncSchedules }) {
    const [open, setOpen] = useState(false);
    const form = useForm({ name: resource.name, usage: ['knowledge_base'], sync_schedule: 'daily', knowledge_base_id: knowledgeBases[0]?.id || '' });
    const toggleUsage = (key) => form.setData('usage', form.data.usage.includes(key) ? form.data.usage.filter((item) => item !== key) : [...form.data.usage, key]);
    const submit = (event) => {
        event.preventDefault();
        form.post(route('tenant.admin.connections.resources.data-sources.store', resource.id), { preserveScroll: true, onSuccess: () => setOpen(false) });
    };

    return (
        <li className="py-3">
            <div className="flex items-center justify-between gap-3">
                <div className="min-w-0">
                    <span className="font-medium text-slate-800">{resource.name}</span>
                    <span className="ml-2 text-xs text-slate-500">{resource.resource_type} · {resource.path}</span>
                </div>
                {inUse
                    ? <span className="shrink-0 text-xs text-emerald-700">In use</span>
                    : canCreate && <Button size="sm" variant="secondary" onClick={() => setOpen(!open)}>{open ? 'Cancel' : 'Use as data source'}</Button>}
            </div>
            {open && (
                <form onSubmit={submit} className="mt-3 space-y-3 rounded-md border border-slate-200 bg-slate-50 p-3">
                    <label className="block text-xs font-semibold text-slate-600">Name
                        <input className="mt-1 block w-full rounded-md border-slate-300 text-sm" value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} />
                    </label>
                    <div className="flex flex-wrap gap-3 text-xs text-slate-700">
                        {USAGES.map(([key, label]) => (
                            <label key={key} className="inline-flex items-center gap-1.5">
                                <input type="checkbox" className="rounded border-slate-300" checked={form.data.usage.includes(key)} onChange={() => toggleUsage(key)} /> {label}
                            </label>
                        ))}
                    </div>
                    {form.errors.usage && <p className="text-xs text-rose-600">{form.errors.usage}</p>}
                    <div className="grid gap-3 sm:grid-cols-2">
                        <label className="block text-xs font-semibold text-slate-600">Sync
                            <select className="mt-1 block w-full rounded-md border-slate-300 text-sm" value={form.data.sync_schedule} onChange={(event) => form.setData('sync_schedule', event.target.value)}>
                                {syncSchedules.map((item) => <option key={item} value={item}>{item.replaceAll('_', ' ')}</option>)}
                            </select>
                        </label>
                        {form.data.usage.includes('knowledge_base') && (
                            <label className="block text-xs font-semibold text-slate-600">Knowledge base
                                <select className="mt-1 block w-full rounded-md border-slate-300 text-sm" value={form.data.knowledge_base_id} onChange={(event) => form.setData('knowledge_base_id', event.target.value)}>
                                    <option value="">Choose…</option>
                                    {knowledgeBases.map((base) => <option key={base.id} value={base.id}>{base.name}</option>)}
                                </select>
                                {form.errors.knowledge_base_id && <span className="mt-1 block text-rose-600">{form.errors.knowledge_base_id}</span>}
                            </label>
                        )}
                    </div>
                    <Button type="submit" size="sm" variant="brand" loading={form.processing}>Create data source</Button>
                </form>
            )}
        </li>
    );
}

export default function Show({ connection, deleteImpact, knowledgeBases = [], syncSchedules = ['manual'] }) {
    const { can } = useConnectionPermissions();
    const { errors } = usePage().props;
    const usesOAuth = connection.auth_type === 'oauth2';
    const oauthConnected = usesOAuth && connection.credential_status === 'active' && connection.status !== 'authentication_required';
    const signIn = () => router.post(route('tenant.admin.connections.oauth.start'), { connection_id: connection.id }, { preserveScroll: true });
    const deleteForm = useForm({
        confirmation: '',
        reason: '',
    });
    const impactItems = [
        ['AI agents', deleteImpact.ai_agents],
        ['Workflows', deleteImpact.workflows],
        ['Data sources', deleteImpact.data_sources],
        ['Scheduled syncs', deleteImpact.scheduled_syncs],
        ['Running/queued syncs', deleteImpact.running_or_queued_syncs],
        ['Webhook endpoints', deleteImpact.webhook_endpoints],
        ['Active credentials', deleteImpact.active_credentials],
        ['Actions', deleteImpact.actions],
        ['Triggers', deleteImpact.triggers],
    ];
    const deleteReady = deleteForm.data.confirmation === connection.name;

    const destroy = (event) => {
        event.preventDefault();
        deleteForm.delete(route('tenant.admin.connections.destroy', connection.id), {
            preserveScroll: true,
        });
    };

    return (
        <ConnectionsShell
            title={connection.name}
            description={`${connection.integration?.name || 'Custom'} · ${connection.provider_account_name || 'No provider account recorded'}`}
            actions={(
                <>
                    {usesOAuth && can('connections.update') && <Button variant={oauthConnected ? 'secondary' : 'brand'} icon={KeyRound} onClick={signIn}>{oauthConnected ? 'Reconnect account' : `Sign in with ${connection.integration?.name || 'provider'}`}</Button>}
                    {can('connections.update') && <Button href={route('tenant.admin.connections.edit', connection.id)} variant="secondary">Edit</Button>}
                    {can('connections.test') && <Button variant="secondary" icon={SearchCheck} onClick={() => router.post(route('tenant.admin.connections.test', connection.id), {}, { preserveScroll: true })}>Test</Button>}
                    {can('connections.resources.discover') && <Button variant="secondary" icon={PlugZap} onClick={() => router.post(route('tenant.admin.connections.discover', connection.id), {}, { preserveScroll: true })}>Discover</Button>}
                    {can('connections.sync.run') && <Button variant="brand" icon={RotateCcw} onClick={() => router.post(route('tenant.admin.connections.sync', connection.id), {}, { preserveScroll: true })}>Sync now</Button>}
                </>
            )}
        >
            <Head title={connection.name} />
            <OAuthResult errors={errors} />
            <div className="grid gap-6 xl:grid-cols-[1fr_360px]">
                <SectionCard title="Overview">
                    <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                        <div><p className="text-xs font-semibold uppercase text-slate-500">Status</p><div className="mt-2"><StatusBadge value={connection.status} /></div></div>
                        <div><p className="text-xs font-semibold uppercase text-slate-500">Health</p><div className="mt-2"><HealthBadge value={connection.health_status} /></div></div>
                        <div><p className="text-xs font-semibold uppercase text-slate-500">Auth</p><p className="mt-2 text-sm text-slate-700">{connection.auth_type}</p></div>
                        <div><p className="text-xs font-semibold uppercase text-slate-500">Who can see it</p><p className="mt-2 text-sm text-slate-700">{VISIBILITY_LABELS[connection.visibility] || VISIBILITY_LABELS.workspace}</p></div>
                        <div><p className="text-xs font-semibold uppercase text-slate-500">Last check</p><p className="mt-2 text-sm text-slate-700">{connection.last_checked_at ? new Date(connection.last_checked_at).toLocaleString() : 'Never'}</p></div>
                        <div><p className="text-xs font-semibold uppercase text-slate-500">Data sources</p><p className="mt-2 text-sm text-slate-700">{connection.data_sources_count}</p></div>
                        <div><p className="text-xs font-semibold uppercase text-slate-500">Resources</p><p className="mt-2 text-sm text-slate-700">{connection.resources_count}</p></div>
                    </div>
                    {connection.last_error_message && <div className="mt-5 rounded-md border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800">{connection.last_error_message}</div>}
                </SectionCard>

                <SectionCard title="Capabilities">
                    <CapabilityList capabilities={connection.integration?.capabilities || []} limit={20} />
                </SectionCard>
            </div>

            <div className="mt-6 grid gap-6 xl:grid-cols-2">
                <SectionCard title="Resources">
                    <ul className="divide-y divide-slate-100 text-sm">
                        {connection.resources.map((resource) => (
                            <ResourceRow
                                key={resource.id}
                                resource={resource}
                                inUse={connection.data_sources.some((source) => source.connection_resource_id === resource.id)}
                                canCreate={can('connections.data_sources.create')}
                                knowledgeBases={knowledgeBases}
                                syncSchedules={syncSchedules}
                            />
                        ))}
                        {connection.resources.length === 0 && <li className="py-3 text-slate-500">Nothing discovered yet. Use Discover to list what this connection can reach.</li>}
                    </ul>
                </SectionCard>
                <SectionCard title="Data sources">
                    <ul className="divide-y divide-slate-100 text-sm">
                        {connection.data_sources.map((source) => <li key={source.id} className="flex items-center justify-between gap-3 py-3"><Link className="font-medium text-brand-700" href={route('tenant.admin.connections.data-sources.index')}>{source.name}</Link><span className="text-xs text-slate-500">{source.sync_mode}</span></li>)}
                    </ul>
                </SectionCard>
            </div>

            <div className="mt-6 grid gap-6 xl:grid-cols-2">
                <SectionCard title="Credentials" actions={<KeyRound className="h-4 w-4 text-slate-400" />}>
                    <ul className="divide-y divide-slate-100 text-sm">
                        {connection.credentials.map((credential) => <li key={credential.id} className="flex justify-between py-3"><span>{credential.type}</span><span className="font-mono text-xs text-slate-500">{credential.masked_secret || 'No secret shown'}</span></li>)}
                    </ul>
                </SectionCard>
                <SectionCard title="Recent logs" actions={<Activity className="h-4 w-4 text-slate-400" />}>
                    <ul className="divide-y divide-slate-100 text-sm">
                        {connection.logs.map((log) => <li key={log.id} className="py-3"><p className="font-medium text-slate-800">{log.message || log.event}</p><p className="text-xs text-slate-500">{new Date(log.created_at).toLocaleString()}</p></li>)}
                    </ul>
                </SectionCard>
            </div>

            {can('connections.delete') && <div className="mt-6">
                <SectionCard title="Delete impact">
                    <div className="grid gap-6 xl:grid-cols-[1fr_420px]">
                        <div>
                            <p className="text-sm text-slate-600">Deleting this connection disables dependent automation, cancels unfinished syncs, revokes and scrubs stored credentials, disables webhooks, and keeps logs for audit review.</p>
                            <div className="mt-4 grid gap-3 sm:grid-cols-3">
                                {impactItems.map(([label, value]) => (
                                    <div key={label} className="rounded-md border border-slate-200 bg-slate-50 p-3">
                                        <p className="text-xs font-semibold uppercase tracking-wide text-slate-500">{label}</p>
                                        <p className="mt-1 text-2xl font-bold text-slate-900">{value}</p>
                                    </div>
                                ))}
                            </div>
                        </div>
                        <form className="rounded-md border border-rose-200 bg-rose-50 p-4" onSubmit={destroy}>
                            <p className="text-sm font-semibold text-rose-900">Remove connection</p>
                            <p className="mt-1 text-xs text-rose-800">Type the connection name to confirm: <span className="font-mono">{connection.name}</span></p>
                            <input
                                className="mt-3 w-full rounded-md border-rose-200 text-sm shadow-sm focus:border-rose-500 focus:ring-rose-500"
                                value={deleteForm.data.confirmation}
                                onChange={(event) => deleteForm.setData('confirmation', event.target.value)}
                            />
                            <textarea
                                className="mt-3 w-full rounded-md border-rose-200 text-sm shadow-sm focus:border-rose-500 focus:ring-rose-500"
                                rows="3"
                                placeholder="Reason"
                                value={deleteForm.data.reason}
                                onChange={(event) => deleteForm.setData('reason', event.target.value)}
                            />
                            <Button className="mt-3" variant="danger" icon={Trash2} type="submit" loading={deleteForm.processing} disabled={!deleteReady}>
                                Delete safely
                            </Button>
                            {deleteForm.errors.confirmation && <p className="mt-2 text-xs text-rose-700">{deleteForm.errors.confirmation}</p>}
                        </form>
                    </div>
                </SectionCard>
            </div>}

            <div className="mt-6 grid gap-6 xl:grid-cols-2">
                <SectionCard title="Health checks">
                    <ul className="divide-y divide-slate-100 text-sm">
                        {connection.health_checks.map((check) => (
                            <li key={check.id} className="flex items-center justify-between gap-3 py-3">
                                <div>
                                    <p className="font-medium text-slate-800">{check.message}</p>
                                    <p className="text-xs text-slate-500">{new Date(check.checked_at).toLocaleString()} · {check.duration_ms} ms</p>
                                </div>
                                <HealthBadge value={check.health_status} />
                            </li>
                        ))}
                    </ul>
                </SectionCard>
                <SectionCard title="Provider quota">
                    <ul className="divide-y divide-slate-100 text-sm">
                        {connection.rate_limits.map((limit) => (
                            <li key={limit.id} className="py-3">
                                <div className="flex items-center justify-between gap-3">
                                    <span className="font-medium text-slate-800">{limit.provider} · {limit.bucket}</span>
                                    <span className="text-slate-600">{limit.remaining ?? '?'} / {limit.limit ?? '?'}</span>
                                </div>
                                <p className="mt-1 text-xs text-slate-500">Reset {limit.resets_at ? new Date(limit.resets_at).toLocaleString() : 'unknown'}{limit.backoff_until ? ` · Backoff until ${new Date(limit.backoff_until).toLocaleString()}` : ''}</p>
                            </li>
                        ))}
                    </ul>
                </SectionCard>
            </div>

            <div className="mt-6 grid gap-6 xl:grid-cols-2">
                <SectionCard title="AI and workflow actions">
                    <ul className="divide-y divide-slate-100 text-sm">
                        {connection.actions.map((action) => (
                            <li key={action.id} className="flex items-center justify-between gap-3 py-3">
                                <div>
                                    <p className="font-medium text-slate-800">{action.name}</p>
                                    <p className="text-xs text-slate-500">{action.key} · {action.risk_level} risk{action.requires_approval ? ' · approval required' : ''}</p>
                                </div>
                                {can('connections.actions.execute') && <Button
                                    size="sm"
                                    variant={action.requires_approval ? 'secondary' : 'brand'}
                                    icon={Play}
                                    onClick={() => router.post(route('tenant.admin.connections.actions.execute', [connection.id, action.id]), { input: {}, idempotency_key: `${action.key}-${Date.now()}` }, { preserveScroll: true })}
                                >
                                    {action.requires_approval ? 'Request' : 'Run'}
                                </Button>}
                            </li>
                        ))}
                    </ul>
                </SectionCard>
                <SectionCard title="Triggers and API operations">
                    <div className="space-y-4 text-sm">
                        <div>
                            <p className="text-xs font-semibold uppercase tracking-wide text-slate-500">Triggers</p>
                            <ul className="mt-2 divide-y divide-slate-100">
                                {connection.triggers.map((trigger) => <li key={trigger.id} className="py-2"><span className="font-medium text-slate-800">{trigger.name}</span><span className="ml-2 text-xs text-slate-500">{trigger.key}</span></li>)}
                            </ul>
                        </div>
                        <div>
                            <p className="text-xs font-semibold uppercase tracking-wide text-slate-500">API operations</p>
                            <ul className="mt-2 divide-y divide-slate-100">
                                {connection.api_operations.map((operation) => <li key={operation.id} className="py-2"><span className="font-medium text-slate-800">{operation.name}</span><span className="ml-2 text-xs text-slate-500">{operation.method} {operation.path}</span></li>)}
                            </ul>
                        </div>
                    </div>
                </SectionCard>
            </div>

            <div className="mt-6 grid gap-6 xl:grid-cols-2">
                <SectionCard title="Action executions">
                    <ul className="divide-y divide-slate-100 text-sm">
                        {connection.action_executions.map((execution) => (
                            <li key={execution.id} className="flex items-center justify-between gap-3 py-3">
                                <div>
                                    <p className="font-medium text-slate-800">{execution.action?.name || 'Unknown action'}</p>
                                    <p className="text-xs text-slate-500">{execution.status} · {execution.duration_ms || 0} ms</p>
                                </div>
                                <StatusBadge value={execution.status} />
                            </li>
                        ))}
                    </ul>
                </SectionCard>
                <SectionCard title="Usage and access">
                    <div className="grid gap-4 text-sm sm:grid-cols-2">
                        <div>
                            <p className="text-xs font-semibold uppercase tracking-wide text-slate-500">AI agents</p>
                            <p className="mt-2 text-2xl font-bold text-slate-900">{connection.agent_access.length}</p>
                        </div>
                        <div>
                            <p className="text-xs font-semibold uppercase tracking-wide text-slate-500">Workflows</p>
                            <p className="mt-2 text-2xl font-bold text-slate-900">{connection.workflow_access.length}</p>
                        </div>
                    </div>
                    <ul className="mt-4 divide-y divide-slate-100 text-sm">
                        {connection.usage_records.map((record) => <li key={record.id} className="flex justify-between py-2"><span>{record.usage_type}</span><span className="font-semibold text-slate-700">{record.quantity} {record.unit}</span></li>)}
                    </ul>
                </SectionCard>
            </div>
        </ConnectionsShell>
    );
}
