import Badge from '@/Components/UI/Badge';
import Button from '@/Components/UI/Button';
import CheckboxField from '@/Components/UI/CheckboxField';
import CopyButton from '@/Components/UI/CopyButton';
import EmptyState from '@/Components/UI/EmptyState';
import FormField from '@/Components/UI/FormField';
import Input from '@/Components/UI/Input';
import Select from '@/Components/UI/Select';
import Switch from '@/Components/UI/Switch';
import { SectionCard } from '@/Components/UI/Card';
import ConnectionsShell from '@/Components/Tenant/Connections/ConnectionsShell';
import ModuleActions from '@/Components/Tenant/ModuleActions';
import { SETTINGS_SECTIONS, isItemActive } from '@/Components/Tenant/Settings/settingsNavigation';
import Modal from '@/Components/UI/Modal';
import useConnectionPermissions from '@/Hooks/useConnectionPermissions';
import useConfirm from '@/Lib/useConfirm';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import {
    Gauge, Globe2, KeyRound, MessagesSquare, ScrollText, ShieldCheck, Users, Webhook,
} from 'lucide-react';
import { useState } from 'react';

const API_SCOPES = ['contacts.read', 'conversations.read', 'tickets.read', 'reports.read'];
const WEBHOOK_EVENTS = ['conversation.created', 'message.received', 'message.sent', 'ticket.created', 'ticket.updated', 'csat.received'];
const RETENTION_RESOURCES = ['messages', 'attachments', 'api_logs', 'webhook_logs', 'audit_logs'];

// Each section is its own Settings page (Developer or Compliance), addressed
// by ?tab= so it can be linked to and survives a reload. The Settings rail is
// the navigation; this page only renders the section the URL names.
const SECTIONS = SETTINGS_SECTIONS
    .flatMap((group) => group.items)
    .filter((item) => item.route === 'tenant.admin.governance.index');

function formatDate(value) {
    return value ? new Date(value).toLocaleString() : 'None';
}

function statusCodeTone(code) {
    if (code >= 500) return 'danger';
    if (code >= 400) return 'warning';
    return 'brand';
}

function NoPermission({ action }) {
    return <EmptyState icon={ShieldCheck} title="Restricted" description={`You don't have permission to ${action}.`} />;
}

