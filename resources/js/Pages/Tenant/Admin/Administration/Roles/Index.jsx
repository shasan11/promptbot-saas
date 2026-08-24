import Badge from '@/Components/UI/Badge';
import Button from '@/Components/UI/Button';
import ConfirmDialog from '@/Components/UI/ConfirmDialog';
import DropdownMenu from '@/Components/UI/DropdownMenu';
import EmptyState from '@/Components/UI/EmptyState';
import AdministrationShell from '@/Components/Tenant/Administration/AdministrationShell';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { KeyRound, Pencil, Plus, Shield, Trash2, Users } from 'lucide-react';
import { useState } from 'react';

function count(value, singular, plural = `${singular}s`) {
    return `${value} ${value === 1 ? singular : plural}`;
}

export default function Index({ roles }) {
    const { auth } = usePage().props;
    const canCreate = auth?.permissions?.includes('roles.create');
    const canEdit = auth?.permissions?.includes('roles.update');
    const [deleting, setDeleting] = useState(null);

    return (
        <AdministrationShell
            title="Roles & permissions"
            description="What each role can see and do across the workspace."
            actions={canCreate && <Button href={route('tenant.admin.administration.roles.create')} variant="brand" size="sm" icon={Plus}>Create role</Button>}
            flush={roles.length > 0}
        >
            <Head title="Roles & permissions" />

            {roles.length ? (
                <ul className="divide-y divide-slate-100">
                    {roles.map((role) => (
                        <li key={role.id} className="group flex items-center gap-3 px-4 py-3.5 transition-colors hover:bg-slate-50 sm:px-5">
                            <span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-brand-500/10 text-brand-600 dark:text-brand-400">
                                <Shield className="h-[18px] w-[18px]" strokeWidth={2} aria-hidden="true" />
                            </span>

                            <div className="min-w-0 flex-1">
                                <div className="flex flex-wrap items-center gap-2">
                                    {canEdit ? (
                                        <Link
                                            href={route('tenant.admin.administration.roles.edit', role.id)}
                                            className="truncate text-sm font-semibold text-slate-900 transition-colors group-hover:text-brand-700"
                                        >
                                            {role.label || role.name}
                                        </Link>
                                    ) : (
                                        <span className="truncate text-sm font-semibold text-slate-900">{role.label || role.name}</span>
                                    )}

                                    {role.is_protected && <Badge tone="info">Built in</Badge>}
                                </div>

                                <p className="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-slate-500">
                                    <span className="flex items-center gap-1.5">
                                        <Users className="h-3.5 w-3.5 text-slate-400" aria-hidden="true" />
                                        {count(role.users_count, 'person', 'people')}
                                    </span>
                                    <span className="flex items-center gap-1.5">
                                        <KeyRound className="h-3.5 w-3.5 text-slate-400" aria-hidden="true" />
                                        {count(role.permissions_count, 'permission')}
                                    </span>
                                </p>
                            </div>

                            <DropdownMenu
                                items={[
                                    { label: 'Edit role', icon: Pencil, onClick: () => router.visit(route('tenant.admin.administration.roles.edit', role.id)) },
                                    ...(role.is_protected ? [] : [{ label: 'Delete role', icon: Trash2, danger: true, onClick: () => setDeleting(role) }]),
                                ]}
                            />
                        </li>
                    ))}
                </ul>
            ) : (
                <EmptyState
                    icon={Shield}
                    title="No roles yet"
                    description="A role is a bundle of permissions you hand to people, so you set access once instead of per teammate."
                    action={canCreate && <Button href={route('tenant.admin.administration.roles.create')} variant="brand" icon={Plus}>Create role</Button>}
                />
            )}

            <ConfirmDialog
                open={!!deleting}
                title={`Delete "${deleting?.label || deleting?.name}"?`}
                variant="danger"
                confirmLabel="Delete role"
                onCancel={() => setDeleting(null)}
                onConfirm={() => {
                    router.delete(route('tenant.admin.administration.roles.destroy', deleting.id), { preserveScroll: true });
                    setDeleting(null);
                }}
            >
                Roles with people assigned cannot be deleted. Move those people to another role first.
            </ConfirmDialog>
        </AdministrationShell>
    );
}
