import Badge from '@/Components/UI/Badge';
import Button from '@/Components/UI/Button';
import DropdownMenu from '@/Components/UI/DropdownMenu';
import EmptyState from '@/Components/UI/EmptyState';
import ConfirmDialog from '@/Components/UI/ConfirmDialog';
import AdministrationShell from '@/Components/Tenant/Administration/AdministrationShell';
import { Head, router, usePage } from '@inertiajs/react';
import { Building2, Pencil, Plus, Trash2, UserRound, Users } from 'lucide-react';
import { useState } from 'react';

function count(value, singular, plural = `${singular}s`) {
    return `${value} ${value === 1 ? singular : plural}`;
}

export default function Index({ departments }) {
    const { auth } = usePage().props;
    const canCreate = auth?.permissions?.includes('departments.create');
    const [deleting, setDeleting] = useState(null);

    return (
        <AdministrationShell
            title="Departments"
            description="The divisions your teams and people belong to."
            actions={canCreate && <Button href={route('tenant.admin.administration.departments.create')} variant="brand" size="sm" icon={Plus}>Create department</Button>}
            flush={departments.length > 0}
        >
            <Head title="Departments" />

            {departments.length ? (
                <ul className="divide-y divide-slate-100">
                    {departments.map((department) => (
                        <li key={department.id} className="flex items-center gap-3 px-4 py-3.5 transition-colors hover:bg-slate-50 sm:px-5">
                            <span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-slate-100 text-slate-500">
                                <Building2 className="h-[18px] w-[18px]" strokeWidth={2} aria-hidden="true" />
                            </span>

                            <div className="min-w-0 flex-1">
                                <div className="flex flex-wrap items-center gap-2">
                                    <span className="truncate text-sm font-semibold text-slate-900">{department.name}</span>
                                    {department.status !== 'active' && <Badge tone="neutral">Inactive</Badge>}
                                </div>

                                <p className="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-slate-500">
                                    <span className="flex items-center gap-1.5">
                                        <Users className="h-3.5 w-3.5 text-slate-400" aria-hidden="true" />
                                        {count(department.users_count, 'person', 'people')}
                                    </span>
                                    <span className="flex items-center gap-1.5">
                                        <UserRound className="h-3.5 w-3.5 text-slate-400" aria-hidden="true" />
                                        {department.head?.name ? `Led by ${department.head.name}` : 'No head yet'}
                                    </span>
                                </p>
                            </div>

                            <DropdownMenu
                                items={[
                                    { label: 'Edit department', icon: Pencil, onClick: () => router.visit(route('tenant.admin.administration.departments.edit', department.id)) },
                                    { label: 'Delete department', icon: Trash2, danger: true, onClick: () => setDeleting(department) },
                                ]}
                            />
                        </li>
                    ))}
                </ul>
            ) : (
                <EmptyState
                    icon={Building2}
                    title="No departments yet"
                    description="Departments mirror how your company is actually organised, and give teams somewhere to sit."
                    action={canCreate && <Button href={route('tenant.admin.administration.departments.create')} variant="brand" icon={Plus}>Create department</Button>}
                />
            )}

            <ConfirmDialog
                open={!!deleting}
                title={`Delete "${deleting?.name}"?`}
                variant="danger"
                confirmLabel="Delete department"
                onCancel={() => setDeleting(null)}
                onConfirm={() => {
                    router.delete(route('tenant.admin.administration.departments.destroy', deleting.id), { preserveScroll: true });
                    setDeleting(null);
                }}
            >
                Departments with people in them cannot be deleted. Move those people somewhere else first.
            </ConfirmDialog>
        </AdministrationShell>
    );
}