function DataTable({ columns, rows, rowKey = (row, index) => row.public_uuid || row.id || index, emptyIcon, emptyTitle, emptyDescription }) {
    if (!rows.length) {
        return <EmptyState icon={emptyIcon} title={emptyTitle} description={emptyDescription} />;
    }

    return (
        <div className="overflow-hidden rounded-lg border border-slate-200">
            <div className="overflow-x-auto">
                <table className="min-w-full divide-y divide-slate-200 text-sm">
                    <thead className="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                        <tr>{columns.map((column) => <th key={column.key} className="px-4 py-3">{column.label}</th>)}</tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100">
                        {rows.map((row, index) => (
                            <tr key={rowKey(row, index)}>
                                {columns.map((column) => (
                                    <td key={column.key} className="px-4 py-3 text-slate-700">
                                        {column.render ? column.render(row) : (row[column.key] ?? 'None')}
                                    </td>
                                ))}
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </div>
    );
}

function StatTile({ icon: Icon, label, value, helper }) {
    return (
        <div className="rounded-lg border border-slate-200 bg-white p-4 shadow-soft">
            <div className="flex items-start justify-between gap-3">
                <div>
                    <p className="text-xs font-semibold text-slate-500">{label}</p>
                    <p className="mt-1 text-2xl font-bold tracking-tight text-slate-900">{value}</p>
                    {helper && <p className="mt-1 text-xs text-slate-400">{helper}</p>}
                </div>
                <span className="flex h-9 w-9 items-center justify-center rounded-md bg-brand-50 text-brand-700"><Icon className="h-4 w-4" /></span>
            </div>
        </div>
    );
}

function ApiKeysTab({ apiKeys, apiLogs, canManage }) {
    const form = useForm({ name: '', scopes: ['contacts.read'] });
    const [confirm, confirmDialog] = useConfirm();

    const submit = (event) => {
        event.preventDefault();
        form.post(route('tenant.admin.governance.api-keys.store'), { preserveScroll: true, onSuccess: () => form.reset() });
    };

    const revoke = (key) => confirm(
        { title: 'Revoke this API key?', consequence: 'Any integration using this key loses access immediately.', confirmLabel: 'Revoke key' },
        () => router.put(route('tenant.admin.governance.api-keys.revoke', key), {}, { preserveScroll: true }),
    );

    return (
        <div className="grid gap-5 lg:grid-cols-[380px,1fr]">
            <SectionCard title="Create API key" description="Bearer authentication at /tenant-api/v1">
                {canManage ? (
                    <form className="space-y-4" onSubmit={submit}>
                        <FormField label="Name" required error={form.errors.name}>
                            <Input value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} placeholder="e.g. Production integration" />
                        </FormField>
                        <fieldset>
                            <legend className="mb-1 text-sm font-medium text-slate-700">Scopes</legend>
                            <div className="-mx-3 space-y-0.5">
                                {API_SCOPES.map((scope) => (
                                    <CheckboxField
                                        key={scope}
                                        label={scope}
                                        checked={form.data.scopes.includes(scope)}
                                        onChange={(checked) => form.setData('scopes', checked ? [...form.data.scopes, scope] : form.data.scopes.filter((value) => value !== scope))}
                                    />
                                ))}
                            </div>
                            {form.errors.scopes && <p className="mt-1.5 text-xs font-medium text-rose-600">{form.errors.scopes}</p>}
                        </fieldset>
                        <Button type="submit" variant="brand" loading={form.processing} disabled={!form.data.name || !form.data.scopes.length}>Generate once</Button>
                        <p className="text-xs text-slate-500">Keys are stored as SHA-256 hashes and shown in full only at creation.</p>
                    </form>
                ) : <NoPermission action="create API keys" />}
            </SectionCard>

            <div className="space-y-5">
                <SectionCard title="API keys" description={`${apiKeys.length} key${apiKeys.length === 1 ? '' : 's'} issued`}>
                    {apiKeys.length ? (
                        <div className="space-y-3">
                            {apiKeys.map((key) => (
                                <article key={key.public_uuid} className="rounded-lg border border-slate-200 p-4">
                                    <div className="flex items-start justify-between gap-3">
                                        <h3 className="font-semibold text-slate-900">{key.name}</h3>
                                        <Badge tone={key.revoked_at ? 'danger' : 'brand'}>{key.revoked_at ? 'Revoked' : 'Active'}</Badge>
                                    </div>
                                    <code className="mt-2 block text-xs text-slate-500">{key.token_prefix}…</code>
                                    <div className="mt-2 flex flex-wrap gap-1">
                                        {(key.scopes || []).map((scope) => <Badge key={scope} tone="neutral">{scope}</Badge>)}
                                    </div>
                                    <p className="mt-2 text-xs text-slate-500">Last used {formatDate(key.last_used_at)}</p>
                                    {canManage && !key.revoked_at && (
                                        <Button size="sm" variant="danger" className="mt-3" onClick={() => revoke(key.public_uuid)}>Revoke</Button>
                                    )}
                                </article>
                            ))}
                        </div>
                    ) : <EmptyState icon={KeyRound} title="No API keys yet" description="Create a scoped key to authenticate external integrations." />}
                </SectionCard>

                <SectionCard title="Recent API requests" description="Last 100 requests across all keys">
                    <DataTable
                        rows={apiLogs}
                        emptyIcon={ScrollText}
                        emptyTitle="No API requests yet"
                        emptyDescription="Requests made with a Bearer token will appear here."
                        columns={[
                            { key: 'method', label: 'Method', render: (row) => <span className="font-mono text-xs font-semibold">{row.method}</span> },
                            { key: 'path', label: 'Path', render: (row) => <span className="font-mono text-xs">{row.path}</span> },
                            { key: 'status_code', label: 'Status', render: (row) => <Badge tone={statusCodeTone(row.status_code)}>{row.status_code}</Badge> },
                            { key: 'duration_ms', label: 'Duration', render: (row) => `${row.duration_ms} ms` },
                            { key: 'created_at', label: 'Time', render: (row) => formatDate(row.created_at) },
                        ]}
                    />
                </SectionCard>
            </div>

            {confirmDialog}
        </div>
    );
}

function EditWebhook({ hook, close, url }) {
    const form = useForm({ name: hook.name, url: hook.url, events: hook.events });
    return <Modal open onClose={close} title="Edit outbound webhook">
        <form className="space-y-3" onSubmit={(event) => {
            event.preventDefault();
            form.put(url, { preserveScroll: true, onSuccess: close });
        }}>
            <FormField label="Name" error={form.errors.name}><Input required value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} /></FormField>
            <FormField label="HTTPS endpoint" error={form.errors.url}><Input required type="url" value={form.data.url} onChange={(event) => form.setData('url', event.target.value)} /></FormField>
            <fieldset className="space-y-2">
                <legend className="text-sm font-medium">Events</legend>
                {WEBHOOK_EVENTS.map((name) => <label key={name} className="flex items-center gap-2 text-sm">
                    <input type="checkbox" checked={form.data.events.includes(name)} onChange={(event) => form.setData('events', event.target.checked ? [...form.data.events, name] : form.data.events.filter((item) => item !== name))} />
                    {name}
                </label>)}
                {form.errors.events && <p role="alert" className="text-sm text-rose-700">{form.errors.events}</p>}
            </fieldset>
            <Button type="submit" variant="brand" loading={form.processing}>Save webhook</Button>
        </form>
    </Modal>;
}

function WebhooksTab({ webhooks, deliveries, canManage }) {
    const form = useForm({ name: '', url: '', events: ['ticket.created'] });

    const submit = (event) => {
        event.preventDefault();
        form.post(route('tenant.admin.governance.webhooks.store'), { preserveScroll: true, onSuccess: () => form.reset() });
    };

    return (
        <div className="grid gap-5 lg:grid-cols-[380px,1fr]">
            <SectionCard title="Create outbound webhook" description="Signed HTTPS delivery">
                {canManage ? (
                    <form className="space-y-4" onSubmit={submit}>
                        <FormField label="Name" required error={form.errors.name}>
                            <Input value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} placeholder="e.g. Support events" />
                        </FormField>
                        <FormField label="HTTPS endpoint" required error={form.errors.url}>
                            <Input type="url" value={form.data.url} onChange={(event) => form.setData('url', event.target.value)} placeholder="https://example.com/webhooks/promptbot" />
                        </FormField>
                        <fieldset>
                            <legend className="mb-1 text-sm font-medium text-slate-700">Events</legend>
                            <div className="-mx-3 space-y-0.5">
                                {WEBHOOK_EVENTS.map((eventName) => (
                                    <CheckboxField
                                        key={eventName}
                                        label={eventName}
                                        checked={form.data.events.includes(eventName)}
                                        onChange={(checked) => form.setData('events', checked ? [...form.data.events, eventName] : form.data.events.filter((value) => value !== eventName))}
                                    />
                                ))}
                            </div>
                            {form.errors.events && <p className="mt-1.5 text-xs font-medium text-rose-600">{form.errors.events}</p>}
                        </fieldset>
                        <Button type="submit" variant="brand" loading={form.processing} disabled={!form.data.name || !form.data.url || !form.data.events.length}>Create webhook</Button>
                        <p className="text-xs text-slate-500">The signing secret is shown once, right after creation.</p>
                    </form>
                ) : <NoPermission action="create webhooks" />}
            </SectionCard>

            <div className="space-y-5">
                <SectionCard title="Outbound webhooks" description={`${webhooks.length} webhook${webhooks.length === 1 ? '' : 's'} configured`}>
                    {webhooks.length ? (
                        <div className="space-y-3">
                            {webhooks.map((hook) => (
                                <article key={hook.public_uuid} className="rounded-lg border border-slate-200 p-4">
                                    <div className="flex items-start justify-between gap-3">
                                        <h3 className="font-semibold text-slate-900">{hook.name}</h3>
                                        <Badge tone={hook.active ? 'brand' : 'neutral'}>{hook.active ? 'Active' : 'Disabled'}</Badge>
                                    </div>
                                    <p className="mt-2 break-all text-sm text-slate-500">{hook.url}</p>
                                    <div className="mt-2 flex flex-wrap gap-1">
                                        {(hook.events || []).map((eventName) => <Badge key={eventName} tone="neutral">{eventName}</Badge>)}
                                    </div>
                                    {canManage && <ModuleActions record={hook} routeBase="tenant.admin.governance.webhooks" label="webhook"
                                        edit={(close, url) => <EditWebhook hook={hook} close={close} url={url} />}>
                                        <Button size="sm" variant="secondary" disabled={!hook.active} onClick={() => router.post(route('tenant.admin.governance.webhooks.test', hook.public_uuid), {}, { preserveScroll: true })}>Send test event</Button>
                                        <Button size="sm" variant="secondary" onClick={() => {
                                            if (window.confirm('Rotate this webhook’s signing secret? Update the receiving endpoint with the new secret.')) {
                                                router.put(route('tenant.admin.governance.webhooks.rotate', hook.public_uuid), {}, { preserveScroll: false });
                                            }
                                        }}>Rotate secret</Button>
                                    </ModuleActions>}
                                </article>
                            ))}
                        </div>
                    ) : <EmptyState icon={Webhook} title="No webhooks yet" description="Create a webhook to push events to an external endpoint." />}
                </SectionCard>

                <SectionCard title="Recent deliveries" description="Last 100 delivery attempts">
                    <DataTable
                        rows={deliveries}
                        emptyIcon={ScrollText}
                        emptyTitle="No deliveries yet"
                        emptyDescription="Delivery attempts will appear here once a webhook fires."
                        columns={[
                            { key: 'event', label: 'Event' },
                            { key: 'status', label: 'Status', render: (row) => <Badge tone={row.status === 'delivered' ? 'brand' : row.status === 'failed' ? 'danger' : 'warning'}>{humanizeUnderscore(row.status)}</Badge> },
                            { key: 'response_code', label: 'Response', render: (row) => row.response_code ?? 'None' },
                            { key: 'attempts', label: 'Attempts' },
                            { key: 'delivered_at', label: 'Delivered', render: (row) => formatDate(row.delivered_at) },
                        ]}
                    />
                </SectionCard>
            </div>
        </div>
    );
}

