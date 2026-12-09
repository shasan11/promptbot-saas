import KnowledgeShell from '@/Components/Knowledge/KnowledgeShell';
import { SectionCard } from '@/Components/UI/Card';
import EmptyState from '@/Components/UI/EmptyState';
import FormField from '@/Components/UI/FormField';
import Button from '@/Components/UI/Button';
import Markdown from '@/Components/UI/Markdown';
import Select from '@/Components/UI/Select';
import Switch from '@/Components/UI/Switch';
import { Link, usePage } from '@inertiajs/react';
import { ChevronDown, FileText, FlaskConical, Loader2, Search, Sparkles } from 'lucide-react';
import { useState } from 'react';

/**
 * The Retrieval Playground.
 *
 * Runs a query through exactly the same permission-filtered retrieval path an
 * AI agent uses, and shows what would be handed to the model — before anything
 * is connected to a customer conversation.
 */
export default function RetrievalPlayground({ bases, collections, modes, defaults, canDebug }) {
    const page = usePage();
    const params = new window.URLSearchParams((page.url || '').split('?')[1] || '');
    const requestedBase = params.get('knowledge_base') || '';
    const aiSetup = params.get('ai_setup') === '1';
    const permissions = page.props.auth?.permissions || [];
    const [query, setQuery] = useState('');
    const [selectedBase, setSelectedBase] = useState(bases.some((base) => base.uuid === requestedBase) ? requestedBase : '');
    const [collection, setCollection] = useState('');
    const [mode, setMode] = useState(defaults.mode);
    const [topK, setTopK] = useState(defaults.top_k);
    const [threshold, setThreshold] = useState(defaults.similarity_threshold);
    const [rerank, setRerank] = useState(Boolean(defaults.rerank));
    const [generateAnswer, setGenerateAnswer] = useState(true);
    const [debug, setDebug] = useState(false);
    const [showControls, setShowControls] = useState(false);

    const [running, setRunning] = useState(false);
    const [result, setResult] = useState(null);
    const [error, setError] = useState(null);

    const availableCollections = collections.filter(
        (item) => !selectedBase || String(item.knowledge_base_id) === String(bases.find((b) => b.uuid === selectedBase)?.id)
    );

    const run = async (event) => {
        event.preventDefault();

        if (!query.trim()) return;

        setRunning(true);
        setError(null);

        try {
            const response = await fetch(route('tenant.admin.knowledge.playground.retrieve'), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify({
                    query,
                    knowledge_bases: selectedBase ? [selectedBase] : [],
                    collection_ids: collection ? [Number(collection)] : [],
                    mode,
                    top_k: Number(topK),
                    similarity_threshold: Number(threshold),
                    rerank,
                    generate_answer: generateAnswer,
                    debug: canDebug && debug,
                }),
            });

            const payload = await response.json();

            if (!response.ok) {
                setError(payload.message || 'Retrieval failed. Try again.');
                setResult(null);
                return;
            }

            setResult(payload);
        } catch {
            setError('Could not reach the server. Check your connection and try again.');
        } finally {
            setRunning(false);
        }
    };

    if (!bases.length) {
        return (
            <KnowledgeShell title="Test your AI knowledge" description="See what your AI would answer before connecting it to customers.">
                <EmptyState
                    icon={FlaskConical}
                    title="No knowledge bases to test against"
                    description="Create a knowledge base and add at least one source, then come back here to see exactly what your agents would retrieve."
                    action={(
                        <Link href={route('tenant.admin.knowledge.bases.index')} className="rounded-md bg-brand-600 px-3 py-2 text-sm font-semibold text-white shadow-soft transition-colors hover:bg-brand-700">
                            Go to knowledge bases
                        </Link>
                    )}
                />
            </KnowledgeShell>
        );
    }

    return (
        <KnowledgeShell
            title="Test your AI knowledge"
            description="Ask a question the way a customer would, and see exactly which knowledge your agents would use to answer it."
        >
            <div className="grid gap-6 lg:grid-cols-[340px_1fr]">
                <SectionCard title="Ask as a customer would" description="We’ll show the answer and exactly what supports it.">
                    <form onSubmit={run} className="space-y-4">
                        <FormField label="Question" required id="pg-query">
                            <textarea
                                id="pg-query"
                                rows={3}
                                value={query}
                                onChange={(event) => setQuery(event.target.value)}
                                placeholder="How long is our refund period?"
                                className="block w-full rounded-md border border-slate-300 px-3 py-2 text-sm shadow-soft placeholder:text-slate-400 focus:border-navy-800 focus:outline-none focus:ring-2 focus:ring-navy-800"
                            />
                        </FormField>

                        <FormField label="Knowledge base" id="pg-base" hint="Leave blank to test all accessible knowledge.">
                            <Select id="pg-base" value={selectedBase} onChange={(event) => { setSelectedBase(event.target.value); setCollection(''); }}>
                                <option value="">All knowledge bases</option>
                                {bases.map((base) => <option key={base.uuid} value={base.uuid}>{base.name}</option>)}
                            </Select>
                        </FormField>

                        {availableCollections.length > 0 && showControls && (
                            <FormField label="Collection" id="pg-collection">
                                <Select id="pg-collection" value={collection} onChange={(event) => setCollection(event.target.value)}>
                                    <option value="">All collections</option>
                                    {availableCollections.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
                                </Select>
                            </FormField>
                        )}

                        <button type="button" onClick={() => setShowControls((value) => !value)} className="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-500 hover:text-slate-900">
                            <ChevronDown className={`h-3.5 w-3.5 transition-transform ${showControls ? 'rotate-180' : ''}`} aria-hidden="true" />
                            {showControls ? 'Hide advanced controls' : 'Advanced controls'}
                        </button>

                        {showControls && <div className="space-y-4 rounded-xl bg-slate-50 p-3">
                            <FormField label="Search mode" id="pg-mode" hint={modes.find((m) => m.value === mode)?.description}>
                                <Select id="pg-mode" value={mode} onChange={(event) => setMode(event.target.value)}>
                                    {modes.map((item) => <option key={item.value} value={item.value}>{item.label}</option>)}
                                </Select>
                            </FormField>
                            <div className="grid grid-cols-2 gap-3">
                                <FormField label="Results" id="pg-topk"><input id="pg-topk" type="number" min="1" max="50" value={topK} onChange={(event) => setTopK(event.target.value)} className="block h-10 w-full rounded-md border border-slate-300 px-3 text-sm shadow-soft focus:border-navy-800 focus:outline-none focus:ring-2 focus:ring-navy-800" /></FormField>
                                <FormField label="Min. score" id="pg-threshold"><input id="pg-threshold" type="number" step="0.05" min="0" max="1" value={threshold} onChange={(event) => setThreshold(event.target.value)} className="block h-10 w-full rounded-md border border-slate-300 px-3 text-sm shadow-soft focus:border-navy-800 focus:outline-none focus:ring-2 focus:ring-navy-800" /></FormField>
                            </div>
                            <div className="space-y-2">
                                <Switch checked={rerank} onChange={setRerank} label="Re-rank results" />
                                <Switch checked={generateAnswer} onChange={setGenerateAnswer} label="Preview grounded answer" />
                                {canDebug && <Switch checked={debug} onChange={setDebug} label="Show retrieval debug detail" />}
                            </div>
                        </div>}

                        <button
                            type="submit"
                            disabled={running || !query.trim()}
                            className="inline-flex w-full items-center justify-center gap-1.5 rounded-md bg-navy-900 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-navy-800 disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            {running ? <Loader2 className="h-4 w-4 animate-spin motion-reduce:animate-none" aria-hidden="true" /> : <Search className="h-4 w-4" aria-hidden="true" />}
                            {running ? 'Searching…' : generateAnswer ? 'Preview answer' : 'Find sources'}
                        </button>
                    </form>
                </SectionCard>

                <div className="min-w-0 space-y-4">
                    {error && (
                        <div className="rounded-md border border-rose-500/30 bg-rose-500/10 p-3 text-sm text-rose-700" role="alert">{error}</div>
                    )}

                    {!result && !error && (
                        <div className="flex min-h-80 flex-col items-center justify-center rounded-2xl border border-dashed border-slate-300 bg-gradient-to-b from-white to-slate-50 px-6 text-center">
                            <span className="flex h-12 w-12 items-center justify-center rounded-2xl bg-brand-100 text-brand-700"><Sparkles className="h-6 w-6" aria-hidden="true" /></span>
                            <h2 className="mt-4 text-lg font-bold text-slate-900">Ready when you are</h2>
                            <p className="mt-2 max-w-sm text-sm leading-6 text-slate-500">Ask a real customer question to preview the grounded answer your AI can give.</p>
                        </div>
                    )}

                    {result && (
                        <>
                            {result.zero_results ? (
                                <div className="rounded-2xl border border-amber-200 bg-amber-50 p-6 text-sm text-amber-900">
                                    <p className="text-base font-bold">Your AI needs more knowledge for this question.</p>
                                    <p className="mt-2 leading-6">Nothing reliable was found, so this question has been saved as a knowledge gap. Add a direct answer to close it.</p>
                                    <Link href={route('tenant.admin.knowledge.faqs.index', { knowledge_base: selectedBase || undefined, add: 1 })} className="mt-4 inline-flex rounded-lg bg-amber-900 px-3 py-2 text-xs font-semibold text-white hover:bg-amber-950">Create an answer</Link>
                                </div>
                            ) : (
                                <>
                                    {result.answer_preview && (
                                        <section className="overflow-hidden rounded-2xl border border-brand-200 bg-white shadow-soft">
                                            <div className="flex items-center gap-2 border-b border-brand-100 bg-brand-50 px-5 py-3 text-xs font-semibold text-brand-800"><Sparkles className="h-4 w-4" aria-hidden="true" /> Answer preview</div>
                                            <div className="p-5"><Markdown text={result.answer_preview.answer} className="text-sm leading-7 text-slate-700" /><p className="mt-4 text-xs font-medium text-slate-500">{result.answer_preview.note} · {result.answer_preview.confidence} confidence</p></div>
                                            {aiSetup && permissions.includes('ai.agents.view') && permissions.includes('ai.agents.manage') && (
                                                <div className="px-5 pb-5">
                                                    <Button href={route('tenant.admin.ai.agents.index', { draft_only: 1 })} variant="brand">Configure drafts</Button>
                                                </div>
                                            )}
                                        </section>
                                    )}
                                    <div className="flex flex-wrap items-center gap-2 text-xs text-slate-500"><FileText className="h-3.5 w-3.5" aria-hidden="true" /> Grounded in {result.results.length} source{result.results.length === 1 ? '' : 's'} · {result.timings?.total_ms ?? 0}ms</div>
                                    <ol className="space-y-3">
                                        {result.results.map((hit) => (
                                            <li key={hit.chunk_uuid} className="rounded-xl border border-slate-200 bg-white p-4 shadow-soft">
                                            <div className="flex items-start justify-between gap-3">
                                                <span className="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-navy-900 text-xs font-bold text-white">
                                                    {hit.rank}
                                                </span>
                                                <div className="min-w-0 flex-1">
                                                    <p className="whitespace-pre-wrap text-sm text-slate-700">{hit.content}</p>

                                                    <dl className="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-xs text-slate-500">
                                                        {hit.citation.document_title && (
                                                            <div><dt className="inline font-medium text-slate-600">Source: </dt><dd className="inline">{hit.citation.document_title}</dd></div>
                                                        )}
                                                        {hit.citation.page && (
                                                            <div><dt className="inline font-medium text-slate-600">Page: </dt><dd className="inline">{hit.citation.page}</dd></div>
                                                        )}
                                                        {hit.citation.section && (
                                                            <div><dt className="inline font-medium text-slate-600">Section: </dt><dd className="inline">{hit.citation.section}</dd></div>
                                                        )}
                                                        {hit.citation.url && (
                                                            <div className="min-w-0">
                                                                <dt className="inline font-medium text-slate-600">URL: </dt>
                                                                <dd className="inline break-all">{hit.citation.url}</dd>
                                                            </div>
                                                        )}
                                                    </dl>
                                                </div>
                                                <span className="shrink-0 rounded-md bg-emerald-500/10 px-2 py-1 text-xs font-bold text-emerald-700">
                                                    {hit.score.toFixed(3)}
                                                </span>
                                            </div>
                                            </li>
                                        ))}
                                    </ol>
                                </>
                            )}

                            {result.debug && (
                                <SectionCard title="Retrieval debug" description="Visible to knowledge administrators only.">
                                    <dl className="grid grid-cols-2 gap-3 text-xs sm:grid-cols-4">
                                        {[
                                            ['Semantic candidates', result.debug.semantic_candidates],
                                            ['Keyword candidates', result.debug.keyword_candidates],
                                            ['Threshold', result.debug.similarity_threshold],
                                            ['Knowledge bases searched', result.debug.scoped_knowledge_bases],
                                        ].map(([label, value]) => (
                                            <div key={label}>
                                                <dt className="font-semibold uppercase tracking-wide text-slate-400">{label}</dt>
                                                <dd className="mt-0.5 text-sm text-slate-800">{value}</dd>
                                            </div>
                                        ))}
                                    </dl>

                                    {result.debug.discarded?.length > 0 && (
                                        <div className="mt-4">
                                            <h3 className="text-xs font-semibold uppercase tracking-wide text-slate-400">Discarded candidates</h3>
                                            <ul className="mt-2 space-y-1.5">
                                                {result.debug.discarded.map((hit) => (
                                                    <li key={hit.chunk_uuid} className="flex items-baseline justify-between gap-3 text-xs">
                                                        <span className="min-w-0 flex-1 truncate text-slate-600">{hit.content}</span>
                                                        <span className="shrink-0 text-slate-400">
                                                            {hit.score.toFixed(3)} — {hit.exclusion_reason?.replaceAll('_', ' ')}
                                                        </span>
                                                    </li>
                                                ))}
                                            </ul>
                                        </div>
                                    )}

                                    <details className="mt-4">
                                        <summary className="cursor-pointer text-xs font-semibold text-slate-600">Context sent to the model</summary>
                                        <pre className="mt-2 max-h-96 overflow-auto rounded-md bg-slate-900 p-3 text-[11px] leading-relaxed text-slate-100">
                                            {result.debug.context}
                                        </pre>
                                    </details>
                                </SectionCard>
                            )}
                        </>
                    )}
                </div>
            </div>
        </KnowledgeShell>
    );
}
