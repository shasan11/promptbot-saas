import Button from '@/Components/UI/Button';
import Input from '@/Components/UI/Input';
import Select from '@/Components/UI/Select';
import { SectionCard } from '@/Components/UI/Card';
import ConnectionsShell from '@/Components/Tenant/Connections/ConnectionsShell';
import { Head, useForm } from '@inertiajs/react';
import { Save } from 'lucide-react';

const humanize = (value) => String(value || '').replaceAll('_', ' ');

function Field({ label, description, children, error }) {
    return (
        <label className="block">
            <span className="text-xs font-semibold uppercase tracking-wide text-slate-500">{label}</span>
            {description && <span className="mt-1 block text-xs text-slate-500">{description}</span>}
            <span className="mt-2 block">{children}</span>
            {error && <span className="mt-1 block text-xs text-rose-600">{error}</span>}
        </label>
    );
}

function Toggle({ checked, onChange, label, description }) {
    return (
        <label className="flex items-start gap-3 rounded-md border border-slate-200 px-3 py-3">
            <input type="checkbox" className="mt-1 rounded border-slate-300 text-brand-600 focus:ring-brand-500" checked={checked} onChange={(event) => onChange(event.target.checked)} />
            <span>
                <span className="block text-sm font-semibold text-slate-800">{label}</span>
                <span className="mt-0.5 block text-xs text-slate-500">{description}</span>
            </span>
        </label>
    );
}

export default function Index({ settings, options }) {
    const form = useForm({ ...settings });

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
                        <Field label="Default sync interval" description="Used when a new source does not choose a schedule." error={form.errors.default_sync_interval}>
                            <Select value={form.data.default_sync_interval} onChange={(event) => form.setData('default_sync_interval', event.target.value)}>
                                {options.syncIntervals.map((item) => <option key={item} value={item}>{humanize(item)}</option>)}
                            </Select>
                        </Field>
                        <Field label="Default visibility" description="Initial access boundary for new connections." error={form.errors.default_visibility}>
                            <Select value={form.data.default_visibility} onChange={(event) => form.setData('default_visibility', event.target.value)}>
                                {options.visibility.map((item) => <option key={item} value={item}>{humanize(item)}</option>)}
                            </Select>
                        </Field>
                        <Field label="AI tool mode" description="Default AI action posture for newly exposed tools." error={form.errors.ai_tool_mode}>
                            <Select value={form.data.ai_tool_mode} onChange={(event) => form.setData('ai_tool_mode', event.target.value)}>
                                {options.aiToolModes.map((item) => <option key={item} value={item}>{humanize(item)}</option>)}
                            </Select>
                        </Field>
                    </div>
                </SectionCard>

                <SectionCard title="Safety" description="Tenant-wide safety defaults for credentials, databases, webhooks, and actions.">
                    <div className="grid gap-3 lg:grid-cols-2">
                        <Toggle checked={form.data.database_read_only_default} onChange={(value) => form.setData('database_read_only_default', value)} label="Database read-only by default" description="New database sources should start in read-only mode." />
                        <Toggle checked={form.data.dangerous_action_approval} onChange={(value) => form.setData('dangerous_action_approval', value)} label="Require approval for dangerous actions" description="High-risk actions should wait for human approval." />
                        <Toggle checked={form.data.secret_redaction} onChange={(value) => form.setData('secret_redaction', value)} label="Secret redaction" description="Mask tokens, keys, passwords, and private credentials in logs." />
                        <Toggle checked={form.data.webhook_signature_required} onChange={(value) => form.setData('webhook_signature_required', value)} label="Signed webhooks by default" description="New inbound webhook endpoints should require signatures." />
                    </div>
                </SectionCard>

                <SectionCard title="Limits" description="Bound retries, external request duration, quota warnings, and action volume.">
                    <div className="grid gap-4 lg:grid-cols-4">
                        <Field label="Max retries" error={form.errors.max_retry_count}>
                            <Input type="number" min="0" max="10" value={form.data.max_retry_count} onChange={(event) => form.setData('max_retry_count', event.target.value)} />
                        </Field>
                        <Field label="Timeout seconds" error={form.errors.request_timeout_seconds}>
                            <Input type="number" min="5" max="120" value={form.data.request_timeout_seconds} onChange={(event) => form.setData('request_timeout_seconds', event.target.value)} />
                        </Field>
                        <Field label="Quota warning %" error={form.errors.provider_quota_warning_percent}>
                            <Input type="number" min="50" max="95" value={form.data.provider_quota_warning_percent} onChange={(event) => form.setData('provider_quota_warning_percent', event.target.value)} />
                        </Field>
                        <Field label="Actions per hour" error={form.errors.action_rate_limit_per_hour}>
                            <Input type="number" min="1" max="10000" value={form.data.action_rate_limit_per_hour} onChange={(event) => form.setData('action_rate_limit_per_hour', event.target.value)} />
                        </Field>
                    </div>
                </SectionCard>

                <SectionCard title="Retention" description="Shorten sensitive payload retention while preserving operational logs long enough to investigate issues.">
                    <div className="grid gap-4 lg:grid-cols-3">
                        <Field label="Logging level" error={form.errors.logging_level}>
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
        </ConnectionsShell>
    );
}