function UsageTab({ usage }) {
    return (
        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <StatTile icon={Users} label="Contacts" value={usage.contacts} helper="Workspace total" />
            <StatTile icon={Gauge} label="Storage used" value={`${(usage.storage_bytes / 1048576).toFixed(1)} MB`} helper="Application storage" />
            <StatTile icon={Globe2} label="API calls" value={usage.api_calls_30d} helper="Last 30 days" />
            <StatTile icon={MessagesSquare} label="Webhook deliveries" value={usage.webhook_deliveries_30d} helper="Last 30 days" />
        </div>
    );
}

function RetentionTab({ retention, preview, canManage }) {
    const form = useForm({ resource_type: 'api_logs', retain_days: 365, action: 'delete', active: true });
    const [previewing, setPreviewing] = useState(false);
    const runPreview = () => router.post(route('tenant.admin.governance.retention.preview'), {}, {
        preserveScroll: true,
        onStart: () => setPreviewing(true),
        onFinish: () => setPreviewing(false),
    });

    const submit = (event) => {
        event.preventDefault();
        form.post(route('tenant.admin.governance.retention.store'), { preserveScroll: true });
    };

    return (
        <div className="grid gap-5 lg:grid-cols-[380px,1fr]">
            <SectionCard title="Retention policy" description="Automatic cleanup rules">
                {canManage ? (
                    <form className="space-y-4" onSubmit={submit}>
                        <FormField label="Resource">
                            <Select value={form.data.resource_type} onChange={(event) => form.setData('resource_type', event.target.value)}>
                                {RETENTION_RESOURCES.map((resource) => <option key={resource} value={resource}>{humanizeUnderscore(resource)}</option>)}
                            </Select>
                        </FormField>
                        <FormField label="Retain days" error={form.errors.retain_days}>
                            <Input type="number" min={30} max={3650} value={form.data.retain_days} onChange={(event) => form.setData('retain_days', Number(event.target.value))} />
                        </FormField>
                        <FormField label="Action">
                            <Select value={form.data.action} onChange={(event) => form.setData('action', event.target.value)}>
                                <option value="delete">Delete</option>
                                <option value="anonymize">Anonymize</option>
                            </Select>
                        </FormField>
                        <Switch checked={form.data.active} onChange={(value) => form.setData('active', value)} label="Enable policy" description="Applies automatically on the nightly schedule once saved." />
                        <Button type="submit" variant="brand" loading={form.processing}>Save policy</Button>
                    </form>
                ) : <NoPermission action="manage retention policies" />}
            </SectionCard>

            <SectionCard title="Active policies" description="Applied automatically every night at 04:00. Messages and attachments are only removed from closed or resolved conversations.">
                {canManage && retention.length > 0 && (
                    <div className="mb-4 flex flex-wrap items-center gap-3">
                        <Button variant="secondary" loading={previewing} onClick={runPreview}>Dry run</Button>
                        <span className="text-xs text-slate-500">Counts what each enabled policy would change now, without changing anything.</span>
                    </div>
                )}
                {preview && (
                    <div className="mb-4 rounded-lg border border-slate-200 bg-slate-50 p-3 text-sm">
                        {Object.keys(preview).length === 0 ? 'No policy is enabled.' : Object.entries(preview).map(([resource, result]) => (
                            <p key={resource}>{humanizeUnderscore(resource)}: {result.affected} record{result.affected === 1 ? '' : 's'} would be {result.action === 'delete' ? 'deleted' : 'anonymized'}.</p>
                        ))}
                    </div>
                )}
                <DataTable
                    rows={retention}
                    rowKey={(row) => row.resource_type}
                    emptyIcon={ScrollText}
                    emptyTitle="No retention policies set"
                    emptyDescription="Data is retained indefinitely until a policy is configured."
                    columns={[
                        { key: 'resource_type', label: 'Resource', render: (row) => humanizeUnderscore(row.resource_type) },
                        { key: 'retain_days', label: 'Retain days' },
                        { key: 'action', label: 'Action', render: (row) => humanizeUnderscore(row.action) },
                        { key: 'active', label: 'Status', render: (row) => <Badge tone={row.active ? 'brand' : 'neutral'}>{row.active ? 'Enabled' : 'Disabled'}</Badge> },
                        { key: 'last_applied_at', label: 'Last run', render: (row) => row.last_applied_at ? `${formatDate(row.last_applied_at)} (${row.last_affected ?? 0})` : 'Not yet' },
                    ]}
                />
            </SectionCard>
        </div>
    );
}

