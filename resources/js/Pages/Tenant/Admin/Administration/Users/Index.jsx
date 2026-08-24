import Avatar from '@/Components/UI/Avatar';
import Badge from '@/Components/UI/Badge';
import Button from '@/Components/UI/Button';
import DropdownMenu from '@/Components/UI/DropdownMenu';
import EmptyState from '@/Components/UI/EmptyState';
import Pagination from '@/Components/UI/Pagination';
import SearchInput from '@/Components/UI/SearchInput';
import Select from '@/Components/UI/Select';
import AdministrationShell from '@/Components/Tenant/Administration/AdministrationShell';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { Eye, Plus, ShieldOff, ShieldCheck, UserCog, Users as UsersIcon } from 'lucide-react';
import { useState } from 'react';

const statusTone = { active: 'brand', invited: 'info', suspended: 'danger', deactivated: 'neutral', expired: 'neutral' };

function humanize(value) {
    const text = String(value ?? '').replaceAll('_', ' ').trim();

    return text ? text[0].toUpperCase() + text.slice(1) : '';
}

/** "3d ago" tells you more about an account than a date does. */
function lastSeen(value) {
    if (!value) return 'Never signed in';

    const minutes = Math.round((Date.now() - new Date(value).getTime()) / 60000);

    if (minutes < 60) return 'Active just now';
    if (minutes < 60 * 24) return `${Math.round(minutes / 60)}h ago`;
    if (minutes < 60 * 24 * 30) return `${Math.round(minutes / 1440)}d ago`;

    return new Date(value).toLocaleDateString([], { day: 'numeric', month: 'short', year: 'numeric' });
}

