import Button from '@/Components/UI/Button';
import Input from '@/Components/UI/Input';
import Select from '@/Components/UI/Select';
import { SectionCard } from '@/Components/UI/Card';
import ConnectionsShell from '@/Components/Tenant/Connections/ConnectionsShell';
import { Head, useForm } from '@inertiajs/react';
import { Save } from 'lucide-react';

const humanize = (value) => String(value || '').replaceAll('_', ' ');

const PENDING_NOTE = 'Takes effect once live connectors are available.';

function Field({ label, description, children, error, pending = false }) {
    return (
        <label className="block">
            <span className="text-xs font-semibold uppercase tracking-wide text-slate-500">{label}</span>
            {description && <span className="mt-1 block text-xs text-slate-500">{description}</span>}
            {pending && <span className="mt-1 block text-xs font-medium text-amber-700">{PENDING_NOTE}</span>}
            <span className="mt-2 block">{children}</span>
            {error && <span className="mt-1 block text-xs text-rose-600">{error}</span>}
        </label>
    );
}

function Toggle({ checked, onChange, label, description, locked = false }) {
    return (
        <label className={`flex items-start gap-3 rounded-md border border-slate-200 px-3 py-3 ${locked ? 'bg-slate-50' : ''}`}>
            <input type="checkbox" className="mt-1 rounded border-slate-300 text-brand-600 focus:ring-brand-500 disabled:opacity-60" checked={locked || checked} disabled={locked} onChange={(event) => onChange(event.target.checked)} />
            <span>
                <span className="block text-sm font-semibold text-slate-800">{label}{locked && <span className="ml-2 text-xs font-medium text-slate-500">Always on</span>}</span>
                <span className="mt-0.5 block text-xs text-slate-500">{description}</span>
            </span>
        </label>
    );
}

function OAuthClientRow({ client }) {
    const form = useForm({ integration_key: client.key, client_id: client.client_id || '', client_secret: '' });
    const usingOwn = Boolean(client.client_id);

    const save = (event) => {
        event.preventDefault();
        form.put(route('tenant.admin.connections.settings.oauth-clients.update'), {
            preserveScroll: true,
            onSuccess: () => form.setData('client_secret', ''),
        });
    };

    const clear = () => {
        form.transform(() => ({ integration_key: client.key, client_id: '', client_secret: '' }));
        form.put(route('tenant.admin.connections.settings.oauth-clients.update'), {
            preserveScroll: true,
            onFinish: () => form.transform((data) => data),
            onSuccess: () => form.setData({ integration_key: client.key, client_id: '', client_secret: '' }),
        });
    };

    const status = usingOwn
        ? 'Using your OAuth app'
        : client.platform_configured ? 'Using the platform app' : 'Not set up';

    return (
        <form onSubmit={save} className="grid gap-3 rounded-md border border-slate-200 p-3 lg:grid-cols-[10rem_1fr_1fr_auto] lg:items-end">
            <div>
                <p className="text-sm font-semibold text-slate-800">{client.name}</p>
                <p className={`mt-0.5 text-xs ${usingOwn || client.platform_configured ? 'text-slate-500' : 'text-amber-700'}`}>{status}</p>
            </div>
            <Field label="Client ID" error={form.errors.client_id}>
                <Input value={form.data.client_id} onChange={(event) => form.setData('client_id', event.target.value)} autoComplete="off" />
            </Field>
            <Field label="Client secret" error={form.errors.client_secret}>
                <Input type="password" value={form.data.client_secret} placeholder={client.has_secret ? 'Saved. Leave blank to keep it.' : ''} onChange={(event) => form.setData('client_secret', event.target.value)} autoComplete="new-password" />
            </Field>
            <div className="flex gap-2">
                <Button type="submit" variant="brand" loading={form.processing}>Save</Button>
                {usingOwn && <Button type="button" variant="secondary" onClick={clear} disabled={form.processing}>Remove</Button>}
            </div>
        </form>
    );
}