function PrivacyTab({ privacy, canManage }) {
    const form = useForm({ contact_id: '', type: 'export', notes: '' });
    const { errors: pageErrors } = usePage().props;

    const submit = (event) => {
        event.preventDefault();
        form.post(route('tenant.admin.governance.privacy.store'), { preserveScroll: true, onSuccess: () => form.reset('notes') });
    };

    return (
        <div className="grid gap-5 lg:grid-cols-[380px,1fr]">
            <SectionCard title="Privacy request" description="Export, anonymize, or delete a contact's data">
                {canManage ? (
                    <form className="space-y-4" onSubmit={submit}>
                        <FormField label="Contact ID" hint="The contact's internal database ID." required error={form.errors.contact_id}>
                            <Input type="number" value={form.data.contact_id} onChange={(event) => form.setData('contact_id', event.target.value)} />
                        </FormField>
                        <FormField label="Request type">
                            <Select value={form.data.type} onChange={(event) => form.setData('type', event.target.value)}>
                                <option value="export">Export</option>
                                <option value="anonymize">Anonymize</option>
                                <option value="delete">Delete</option>
                            </Select>
                        </FormField>
                        <FormField label="Notes" optional>
                            <Input value={form.data.notes} onChange={(event) => form.setData('notes', event.target.value)} />
                        </FormField>
                        <Button type="submit" variant="brand" loading={form.processing} disabled={!form.data.contact_id}>Create request</Button>
                        <p className="text-xs text-slate-500">Nothing happens until the request is approved. Anonymize removes the contact's details; delete also removes their messages, files and ticket descriptions. Conversations and tickets stay, so reports still count them.</p>
                    </form>
                ) : <NoPermission action="create privacy requests" />}
            </SectionCard>

            <SectionCard title="Privacy requests" description="Pending and completed data requests">
                {pageErrors?.confirmation && <p className="mb-3 rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-sm text-rose-700">{pageErrors.confirmation}</p>}
                <DataTable
                    rows={privacy}
                    rowKey={(row) => row.public_uuid}
                    emptyIcon={ShieldCheck}
                    emptyTitle="No privacy requests"
                    emptyDescription="Export, anonymize, and delete requests will appear here."
                    columns={[
                        { key: 'display_name', label: 'Contact', render: (row) => row.display_name || `#${row.contact_id}` },
                        { key: 'type', label: 'Type', render: (row) => humanizeUnderscore(row.type) },
                        { key: 'status', label: 'Status', render: (row) => <Badge tone={row.status === 'completed' ? 'brand' : ['rejected', 'failed'].includes(row.status) ? 'danger' : 'warning'}>{humanizeUnderscore(row.status)}</Badge> },
                        { key: 'requested_at', label: 'Requested', render: (row) => formatDate(row.requested_at) },
                        { key: 'actions', label: '', render: (row) => <PrivacyActions row={row} canManage={canManage} /> },
                    ]}
                />
            </SectionCard>
        </div>
    );
}

