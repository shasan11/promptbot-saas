import Pagination from '@/Components/UI/Pagination';
import EngagementShell from '@/Components/Tenant/Engagement/EngagementShell';
import Badge from '@/Components/UI/Badge';
import Button from '@/Components/UI/Button';
import EmptyState from '@/Components/UI/EmptyState';
import { Head, Link, usePage } from '@inertiajs/react';
import { Bot, ChevronRight, Gauge, MessageSquareText, Plus, ShieldCheck, Users } from 'lucide-react';

const toneLabel = { professional: 'Professional', friendly: 'Friendly', casual: 'Casual', empathetic: 'Empathetic', custom: 'Custom voice' };
const lengthLabel = { very_short: 'Very short', short: 'Short', balanced: 'Balanced', detailed: 'Detailed' };
// The single most consequential setting on a profile, and the one most worth
// seeing without opening it: it decides whether the bot may answer a business
// question it has no evidence for.
const knowledgeLabel = { off: 'No lookups', optional: 'Looks up when needed', required: 'Verified answers only' };

function escalationSummary(profile) {
    const rules = [];
    if (profile.escalate_on_request) rules.push('on request');
    if (profile.escalate_after_failures > 0) rules.push(`after ${profile.escalate_after_failures} unanswered`);
    if (profile.escalate_on_negative_sentiment) rules.push('when unhappy');
    if (profile.escalate_on_risk_flags) rules.push('on risk flags');

    return rules.length ? `Hands off ${rules.join(', ')}` : 'Never hands off automatically';
}

function Trait({ icon: Icon, children }) {
    return (
        <span className="inline-flex max-w-full items-center gap-1.5 rounded-md bg-slate-100 px-2 py-1 text-[11px] font-medium text-slate-600">
            <Icon className="h-3 w-3 shrink-0 text-slate-400" strokeWidth={2} aria-hidden="true" />
            <span className="truncate">{children}</span>
        </span>
    );
}

export default function Index({ profiles, defaults }) {
    const permissions = usePage().props.auth?.permissions || [];
    const total = profiles.total ?? profiles.data.length;

    return (
        <EngagementShell title="Bot profiles" flush>
            <Head title="Bot profiles" />

            <div className="flex flex-col gap-3 border-b border-slate-200 px-4 py-3.5 sm:flex-row sm:items-center sm:justify-between sm:px-5">
                <div className="min-w-0">
                    <h1 className="text-[15px] font-bold tracking-tight text-slate-900">Bot profiles</h1>
                    <p className="mt-0.5 max-w-2xl text-xs leading-5 text-slate-500">
                        How your bots speak, how much they say, and when they hand a conversation to a teammate.
                        {total > 0 && ` ${total === 1 ? '1 profile' : `${total} profiles`} in use.`}
                    </p>
                </div>

                {permissions.includes('channels.create') && (
                    <Button href={route('tenant.admin.bot-profiles.create')} variant="brand" size="sm" icon={Plus}>New profile</Button>
                )}
            </div>

            <div className="min-h-0 flex-1 p-4 sm:p-5">
                {profiles.data.length ? (
                    <div className="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                        {profiles.data.map((profile) => (
                            <Link
                                key={profile.public_uuid}
                                href={route('tenant.admin.bot-profiles.edit', profile.public_uuid)}
                                className="group flex flex-col rounded-xl border border-slate-200 bg-white p-4 shadow-soft transition duration-200 hover:-translate-y-0.5 hover:border-brand-300 hover:shadow-soft-lg motion-reduce:transform-none"
                            >
                                <div className="flex items-start justify-between gap-3">
                                    <span className="flex h-10 w-10 items-center justify-center rounded-lg bg-brand-500/10 text-brand-600 transition-colors group-hover:bg-brand-500/15 dark:text-brand-400">
                                        <Bot className="h-[18px] w-[18px]" strokeWidth={2} aria-hidden="true" />
                                    </span>

                                    {profile.is_default && <Badge tone="brand">Default</Badge>}
                                </div>

                                <div className="mt-3.5 flex items-center gap-2">
                                    <h2 className="min-w-0 flex-1 truncate text-sm font-semibold text-slate-900 transition-colors group-hover:text-brand-700">
                                        {profile.name}
                                    </h2>
                                    <ChevronRight className="h-4 w-4 shrink-0 text-slate-300 transition-transform group-hover:translate-x-0.5 group-hover:text-brand-500" aria-hidden="true" />
                                </div>

                                <div className="mt-2.5 flex flex-wrap gap-1.5">
                                    <Trait icon={MessageSquareText}>{toneLabel[profile.tone] || profile.tone}</Trait>
                                    <Trait icon={Gauge}>{lengthLabel[profile.response_length] || profile.response_length}</Trait>
                                    <Trait icon={ShieldCheck}>{knowledgeLabel[profile.knowledge_policy] || profile.knowledge_policy}</Trait>
                                </div>

                                <p className="mt-auto pt-4 text-[11px] leading-5 text-slate-500">
                                    <span className="block border-t border-slate-100 pt-3">
                                        {escalationSummary(profile)}{profile.escalation_team ? ` to ${profile.escalation_team.name}` : ''}.
                                    </span>
                                </p>

                                <p className="mt-1.5 flex items-center gap-1.5 text-[11px] text-slate-400">
                                    <Users className="h-3 w-3 shrink-0" aria-hidden="true" />
                                    {profile.channels_count === 1 ? '1 channel uses this' : `${profile.channels_count} channels use this`}
                                </p>
                            </Link>
                        ))}
                    </div>
                ) : (
                    <div className="flex min-h-[320px] items-center justify-center">
                        <EmptyState
                            icon={Bot}
                            title="Running on the built-in defaults"
                            description={`Right now every channel uses a ${defaults.tone} tone, ${defaults.response_length} answers, and hands off after ${defaults.escalate_after_failures} unanswered questions. Create a profile when you want something different.`}
                            action={permissions.includes('channels.create') && <Button href={route('tenant.admin.bot-profiles.create')} variant="brand" icon={Plus}>New profile</Button>}
                        />
                    </div>
                )}
            </div>

            {profiles.data.length > 0 && (
                <div className="border-t border-slate-200 bg-slate-50/50 px-4 py-3 sm:px-5">
                    <Pagination links={profiles.links} />
                </div>
            )}
        </EngagementShell>
    );
}