export default function Index({ settings, options, pendingLiveConnectors = [], lockedOn = [], oauthClients = [], oauthRedirectUri = '' }) {
    const form = useForm({ ...settings });
    const pending = (key) => pendingLiveConnectors.includes(key);
    const locked = (key) => lockedOn.includes(key);

    const submit = (event) => {
        event.preventDefault();
        form.put(route('tenant.admin.connections.settings.update'), { preserveScroll: true });
    };

    return (
        <ConnectionsShell title="Connection settings" description="Workspace defaults for sync safety, retention, database writes, approvals, and secret handling.">
            <Head title="Connection settings" />
            <form onSubmit={submit} className="space-y-5">
                <SectionCard title="General" description="Default behavior for new connection and sync workflows.">
                    <div className="grid gap-4 lg:grid-cols-3">
                        <Field label="Default sync interval" description="Used when a new source does not choose a schedule." pending={pending('default_sync_interval')} error={form.errors.default_sync_interval}>
                            <Select value={form.data.default_sync_interval} onChange={(event) => form.setData('default_sync_interval', event.target.value)}>
                                {options.syncIntervals.map((item) => <option key={item} value={item}>{humanize(item)}</option>)}
                            </Select>
                        </Field>
                        <Field label="Default visibility" description="Pre-selected when someone adds a connection. Owner-only connections are hidden from everyone except the owner, their team, people with an access grant, and permission managers." error={form.errors.default_visibility}>
                            <Select value={form.data.default_visibility} onChange={(event) => form.setData('default_visibility', event.target.value)}>
                                {options.visibility.map((item) => <option key={item} value={item}>{humanize(item)}</option>)}
                            </Select>
                        </Field>
                        <Field label="AI tool mode" description="Disabled: AI agents cannot use connection actions. Read only: low-risk actions only. Approval required: the normal rules, where high-risk and critical actions always wait for a person." error={form.errors.ai_tool_mode}>
                            <Select value={form.data.ai_tool_mode} onChange={(event) => form.setData('ai_tool_mode', event.target.value)}>
                                {options.aiToolModes.map((item) => <option key={item} value={item}>{humanize(item)}</option>)}
                            </Select>
                        </Field>
                    </div>
                </SectionCard>

                <SectionCard title="Safety" description="Tenant-wide safety defaults for credentials, databases, webhooks, and actions.">
                    <div className="grid gap-3 lg:grid-cols-2">
                        <Toggle checked={form.data.database_read_only_default} onChange={(value) => form.setData('database_read_only_default', value)} label="Database read-only by default" description="Pre-selected when configuring a database source." />
                        <Toggle checked={form.data.dangerous_action_approval} onChange={(value) => form.setData('dangerous_action_approval', value)} label="Require approval for dangerous actions" description="When off, people and workflows can run high-risk actions without approval. Critical actions, and any high-risk action an AI agent requests, always need approval." />
                        <Toggle checked={form.data.secret_redaction} locked={locked('secret_redaction')} onChange={(value) => form.setData('secret_redaction', value)} label="Secret redaction" description="Tokens, keys, passwords, and private credentials are always masked in logs." />
                        <Toggle checked={form.data.webhook_signature_required} onChange={(value) => form.setData('webhook_signature_required', value)} label="Require signed webhooks" description="Reject inbound webhooks sent to an endpoint that has no signing secret." />
                    </div>
                </SectionCard>

                <SectionCard title="Limits" description="Bound retries, external request duration, quota warnings, and action volume.">
                    <div className="grid gap-4 lg:grid-cols-4">
                        <Field label="Max retries" description="Retries allowed for a failed sync. 0 turns retries off." error={form.errors.max_retry_count}>
                            <Input type="number" min="0" max="10" value={form.data.max_retry_count} onChange={(event) => form.setData('max_retry_count', event.target.value)} />
                        </Field>
                        <Field label="Timeout seconds" description="Longest a provider call may take." pending={pending('request_timeout_seconds')} error={form.errors.request_timeout_seconds}>
                            <Input type="number" min="5" max="120" value={form.data.request_timeout_seconds} onChange={(event) => form.setData('request_timeout_seconds', event.target.value)} />
                        </Field>
                        <Field label="Quota warning %" description="Alert the connection owner once this share of a provider's quota is used." error={form.errors.provider_quota_warning_percent}>
                            <Input type="number" min="50" max="95" value={form.data.provider_quota_warning_percent} onChange={(event) => form.setData('provider_quota_warning_percent', event.target.value)} />
                        </Field>
                        <Field label="Actions per hour" description="Workspace-wide limit. An AI agent's grant can set a lower one." error={form.errors.action_rate_limit_per_hour}>
                            <Input type="number" min="1" max="10000" value={form.data.action_rate_limit_per_hour} onChange={(event) => form.setData('action_rate_limit_per_hour', event.target.value)} />
                        </Field>
                    </div>
                </SectionCard>

                <SectionCard title="Retention" description="Shorten sensitive payload retention while preserving operational logs long enough to investigate issues.">
                    <div className="grid gap-4 lg:grid-cols-3">
                        <Field label="Logging level" description="Minimal skips routine success events. Verbose also records redacted action inputs and outputs." error={form.errors.logging_level}>
                            <Select value={form.data.logging_level} onChange={(event) => form.setData('logging_level', event.target.value)}>
                                {options.loggingLevels.map((item) => <option key={item} value={item}>{humanize(item)}</option>)}
                            </Select>
                        </Field>
                        <Field label="Connection logs" error={form.errors.log_retention_days}>
                            <Input type="number" min="30" max="3650" value={form.data.log_retention_days} onChange={(event) => form.setData('log_retention_days', event.target.value)} />
                        </Field>
                        <Field label="Resource metadata" error={form.errors.resource_metadata_retention_days}>
                            <Input type="number" min="30" max="3650" value={form.data.resource_metadata_retention_days} onChange={(event) => form.setData('resource_metadata_retention_days', event.target.value)} />
                        </Field>
                        <Field label="Webhook payloads" error={form.errors.webhook_payload_retention_days}>
                            <Input type="number" min="1" max="365" value={form.data.webhook_payload_retention_days} onChange={(event) => form.setData('webhook_payload_retention_days', event.target.value)} />
                        </Field>
                        <Field label="API responses" error={form.errors.api_response_retention_days}>
                            <Input type="number" min="1" max="365" value={form.data.api_response_retention_days} onChange={(event) => form.setData('api_response_retention_days', event.target.value)} />
                        </Field>
                        <Field label="Raw payloads" error={form.errors.raw_payload_retention_days}>
                            <Input type="number" min="1" max="90" value={form.data.raw_payload_retention_days} onChange={(event) => form.setData('raw_payload_retention_days', event.target.value)} />
                        </Field>
                    </div>
                </SectionCard>

                <div className="flex justify-end">
                    <Button type="submit" variant="brand" icon={Save} loading={form.processing}>Save settings</Button>
                </div>
            </form>

            {oauthClients.length > 0 && (
                <div className="mt-5">
                    <SectionCard title="OAuth apps" description="Apps that sign in with OAuth use the platform's OAuth app by default. To use your own instead (for your own branding or rate limits), register an app with the provider and enter its details here.">
                        <p className="mb-3 text-xs text-slate-500">
                            Redirect URI to register with the provider: <code className="rounded bg-slate-100 px-1.5 py-0.5 text-slate-700">{oauthRedirectUri}</code>
                        </p>
                        <div className="space-y-3">
                            {oauthClients.map((client) => <OAuthClientRow key={client.key} client={client} />)}
                        </div>
                    </SectionCard>
                </div>
            )}
        </ConnectionsShell>
    );
}