function PrivacyActions({ row, canManage }) {
    const erasure = row.type !== 'export';

    const approve = () => {
        let data = {};
        if (erasure) {
            const typed = window.prompt(`This permanently ${row.type === 'delete' ? 'deletes' : 'anonymizes'} the contact's data and cannot be undone. Type ERASE to continue.`);
            if (typed === null) return;
            data = { confirmation: typed };
        }
        router.post(route('tenant.admin.governance.privacy.approve', row.public_uuid), data, { preserveScroll: true });
    };
    const reject = () => {
        const reason = window.prompt('Reason for rejecting (optional)');
        if (reason === null) return;
        router.post(route('tenant.admin.governance.privacy.reject', row.public_uuid), { reason }, { preserveScroll: true });
    };

    if (row.download_url) {
        return <a href={row.download_url} className="text-sm font-semibold text-brand-600 hover:underline">Download</a>;
    }

    if (row.status === 'failed') {
        return <span className="text-xs text-rose-600">{row.failure_reason}</span>;
    }

    if (row.status !== 'pending' || !canManage) {
        return row.status === 'completed' && row.type === 'export' ? <span className="text-xs text-slate-500">Expired</span> : null;
    }

    return (
        <div className="flex gap-2">
            <Button size="sm" variant={erasure ? 'danger' : 'brand'} onClick={approve}>Approve</Button>
            <Button size="sm" variant="secondary" onClick={reject}>Reject</Button>
        </div>
    );
}

