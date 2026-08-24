import Badge from '@/Components/UI/Badge';
import Button from '@/Components/UI/Button';
import ConfirmDialog from '@/Components/UI/ConfirmDialog';
import DropdownMenu from '@/Components/UI/DropdownMenu';
import EmptyState from '@/Components/UI/EmptyState';
import AdministrationShell from '@/Components/Tenant/Administration/AdministrationShell';
import { Head, router, usePage } from '@inertiajs/react';
import { Clock, Globe2, Pencil, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';

const DAYS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

/** One chip per working day, which reads far faster than a run-on string. */
function byDay(intervals) {
    const map = {};

    intervals.forEach((interval) => {
        map[interval.day_of_week] = (map[interval.day_of_week] || [])
            .concat(`${interval.starts_at.slice(0, 5)}–${interval.ends_at.slice(0, 5)}`);
    });

    return Object.entries(map).map(([day, times]) => ({ day: DAYS[day].slice(0, 3), times: times.join(', ') }));
}

export default function Index({ policies }) {
    const { auth } = usePage().props;
    const canCreate = auth?.permissions?.includes('workspace.manage_business_hours');
    const [deleting, setDeleting] = useState(null);

    return (
        <AdministrationShell
            title="Business hours"
            description="When your team is available. SLA timers only run during these hours."
            actions={canCreate && <Button href={route('tenant.admin.administration.business-hours.create')} variant="brand" size="sm" icon={Plus}>Create policy</Button>}
            flush={policies.length > 0}
        >
            <Head title="Business hours" />

            {policies.length ? (
                <ul className="divide-y divide-slate-100">
                    {policies.map((policy) => {
                        const days = byDay(policy.intervals);

                        return (
                            <li key={policy.id} className="flex items-start gap-3 px-4 py-4 transition-colors hover:bg-slate-50 sm:px-5">
                                <span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-brand-500/10 text-brand-600 dark:text-brand-400">
                                    <Clock className="h-[18px] w-[18px]" strokeWidth={2} aria-hidden="true" />
                                </span>

                                <div className="min-w-0 flex-1">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <span className="truncate text-sm font-semibold text-slate-900">{policy.name}</span>
                                        {policy.is_default && <Badge tone="info">Default</Badge>}
                                        {policy.status !== 'active' && <Badge tone="neutral">Inactive</Badge>}
                                    </div>

                                    <p className="mt-1 flex items-center gap-1.5 text-xs text-slate-500">
                                        <Globe2 className="h-3.5 w-3.5 text-slate-400" aria-hidden="true" />
                                        {policy.timezone}
                                    </p>

                                    {days.length ? (
                                        <div className="mt-2 flex flex-wrap gap-1.5">
                                            {days.map((entry) => (
                                                <span key={entry.day} className="rounded-md bg-slate-100 px-2 py-1 text-[11px] font-medium text-slate-600">
                                                    <span className="text-slate-400">{entry.day}</span> {entry.times}
                                                </span>
                                            ))}
                                        </div>
                                    ) : (
                                        <p className="mt-2 text-[11px] text-slate-400">No working hours set, so this policy never counts as open.</p>
                                    )}
                                </div>

                                <DropdownMenu
                                    items={[
                                        { label: 'Edit policy', icon: Pencil, onClick: () => router.visit(route('tenant.admin.administration.business-hours.edit', policy.id)) },
                                        ...(policy.is_default ? [] : [{ label: 'Delete policy', icon: Trash2, danger: true, onClick: () => setDeleting(policy) }]),
                                    ]}
                                />
                            </li>
                        );
                    })}
                </ul>
            ) : (
                <EmptyState
                    icon={Clock}
                    title="No business hours yet"
                    description="Set the hours your team actually works, and response targets stop counting nights and weekends against you."
                    action={canCreate && <Button href={route('tenant.admin.administration.business-hours.create')} variant="brand" icon={Plus}>Create policy</Button>}
                />
            )}

            <ConfirmDialog
                open={!!deleting}
                title={`Delete "${deleting?.name}"?`}
                variant="danger"
                confirmLabel="Delete policy"
                onCancel={() => setDeleting(null)}
                onConfirm={() => {
                    router.delete(route('tenant.admin.administration.business-hours.destroy', deleting.id), { preserveScroll: true });
                    setDeleting(null);
                }}
            >
                Any team using this policy will need a new one.
            </ConfirmDialog>
        </AdministrationShell>
    );
}
