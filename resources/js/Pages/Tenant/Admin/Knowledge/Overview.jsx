import HealthSummary from '@/Components/Knowledge/HealthSummary';
import AddKnowledgeDialog from '@/Components/Knowledge/AddKnowledgeDialog';
import KnowledgeShell from '@/Components/Knowledge/KnowledgeShell';
import WorkspaceDirectory from '@/Components/Tenant/WorkspaceDirectory';
import { KNOWLEDGE_SECTIONS } from '@/Components/Knowledge/knowledgeNavigation';
import KnowledgeStatusBadge from '@/Components/Knowledge/KnowledgeStatusBadge';
import StatCard from '@/Components/UI/StatCard';
import { SectionCard } from '@/Components/UI/Card';
import EmptyState from '@/Components/UI/EmptyState';
import Button from '@/Components/UI/Button';
import { Link } from '@inertiajs/react';
import {
    AlertTriangle, ArrowRight, CheckCircle2, Database, FileText, FlaskConical, Library, Plus, Sparkles,
} from 'lucide-react';
import { useState } from 'react';

function formatBytes(bytes) {
    if (!bytes) return '0 B';
    const units = ['B', 'KB', 'MB', 'GB', 'TB'];
    const index = Math.min(units.length - 1, Math.floor(Math.log(bytes) / Math.log(1024)));

    return `${(bytes / 1024 ** index).toFixed(index === 0 ? 0 : 1)} ${units[index]}`;
}

function relativeTime(value) {
    if (!value) return 'Never';

    const seconds = Math.floor((Date.now() - new Date(value).getTime()) / 1000);

    if (seconds < 60) return 'Just now';
    if (seconds < 3600) return `${Math.floor(seconds / 60)} minutes ago`;
    if (seconds < 86400) return `${Math.floor(seconds / 3600)} hours ago`;

    return `${Math.floor(seconds / 86400)} days ago`;
}

