import Badge from '@/Components/UI/Badge';
import Button from '@/Components/UI/Button';
import EmptyState from '@/Components/UI/EmptyState';
import AdministrationShell from '@/Components/Tenant/Administration/AdministrationShell';
import { Head, Link, usePage } from '@inertiajs/react';
import { Building2, ChevronRight, Layers, Plus, UserRound, Users } from 'lucide-react';

function count(value, singular, plural = `${singular}s`) {
    return `${value} ${value === 1 ? singular : plural}`;
}

export default function Index({ teams }) {
    const { auth } = usePage().props;
    const canCreate = auth?.permissions?.includes('teams.create');

    return (
        <AdministrationShell
            title="Teams"
            description="Groups that own conversations, tickets and routing."
            actions={canCreate && <Button href={route('tenant.admin.administration.teams.create')} variant="brand" size="sm" icon={Plus}>Create team</Button>}
        >
            <Head title="Teams" />

            {teams.length ? (
                <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                    {teams.map((team) => (
                        <Link
                            key={team.id}
                            href={route('tenant.admin.administration.teams.show', team.id)}
                            className="group relative flex flex-col overflow-hidden rounded-xl border border-slate-200 bg-white p-4 shadow-soft transition duration-200 hover:-translate-y-0.5 hover:border-brand-300 hover:shadow-soft-lg motion-reduce:transform-none"
                        >
                            {/* The team colour is the one thing that tells these cards apart at a glance. */}
                            <span
                                className="absolute inset-x-0 top-0 h-1"
                                style={{ backgroundColor: team.color || '#64748B' }}
                                aria-hidden="true"
                            />

                            <div className="flex items-start justify-between gap-3 pt-1">
                                <span
                                    className="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg text-white"
                                    style={{ backgroundColor: team.color || '#64748B' }}
                                >
                                    <Layers className="h-[18px] w-[18px]" strokeWidth={2} aria-hidden="true" />
                                </span>

                                {team.status !== 'active' && <Badge tone="neutral">Inactive</Badge>}
                            </div>

                            <div className="mt-3.5 flex items-center gap-2">
                                <h3 className="min-w-0 flex-1 truncate text-sm font-semibold text-slate-900 transition-colors group-hover:text-brand-700">
                                    {team.name}
                                </h3>
                                <ChevronRight className="h-4 w-4 shrink-0 text-slate-300 transition-transform group-hover:translate-x-0.5 group-hover:text-brand-500" aria-hidden="true" />
                            </div>

                            <dl className="mt-3 space-y-1.5 border-t border-slate-100 pt-3 text-[11px] text-slate-500">
                                <div className="flex items-center gap-1.5">
                                    <Users className="h-3.5 w-3.5 shrink-0 text-slate-400" aria-hidden="true" />
                                    <dd className="truncate">{count(team.members_count, 'member')}</dd>
                                </div>

                                <div className="flex items-center gap-1.5">
                                    <UserRound className="h-3.5 w-3.5 shrink-0 text-slate-400" aria-hidden="true" />
                                    <dd className="truncate">{team.lead?.name ? `Led by ${team.lead.name}` : 'No lead yet'}</dd>
                                </div>

                                <div className="flex items-center gap-1.5">
                                    <Building2 className="h-3.5 w-3.5 shrink-0 text-slate-400" aria-hidden="true" />
                                    <dd className="truncate">{team.department?.name || 'No department'}</dd>
                                </div>
                            </dl>
                        </Link>
                    ))}
                </div>
            ) : (
                <EmptyState
                    icon={Layers}
                    title="No teams yet"
                    description="Teams are who work lands on. Create one and channels can route straight to the right group."
                    action={canCreate && <Button href={route('tenant.admin.administration.teams.create')} variant="brand" icon={Plus}>Create team</Button>}
                />
            )}
        </AdministrationShell>
    );
}
