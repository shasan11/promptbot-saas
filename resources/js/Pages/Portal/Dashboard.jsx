import Money from '@/Components/Portal/Money';
import Panel from '@/Components/Portal/Panel';
import StatusPill from '@/Components/Portal/StatusPill';
import PortalLayout from '@/Layouts/PortalLayout';
import { Link, usePage } from '@inertiajs/react';
import { ArrowUpRight, Building2, CircleDollarSign, Headphones, ReceiptText } from 'lucide-react';

function WorkspaceCard({ workspace, canManageBilling }) {
    const domains = workspace.domains?.filter((domain) => domain.verification_status === 'verified') || [];
    const domain = domains.find((item) => item.is_primary) || domains[0];
    const ready = workspace.status === 'active' && domain;
    const detailsUrl = route('portal.workspaces.show', workspace.public_uuid);
    const plan = workspace.subscriptions?.[0]?.plan?.name || workspace.plan?.name;
    const failed = workspace.status === 'failed';
    const settingUp = !['active', 'suspended', 'failed', 'deleted', 'deleting'].includes(workspace.status);

    return (
        <article className="flex flex-col rounded-xl border border-slate-200 bg-white p-4 sm:p-5">
            <div className="flex flex-wrap items-start justify-between gap-2">
                <h3 className="min-w-0 break-words text-base font-semibold text-slate-900">{workspace.company_name}</h3>
                <StatusPill value={settingUp ? 'setting_up' : workspace.status} />
            </div>
            {plan && <p className="mt-1 text-sm text-slate-600">{plan}</p>}
            {ready && <p className="mt-2 break-all text-sm text-slate-600">{domain.domain}</p>}
            {failed && <p className="mt-2 text-sm text-slate-600">Setup needs attention. Open details to see your options.</p>}
            {settingUp && <p className="mt-2 text-sm text-slate-600">We’re preparing your workspace. You can check its progress in details.</p>}
            <div className="mt-auto flex flex-wrap items-center gap-3 pt-4">
                {ready && (
                    <a
                        href={`//${domain.domain}/dashboard`}
                        className="inline-flex min-h-11 items-center gap-2 rounded-lg bg-indigo-600 px-4 text-sm font-semibold text-white hover:bg-indigo-700 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-600"
                    >
                        Open workspace <ArrowUpRight className="h-4 w-4" aria-hidden="true" />
                    </a>
                )}
                <Link href={detailsUrl} className="inline-flex min-h-11 items-center text-sm font-semibold text-indigo-700 hover:underline">
                    {failed ? 'Review setup' : settingUp ? 'View setup progress' : 'Workspace details'}
                </Link>
                {canManageBilling && (
                    <Link
                        href={route('portal.billing.subscriptions', { workspace: workspace.id })}
                        className="inline-flex min-h-11 items-center text-sm font-medium text-slate-600 hover:underline"
                    >
                        Billing
                    </Link>
                )}
            </div>
        </article>
    );
}