export default function Index({ users, roles, departments, filters }) {
    const { auth } = usePage().props;
    const canCreate = auth?.permissions?.includes('users.create');
    const [search, setSearch] = useState(filters.search || '');
    const [status, setStatus] = useState(filters.status || '');
    const [role, setRole] = useState(filters.role || '');
    const [department, setDepartment] = useState(filters.department || '');

    const applyFilters = (next = {}) => {
        router.get(
            route('tenant.admin.administration.users.index'),
            { search, status, role, department, ...next },
            { preserveState: true, preserveScroll: true },
        );
    };

    const total = users.total ?? users.data.length;

    const toolbar = (
        <div className="flex flex-col gap-2 lg:flex-row lg:items-center">
            <form
                onSubmit={(event) => { event.preventDefault(); applyFilters(); }}
                className="min-w-0 flex-1"
            >
                <SearchInput
                    value={search}
                    onChange={setSearch}
                    onClear={() => { setSearch(''); applyFilters({ search: '' }); }}
                    placeholder="Search by name or email"
                    className="w-full lg:max-w-xs"
                />
            </form>

            <div className="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:flex lg:shrink-0">
                <Select
                    value={status}
                    onChange={(event) => { setStatus(event.target.value); applyFilters({ status: event.target.value }); }}
                    className="w-full lg:w-36"
                >
                    <option value="">All statuses</option>
                    <option value="active">Active</option>
                    <option value="invited">Invited</option>
                    <option value="suspended">Suspended</option>
                    <option value="deactivated">Deactivated</option>
                </Select>

                <Select
                    value={role}
                    onChange={(event) => { setRole(event.target.value); applyFilters({ role: event.target.value }); }}
                    className="w-full lg:w-40"
                >
                    <option value="">All roles</option>
                    {roles.map((item) => <option key={item.id} value={item.id}>{item.label || item.name}</option>)}
                </Select>

                <Select
                    value={department}
                    onChange={(event) => { setDepartment(event.target.value); applyFilters({ department: event.target.value }); }}
                    className="w-full lg:w-40"
                >
                    <option value="">All departments</option>
                    {departments.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
                </Select>
            </div>
        </div>
    );

    return (
        <AdministrationShell
            title="Users"
            description={total === 1 ? '1 person has access to this workspace.' : `${total} people have access to this workspace.`}
            actions={canCreate && <Button href={route('tenant.admin.administration.users.create')} variant="brand" size="sm" icon={Plus}>Add user</Button>}
            toolbar={toolbar}
            flush
        >
            <Head title="Users" />

            {users.data.length ? (
                <>
                    <div className="overflow-x-auto">
                        <table className="min-w-full text-sm">
                            <thead>
                                <tr className="border-b border-slate-100 bg-slate-50">
                                    <th className="px-4 py-2.5 text-left text-[11px] font-semibold uppercase tracking-[0.08em] text-slate-500 sm:px-5">Person</th>
                                    <th className="hidden px-4 py-2.5 text-left text-[11px] font-semibold uppercase tracking-[0.08em] text-slate-500 lg:table-cell">Department</th>
                                    <th className="hidden px-4 py-2.5 text-left text-[11px] font-semibold uppercase tracking-[0.08em] text-slate-500 md:table-cell">Roles</th>
                                    <th className="px-4 py-2.5 text-left text-[11px] font-semibold uppercase tracking-[0.08em] text-slate-500">Status</th>
                                    <th className="hidden px-4 py-2.5 text-left text-[11px] font-semibold uppercase tracking-[0.08em] text-slate-500 sm:table-cell">Last active</th>
                                    <th className="px-4 py-2.5" />
                                </tr>
                            </thead>

                            <tbody className="divide-y divide-slate-100">
                                {users.data.map((user) => (
                                    <tr key={user.id} className="group transition-colors hover:bg-slate-50">
                                        <td className="px-4 py-3 sm:px-5">
                                            <Link
                                                href={route('tenant.admin.administration.users.show', user.id)}
                                                className="flex min-w-0 items-center gap-2.5"
                                            >
                                                <Avatar name={user.name} size="sm" />

                                                <span className="min-w-0">
                                                    <span className="block truncate font-semibold text-slate-900 transition-colors group-hover:text-brand-700">
                                                        {user.name}
                                                    </span>
                                                    <span className="block truncate text-xs text-slate-500">{user.email}</span>
                                                </span>
                                            </Link>
                                        </td>

                                        <td className="hidden px-4 py-3 text-slate-600 lg:table-cell">
                                            {user.department?.name || <span className="text-slate-400">Not set</span>}
                                        </td>

                                        <td className="hidden px-4 py-3 md:table-cell">
                                            <div className="flex flex-wrap gap-1">
                                                {user.roles?.length
                                                    ? user.roles.map((item) => <Badge key={item.id} tone="neutral">{item.label || item.name}</Badge>)
                                                    : <span className="text-xs text-slate-400">No role</span>}
                                            </div>
                                        </td>

                                        <td className="px-4 py-3">
                                            <Badge tone={statusTone[user.status] || 'neutral'}>{humanize(user.status)}</Badge>
                                        </td>

                                        <td className="hidden whitespace-nowrap px-4 py-3 text-xs text-slate-500 sm:table-cell">
                                            {lastSeen(user.last_login_at)}
                                        </td>

                                        <td className="px-4 py-3 text-right">
                                            <DropdownMenu
                                                items={[
                                                    { label: 'View profile', icon: Eye, onClick: () => router.visit(route('tenant.admin.administration.users.show', user.id)) },
                                                    { label: 'Manage access', icon: UserCog, onClick: () => router.visit(`${route('tenant.admin.administration.users.show', user.id)}#access`) },
                                                    { divider: true },
                                                    user.status === 'suspended'
                                                        ? { label: 'Let them back in', icon: ShieldCheck, onClick: () => router.post(route('tenant.admin.administration.users.activate', user.id)) }
                                                        : { label: 'Suspend access', icon: ShieldOff, danger: true, onClick: () => router.post(route('tenant.admin.administration.users.suspend', user.id)) },
                                                ]}
                                            />
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>

                    <div className="border-t border-slate-100 px-4 py-3 sm:px-5">
                        <Pagination links={users.links} />
                    </div>
                </>
            ) : (
                <div className="p-5">
                    <EmptyState
                        icon={UsersIcon}
                        title={filters.search || filters.status || filters.role || filters.department ? 'Nobody matches those filters' : 'No one here yet'}
                        description={filters.search || filters.status || filters.role || filters.department
                            ? 'Try widening the search, or clear the filters to see everyone.'
                            : 'Invite your first teammate and give them the access they need.'}
                        action={canCreate && <Button href={route('tenant.admin.administration.users.create')} variant="brand" icon={Plus}>Add user</Button>}
                    />
                </div>
            )}
        </AdministrationShell>
    );
}
