import Badge from '@/Components/UI/Badge';
import Button from '@/Components/UI/Button';
import Input from '@/Components/UI/Input';
import ReportsShell from '@/Components/Tenant/Reporting/ReportsShell';
import { Head, router } from '@inertiajs/react';
import { Sparkles } from 'lucide-react';
import { useState } from 'react';
import SavedReports, { SavedReportEditor } from './SavedReports';

export default function Index({ filters, metrics, byChannel, byStatus, agents, ai, savedReports, reportColumns, reportTimezone, canSaveReports }) {
    const [saveOpen, setSaveOpen] = useState(false);
    const cards = [
        ['Conversations', metrics.conversations],
        ['Tickets', metrics.tickets],
        ['Resolved conversations', metrics.resolved_conversations],
        ['Resolved tickets', metrics.resolved_tickets],
        ['First response', `${metrics.first_response_minutes.toFixed(1)} min`],
        ['CSAT', metrics.csat.toFixed(2)],
        ['SLA breaches', metrics.sla_breaches],
    ];
    const askAi = () =>
        router.post(
            route('tenant.admin.reports.ai-insight'),
            { from: String(filters.from).slice(0, 10), to: String(filters.to).slice(0, 10) },
            { preserveScroll: true },
        );
    return (
        <ReportsShell
            title="Support reporting"
            description="Volume, response times and workload across your support channels."
            actions={
                <div className="flex flex-wrap gap-2">
                    {canSaveReports && <Button variant="secondary" onClick={() => setSaveOpen(true)}>Save this view</Button>}
                    <a href={route('tenant.admin.reports.export', filters)}><Button variant="brand">Export CSV</Button></a>
                </div>
            }
        >
            <Head title="Reports" />
            {saveOpen && <SavedReportEditor filters={filters} columns={reportColumns} timezone={reportTimezone} close={() => setSaveOpen(false)} />}
            <form
                key={`${filters.from}:${filters.to}`}
                className="mb-5 flex flex-wrap gap-3"
                onSubmit={(e) => {
                    e.preventDefault();
                    router.get(
                        route('tenant.admin.reports.index'),
                        Object.fromEntries(new FormData(e.currentTarget)),
                        { preserveState: true },
                    );
                }}
            >
                <Input
                    type="date"
                    name="from"
                    aria-label="From date"
                    defaultValue={String(filters.from).slice(0, 10)}
                    className="w-44"
                />
                <Input
                    type="date"
                    name="to"
                    aria-label="To date"
                    defaultValue={String(filters.to).slice(0, 10)}
                    className="w-44"
                />
                <Button type="submit">Apply</Button>
            </form>
            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                {cards.map(([k, v]) => (
                    <article key={k} className="rounded-lg border bg-white p-4">
                        <p className="text-xs uppercase text-slate-400">{k}</p>
                        <p className="mt-1 text-2xl font-bold">{v}</p>
                    </article>
                ))}
            </div>
            {ai && (
                <section className="mt-6 rounded-lg border border-brand-100 bg-brand-50/40 p-5">
                    <div className="flex items-center justify-between gap-3">
                        <div className="flex items-center gap-2">
                            <Sparkles className="h-4 w-4 text-brand-600" />
                            <h2 className="text-sm font-bold text-brand-800">AI observations</h2>
                        </div>
                        <Button size="sm" variant="secondary" onClick={askAi}>
                            Explain this period
                        </Button>
                    </div>
                    <p className="mt-2 text-xs text-slate-500">
                        Derived only from the metrics shown above — never invented figures.
                    </p>
                    {ai.insight && (
                        <p className="mt-3 whitespace-pre-wrap rounded-md bg-white p-3 text-sm leading-5 text-slate-700">
                            {ai.insight.text}
                        </p>
                    )}
                </section>
            )}
            <div className="mt-6 grid gap-5 lg:grid-cols-3">
                <Breakdown title="By channel" rows={byChannel} />
                <Breakdown title="By status" rows={byStatus} />
                <Breakdown
                    title="Agent workload"
                    rows={agents.map((x) => ({ label: x.name, total: x.assigned }))}
                />
            </div>
            {canSaveReports && <SavedReports reports={savedReports} columns={reportColumns} timezone={reportTimezone} />}
        </ReportsShell>
    );
}
function Breakdown({ title, rows }) {
    const max = Math.max(1, ...rows.map((x) => x.total));
    return (
        <section className="rounded-lg border bg-white p-5">
            <h2 className="font-semibold">{title}</h2>
            <div className="mt-4 space-y-3">
                {rows.map((x) => (
                    <div key={x.label}>
                        <div className="flex justify-between text-sm">
                            <span>{x.label}</span>
                            <Badge tone="neutral">{x.total}</Badge>
                        </div>
                        <div className="mt-1 h-2 rounded bg-slate-100">
                            <div
                                className="h-2 rounded bg-brand-500"
                                style={{ width: `${(x.total / max) * 100}%` }}
                            />
                        </div>
                    </div>
                ))}
            </div>
        </section>
    );
}