export default function KnowledgeOverview({ stats, activity, gaps, bases, can }) {
    const [addOpen, setAddOpen] = useState(false);
    const attentionCount = (stats.health?.needs_attention || 0) + (stats.health?.failed || 0) + (stats.health?.outdated || 0);
    const ready = stats.active_sources > 0 && attentionCount === 0;

    return (
        <KnowledgeShell
            title="Knowledge"
            description="Teach your AI what it needs to know, keep it accurate, and test every answer before customers see it."
            actions={(
                <>
                    {can?.testRetrieval && (
                        <Link
                            href={route('tenant.admin.knowledge.playground.index')}
                            className="inline-flex items-center gap-1.5 rounded-md border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-700 shadow-soft transition-colors hover:bg-slate-50"
                        >
                            <FlaskConical className="h-4 w-4" aria-hidden="true" />
                            Test knowledge
                        </Link>
                    )}
                </>
            )}
        >
            <section className="relative overflow-hidden rounded-2xl border border-brand-200/70 bg-gradient-to-br from-white via-brand-50/70 to-blue-50 p-6 shadow-soft sm:p-8">
                <div className="absolute -right-16 -top-20 h-52 w-52 rounded-full bg-brand-200/30 blur-3xl" aria-hidden="true" />
                <div className="relative flex flex-col gap-6 lg:flex-row lg:items-center lg:justify-between">
                    <div className="flex items-start gap-4">
                        <span className={`flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl shadow-soft ${ready ? 'bg-emerald-600 text-white' : attentionCount ? 'bg-amber-500 text-white' : 'bg-brand-600 text-white'}`}>
                            {ready ? <CheckCircle2 className="h-6 w-6" aria-hidden="true" /> : attentionCount ? <AlertTriangle className="h-6 w-6" aria-hidden="true" /> : <Sparkles className="h-6 w-6" aria-hidden="true" />}
                        </span>
                        <div>
                            <p className="text-xs font-semibold uppercase tracking-[0.14em] text-brand-700">AI readiness</p>
                            <h2 className="mt-1 text-2xl font-bold tracking-tight text-slate-950">
                                {stats.active_sources === 0 ? 'Give your AI its first source' : attentionCount ? `${attentionCount} item${attentionCount === 1 ? '' : 's'} need attention` : 'Your AI knowledge is ready'}
                            </h2>
                            <p className="mt-2 max-w-xl text-sm leading-6 text-slate-600">
                                {stats.active_sources === 0
                                    ? 'Add a document, website, answer or article. We will prepare it and tell you when it is ready to use.'
                                    : `${stats.active_sources.toLocaleString()} sources are available · Last updated ${relativeTime(stats.last_synced_at).toLowerCase()}.`}
                            </p>
                        </div>
                    </div>
                    <div className="flex flex-wrap gap-2 lg:justify-end">
                        {stats.active_sources === 0 && can?.create && !bases?.length ? (
                            <Button href={route('tenant.admin.knowledge.bases.create')} variant="brand" icon={Plus}>Create your first knowledge base</Button>
                        ) : (
                            <Button variant="brand" icon={Plus} onClick={() => setAddOpen(true)}>Add knowledge</Button>
                        )}
                        {attentionCount > 0 && (
                            <Button href={route('tenant.admin.knowledge.failed.index')} variant="secondary" icon={ArrowRight}>Review issues</Button>
                        )}
                    </div>
                </div>
            </section>

            <div className="mt-5 grid gap-4 sm:grid-cols-3">
                <StatCard title="Ready sources" value={(stats.health?.healthy || 0).toLocaleString()} icon={Database} tone="emerald" />
                <StatCard title="Knowledge items" value={stats.indexed_documents.toLocaleString()} icon={FileText} tone="blue" />
                <StatCard title="Answer success" value={stats.retrieval_success_rate === null ? 'Not tested yet' : `${stats.retrieval_success_rate}%`} icon={FlaskConical} tone={stats.retrieval_success_rate !== null && stats.retrieval_success_rate < 80 ? 'amber' : 'emerald'} />
            </div>

            <div className="mt-6 grid gap-6 lg:grid-cols-3">
                <SectionCard title="Knowledge health" description="Where your sources stand right now." className="lg:col-span-2">
                    <HealthSummary health={stats.health} />
                </SectionCard>

                <SectionCard title="Unanswered questions" description="Questions your knowledge base could not answer.">
                    {gaps?.length ? (
                        <ul className="space-y-3">
                            {gaps.map((gap) => (
                                <li key={gap.uuid} className="text-sm">
                                    <p className="font-medium text-slate-800">“{gap.question}”</p>
                                    <p className="mt-0.5 text-xs text-slate-500">
                                        Asked {gap.occurrences}× · {gap.knowledge_base?.name || 'All knowledge bases'}
                                    </p>
                                </li>
                            ))}
                        </ul>
                    ) : (
                        <p className="text-sm text-slate-500">
                            Nothing yet. Questions your agents cannot answer will be collected here so you can turn them into FAQs.
                        </p>
                    )}
                </SectionCard>
            </div>

            <div className="mt-6 grid gap-6 lg:grid-cols-2">
                <SectionCard
                    title="Your knowledge bases"
                    actions={<Link href={route('tenant.admin.knowledge.bases.index')} className="text-sm font-semibold text-brand-700 hover:underline">View all</Link>}
                >
                    {bases?.length ? (
                        <ul className="divide-y divide-slate-100">
                            {bases.map((base) => (
                                <li key={base.uuid} className="flex items-center justify-between gap-3 py-3 first:pt-0 last:pb-0">
                                    <div className="min-w-0">
                                        <Link
                                            href={route('tenant.admin.knowledge.bases.show', base.uuid)}
                                            className="block truncate text-sm font-semibold text-slate-900 hover:text-brand-700"
                                        >
                                            {base.name}
                                        </Link>
                                        <p className="mt-0.5 text-xs text-slate-500">
                                            {base.source_count} sources · {base.document_count} documents · {base.chunk_count.toLocaleString()} chunks
                                        </p>
                                    </div>
                                    <KnowledgeStatusBadge status={base.status} />
                                </li>
                            ))}
                        </ul>
                    ) : (
                        <EmptyState
                            icon={Library}
                            title="No knowledge bases yet"
                            description="Create your first knowledge base to give your AI agents reliable information to answer from."
                            action={can?.create && (
                                <Link
                                    href={route('tenant.admin.knowledge.bases.create')}
                                    className="inline-flex items-center gap-1.5 rounded-md bg-brand-600 px-3 py-2 text-sm font-semibold text-white shadow-soft transition-colors hover:bg-brand-700"
                                >
                                    <Plus className="h-4 w-4" aria-hidden="true" />
                                    Create knowledge base
                                </Link>
                            )}
                        />
                    )}
                </SectionCard>

                <SectionCard title="Recent activity">
                    {activity?.length ? (
                        <ul className="divide-y divide-slate-100">
                            {activity.map((event, index) => (
                                <li key={index} className="flex items-start gap-3 py-3 first:pt-0 last:pb-0">
                                    <span
                                        aria-hidden="true"
                                        className={`mt-1.5 h-2 w-2 shrink-0 rounded-full ${
                                            event.level === 'error' ? 'bg-rose-500' : event.level === 'warning' ? 'bg-amber-500' : 'bg-emerald-500'
                                        }`}
                                    />
                                    <div className="min-w-0 flex-1">
                                        <p className="text-sm text-slate-700">
                                            {event.entity && <span className="font-medium text-slate-900">{event.entity}</span>}
                                            {event.entity ? ' — ' : ''}{event.message}
                                        </p>
                                        <p className="mt-0.5 text-xs text-slate-400">{relativeTime(event.created_at)}</p>
                                    </div>
                                    {event.document_uuid && (
                                        <Link
                                            href={route('tenant.admin.knowledge.documents.show', event.document_uuid)}
                                            className="shrink-0 text-xs font-semibold text-brand-700 hover:underline"
                                        >
                                            View
                                        </Link>
                                    )}
                                </li>
                            ))}
                        </ul>
                    ) : (
                        <p className="text-sm text-slate-500">Nothing has been processed yet.</p>
                    )}
                </SectionCard>
            </div>

            <details className="mt-6 rounded-xl border border-slate-200 bg-white px-5 py-4 text-sm shadow-soft">
                <summary className="cursor-pointer font-semibold text-slate-700">Technical details</summary>
                <dl className="mt-4 grid gap-4 border-t border-slate-100 pt-4 sm:grid-cols-2 lg:grid-cols-4">
                    {[
                        ['Knowledge bases', stats.knowledge_bases.toLocaleString()],
                        ['Search chunks', stats.total_chunks.toLocaleString()],
                        ['Storage used', formatBytes(stats.storage_bytes)],
                        ['Last synchronisation', relativeTime(stats.last_synced_at)],
                    ].map(([label, value]) => (
                        <div key={label}><dt className="text-xs text-slate-500">{label}</dt><dd className="mt-1 font-semibold text-slate-900">{value}</dd></div>
                    ))}
                </dl>
            </details>

            <AddKnowledgeDialog open={addOpen} onClose={() => setAddOpen(false)} />
            <WorkspaceDirectory sections={KNOWLEDGE_SECTIONS} heading="Everything in Knowledge" className="mt-8" />
        </KnowledgeShell>
    );
}
