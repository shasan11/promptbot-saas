import AIShell from '@/Components/AI/AIShell';
import WorkspaceDirectory from '@/Components/Tenant/WorkspaceDirectory';
import { AI_SECTIONS } from '@/Components/AI/aiNavigation';
import StatCard from '@/Components/UI/StatCard';
import Badge from '@/Components/UI/Badge';
import { SectionCard } from '@/Components/UI/Card';
import EmptyState from '@/Components/UI/EmptyState';
import Button from '@/Components/UI/Button';
import { Link, usePage } from '@inertiajs/react';
import { Bot, CheckCircle2, Clock3, Cpu, PlayCircle, Sparkles, Zap } from 'lucide-react';

export default function Overview({ metrics, recentRuns, setup }) {
    const permissions = usePage().props.auth?.permissions || [];
    const can = (permission) => permissions.includes(permission);
    const steps = [
        can('ai.providers.view') && {
            label: 'Connect a provider', description: 'Choose a provider and test the connection.',
            href: route('tenant.admin.ai.providers.index'), done: setup.providerReady,
        },
        can('knowledge.view') && {
            label: 'Add a source', description: 'Upload a file, connect a website, or write an answer.',
            href: route('tenant.admin.knowledge.index'), done: setup.sourceReady,
        },
        can('knowledge.view') && can('knowledge.retrieval.test') && {
            label: 'Preview an answer', description: 'Try a customer question and check the sources.',
            href: route('tenant.admin.knowledge.playground.index', { ai_setup: 1 }),
        },
        can('ai.agents.view') && can('ai.agents.manage') && {
            label: 'Configure drafts', description: 'Create an agent that prepares replies for your team to review.',
            href: route('tenant.admin.ai.agents.index', { draft_only: 1 }),
        },
    ].filter(Boolean);
    const nextStep = steps.find((step) => !step.done);
    const successRate = metrics.runs_30d ? Math.round((metrics.successful_runs_30d / metrics.runs_30d) * 100) : null;
    return (
        <AIShell title="AI replies" description="Prepare replies using your support knowledge and review them in the Inbox.">
            {steps.length > 0 && metrics.active_agents === 0 && (
                <SectionCard title="Set up AI replies" className="mb-6">
                    <ol className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                        {steps.map(({ label, description, href, done }) => (
                            <li key={label} aria-current={nextStep?.label === label ? 'step' : undefined} className="flex flex-col items-start gap-2 rounded-lg border border-slate-200 p-4">
                                <p className="text-sm font-medium text-slate-600">{description}</p>
                                <Button className="mt-auto" href={href} variant={nextStep?.label === label ? 'brand' : 'secondary'} icon={done ? CheckCircle2 : undefined}>{label}</Button>
                            </li>
                        ))}
                    </ol>
                </SectionCard>
            )}
            <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <StatCard title="Configured providers" value={metrics.providers} icon={Cpu} tone="blue" />
                <StatCard title="Active agents" value={metrics.active_agents} icon={Bot} tone="emerald" />
                <StatCard title="Runs in 30 days" value={metrics.runs_30d} icon={PlayCircle} tone="slate" />
                <StatCard title="Success rate" value={successRate === null ? 'No data yet' : `${successRate}%`} icon={CheckCircle2} tone="emerald" />
                <StatCard title="Pending approvals" value={metrics.pending_approvals} icon={Clock3} tone={metrics.pending_approvals ? 'amber' : 'slate'} />
                <StatCard title="Pending suggestions" value={metrics.pending_suggestions} icon={Sparkles} tone="blue" />
                <StatCard title="Tokens in 30 days" value={metrics.tokens_30d.toLocaleString()} icon={Zap} tone="slate" />
            </div>
            <SectionCard title="Recent runs" description="The latest recorded executions in this workspace." className="mt-6"
                actions={can('ai.providers.view') && <Link className="text-sm font-semibold text-brand-700" href={route('tenant.admin.ai.providers.index')}>Manage providers</Link>}>
                {recentRuns.length ? <div className="overflow-x-auto"><table className="w-full text-left text-sm"><thead className="text-xs uppercase text-slate-400"><tr><th className="pb-3">Agent</th><th className="pb-3">Trigger</th><th className="pb-3">Status</th><th className="pb-3 text-right">Duration</th></tr></thead><tbody className="divide-y divide-slate-100">{recentRuns.map((run) => <tr key={run.public_uuid}><td className="py-3 font-medium text-slate-800">{run.agent || 'System'}</td><td className="py-3 text-slate-500">{run.trigger}</td><td className="py-3"><Badge tone={run.status === 'completed' ? 'success' : run.status === 'failed' ? 'danger' : 'neutral'}>{run.status}</Badge></td><td className="py-3 text-right text-slate-500">{run.duration_ms ? `${run.duration_ms} ms` : '—'}</td></tr>)}</tbody></table></div>
                    : <EmptyState icon={PlayCircle} title="No AI runs yet" description="Runs will appear after a configured agent or copilot action is executed." />}
            </SectionCard>
            <WorkspaceDirectory sections={AI_SECTIONS} heading="Everything in AI replies" className="mt-8" />
        </AIShell>
    );
}