function AuditTab({ audit }) {
    return (
        <SectionCard title="Audit log" description="Immutable history of sensitive workspace actions">
            <DataTable
                rows={audit}
                emptyIcon={ScrollText}
                emptyTitle="No audit events yet"
                emptyDescription="Sensitive actions across the workspace will be recorded here."
                columns={[
                    { key: 'actor_name', label: 'Actor', render: (row) => row.actor_name || 'System' },
                    { key: 'event', label: 'Event', render: (row) => humanizeUnderscore(row.event) },
                    { key: 'subject_label', label: 'Subject', render: (row) => row.subject_label || 'None' },
                    { key: 'description', label: 'Description', render: (row) => row.description || 'None' },
                    { key: 'created_at', label: 'Time', render: (row) => formatDate(row.created_at) },
                ]}
            />
        </SectionCard>
    );
}

function humanizeUnderscore(value) {
    if (!value) return 'None';
    return String(value).replaceAll('_', ' ').replace(/\b\w/g, (letter) => letter.toUpperCase());
}

export default function Index({ apiKeys, apiLogs, webhooks, deliveries, retention, retentionPreview, privacy, usage, audit }) {
    const { props: { flash }, url } = usePage();
    const { can } = useConnectionPermissions();
    const section = SECTIONS.find((item) => isItemActive(item, url, SECTIONS)) || SECTIONS[0];
    const tab = section.tab;
    const secret = flash?.api_key || flash?.webhook_secret;

    return (
        <ConnectionsShell title={section.label} description={section.description}>
            <Head title={section.label} />

            {secret && (
                <div className="mb-5 flex items-start justify-between gap-3 rounded-lg border border-amber-300 bg-amber-50 p-4">
                    <div className="min-w-0">
                        <p className="font-semibold text-amber-900">Copy this secret now. It cannot be shown again.</p>
                        <code className="mt-2 block break-all rounded bg-white px-3 py-2 text-sm">{secret}</code>
                    </div>
                    <CopyButton value={secret} label="Copy secret" />
                </div>
            )}

            <div>
                {tab === 'api-keys' && <ApiKeysTab apiKeys={apiKeys} apiLogs={apiLogs} canManage={can('developer.manage')} />}
                {tab === 'webhooks' && <WebhooksTab webhooks={webhooks} deliveries={deliveries} canManage={can('developer.manage')} />}
                {tab === 'usage' && <UsageTab usage={usage} />}
                {tab === 'retention' && <RetentionTab retention={retention} preview={retentionPreview} canManage={can('security.update')} />}
                {tab === 'privacy' && <PrivacyTab privacy={privacy} canManage={can('privacy.manage')} />}
                {tab === 'audit' && <AuditTab audit={audit} />}
            </div>
        </ConnectionsShell>
    );
}