export default function Dashboard({ metrics, workspaces, recentInvoices, recentPayments, recentActivity }) {
    const { auth, portal } = usePage().props;
    const membership = portal?.membership;
    const canManageAccount = ['owner', 'admin'].includes(membership?.role);
    const canCreateWorkspace = (canManageAccount || Boolean(membership?.can_manage_services)) && portal?.features?.workspaceCreation !== false;
    const canManageBilling = canManageAccount || membership?.role === 'billing' || Boolean(membership?.can_manage_billing);
    const cards = [
        ['Active workspaces', metrics.activeWorkspaces, Building2],
        ['Monthly billing', metrics.monthlyBilling, CircleDollarSign, true],
        ['Outstanding balance', metrics.outstandingBalance, ReceiptText, true],
        ['Open support tickets', metrics.openSupportTickets, Headphones],
    ];
    const createWorkspace = canCreateWorkspace && (
        <Link
            href={route('portal.workspaces.create')}
            className="inline-flex min-h-11 items-center rounded-lg border border-slate-300 bg-white px-4 text-sm font-semibold text-slate-800 hover:bg-slate-50"
        >
            Create workspace
        </Link>
    );

    return (
        <PortalLayout title={`Welcome back, ${auth.user.name.split(' ')[0]}`} actions={workspaces.length > 0 ? createWorkspace : null}>
            <section aria-labelledby="workspaces-heading" className="mb-7">
                <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                    <h2 id="workspaces-heading" className="text-lg font-semibold text-slate-900">
                        Your workspaces
                    </h2>
                    {workspaces.length > 0 && (
                        <Link href={route('portal.workspaces.index')} className="text-sm font-semibold text-indigo-700 hover:underline">
                            View all workspaces
                        </Link>
                    )}
                </div>
                {workspaces.length > 0 ? (
                    <div className="grid gap-4 lg:grid-cols-2">
                        {workspaces.map((workspace) => (
                            <WorkspaceCard key={workspace.id} workspace={workspace} canManageBilling={canManageBilling} />
                        ))}
                    </div>
                ) : (
                    <div className="rounded-xl border border-slate-200 bg-white p-8 text-center">
                        <p className="font-semibold text-slate-900">No workspaces yet</p>
                        <p className="mb-4 mt-1 text-sm text-slate-600">
                            {canCreateWorkspace ? 'Create your first PromptBot workspace.' : 'Ask your account owner for workspace access.'}
                        </p>
                        {createWorkspace}
                    </div>
                )}
            </section>
            <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                {cards.map(([label, value, Icon, monetary]) => (
                    <div key={label} className="rounded-lg border border-slate-200 bg-white px-4 py-3">
                        <div className="flex items-center justify-between gap-2">
                            <p className="text-sm font-medium text-slate-600">{label}</p>
                            <Icon className="h-4 w-4 text-slate-500" aria-hidden="true" />
                        </div>
                        <div className="mt-2 text-xl font-semibold text-slate-950">
                            {monetary ? <Money value={value} currency={portal.activeAccount.default_currency} /> : value}
                        </div>
                    </div>
                ))}
            </div>
            <div className="mt-6 grid gap-4 lg:grid-cols-3">
                <Panel title="Recent activity">
                    {recentActivity.length ? (
                        recentActivity.map((activity) => (
                            <div key={activity.id} className="border-l-2 border-indigo-200 py-2 pl-3">
                                <p className="text-sm font-medium text-slate-800">{activity.description || activity.event}</p>
                                <p className="mt-0.5 text-xs text-slate-500">{new Date(activity.created_at).toLocaleString()}</p>
                            </div>
                        ))
                    ) : (
                        <p className="text-sm text-slate-500">No recent account activity.</p>
                    )}
                </Panel>
                <Panel title="Recent invoices">
                    {recentInvoices.length ? (
                        recentInvoices.map((invoice) => (
                            <Link
                                key={invoice.id}
                                href={route('portal.billing.invoices.show', invoice.id)}
                                className="flex items-start justify-between gap-3 border-b py-3 last:border-0"
                            >
                                <div>
                                    <p className="text-sm font-semibold text-slate-800">{invoice.number}</p>
                                    <p className="text-xs text-slate-500">{invoice.issued_on || 'Draft'}</p>
                                </div>
                                <div className="text-right">
                                    <Money value={invoice.total} currency={invoice.currency} />
                                    <div className="mt-1">
                                        <StatusPill value={invoice.status} />
                                    </div>
                                </div>
                            </Link>
                        ))
                    ) : (
                        <p className="text-sm text-slate-500">No invoices yet.</p>
                    )}
                </Panel>
                <Panel title="Recent payments">
                    {recentPayments.length ? (
                        recentPayments.map((payment) => (
                            <div key={payment.id} className="flex items-start justify-between gap-3 border-b py-3 last:border-0">
                                <div className="min-w-0 break-words">
                                    <p className="text-sm font-semibold text-slate-800">{payment.provider_reference || payment.provider}</p>
                                    <p className="text-xs text-slate-500">{new Date(payment.created_at).toLocaleDateString()}</p>
                                </div>
                                <div className="text-right">
                                    <Money value={payment.amount} currency={payment.currency} />
                                    <div className="mt-1">
                                        <StatusPill value={payment.status} />
                                    </div>
                                </div>
                            </div>
                        ))
                    ) : (
                        <p className="text-sm text-slate-500">No payments yet.</p>
                    )}
                </Panel>
            </div>
        </PortalLayout>
    );
}
