import Badge from '@/Components/UI/Badge';
import Button from '@/Components/UI/Button';
import DropdownMenu from '@/Components/UI/DropdownMenu';
import EmptyState from '@/Components/UI/EmptyState';
import Pagination from '@/Components/UI/Pagination';
import AdministrationShell from '@/Components/Tenant/Administration/AdministrationShell';
import { Head, router, usePage } from '@inertiajs/react';
import { Mail, Plus, RefreshCw, UserPlus, XCircle } from 'lucide-react';

const tone = { pending: 'info', accepted: 'brand', expired: 'neutral', revoked: 'danger' };

function humanize(value) {
    const text = String(value ?? '').replaceAll('_', ' ').trim();

    return text ? text[0].toUpperCase() + text.slice(1) : '';
}

/** Whether an invite is still worth chasing, in words. */
function expiry(value, status) {
    if (!value) return '';

    const days = Math.ceil((new Date(value) - Date.now()) / 86400000);

    if (status !== 'pending') return new Date(value).toLocaleDateString([], { day: 'numeric', month: 'short' });
    if (days < 0) return 'Expired';
    if (days === 0) return 'Expires today';
    if (days === 1) return 'Expires tomorrow';

    return `Expires in ${days} days`;
}

export default function Index({ invitations }) {
    const { auth } = usePage().props;
    const canManage = auth?.permissions?.includes('invitations.create');
    const pending = invitations.data.filter((invite) => invite.status === 'pending').length;

    return (
        <AdministrationShell
            title="Invitations"
            description={pending
                ? `${pending === 1 ? '1 invitation is' : `${pending} invitations are`} still waiting to be accepted.`
                : 'People you have invited to join this workspace.'}
            actions={canManage && <Button href={route('tenant.admin.administration.invitations.create')} variant="brand" size="sm" icon={Plus}>Invite someone</Button>}
            flush
        >
            <Head title="Invitations" />

            {invitations.data.length ? (
                <>
                    <div className="overflow-x-auto">
                        <table className="min-w-full text-sm">
                            <thead>
                                <tr className="border-b border-slate-100 bg-slate-50">
                                    <th className="px-4 py-2.5 text-left text-[11px] font-semibold uppercase tracking-[0.08em] text-slate-500 sm:px-5">Who</th>
                                    <th className="hidden px-4 py-2.5 text-left text-[11px] font-semibold uppercase tracking-[0.08em] text-slate-500 md:table-cell">Invited by</th>
                                    <th className="px-4 py-2.5 text-left text-[11px] font-semibold uppercase tracking-[0.08em] text-slate-500">Status</th>
                                    <th className="hidden px-4 py-2.5 text-left text-[11px] font-semibold uppercase tracking-[0.08em] text-slate-500 sm:table-cell">Expiry</th>
                                    <th className="px-4 py-2.5" />
                                </tr>
                            </thead>

                            <tbody className="divide-y divide-slate-100">
                                {invitations.data.map((invite) => (
                                    <tr key={invite.id} className="transition-colors hover:bg-slate-50">
                                        <td className="px-4 py-3 sm:px-5">
                                            <div className="flex min-w-0 items-center gap-2.5">
                                                <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-slate-100 text-slate-500">
                                                    <Mail className="h-4 w-4" strokeWidth={2} aria-hidden="true" />
                                                </span>

                                                <div className="min-w-0">
                                                    <div className="truncate font-semibold text-slate-900">{invite.email}</div>
                                                    {invite.name && <div className="truncate text-xs text-slate-500">{invite.name}</div>}
                                                </div>
                                            </div>
                                        </td>

                                        <td className="hidden px-4 py-3 text-slate-600 md:table-cell">
                                            {invite.inviter?.name || <span className="text-slate-400">Not recorded</span>}
                                        </td>

                                        <td className="px-4 py-3">
                                            <Badge tone={tone[invite.status] || 'neutral'}>{humanize(invite.status)}</Badge>
                                        </td>

                                        <td className="hidden whitespace-nowrap px-4 py-3 text-xs text-slate-500 sm:table-cell">
                                            {expiry(invite.expires_at, invite.status)}
                                        </td>

                                        <td className="px-4 py-3 text-right">
                                            {invite.status === 'pending' && canManage && (
                                                <DropdownMenu
                                                    items={[
                                                        { label: 'Send it again', icon: RefreshCw, onClick: () => router.post(route('tenant.admin.administration.invitations.resend', invite.id), {}, { preserveScroll: true }) },
                                                        { label: 'Cancel invitation', icon: XCircle, danger: true, onClick: () => router.post(route('tenant.admin.administration.invitations.revoke', invite.id), {}, { preserveScroll: true }) },
                                                    ]}
                                                />
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>

                    <div className="border-t border-slate-100 px-4 py-3 sm:px-5">
                        <Pagination links={invitations.links} />
                    </div>
                </>
            ) : (
                <div className="p-5">
                    <EmptyState
                        icon={UserPlus}
                        title="No invitations yet"
                        description="Send someone an invitation and they can set their own password when they accept."
                        action={canManage && <Button href={route('tenant.admin.administration.invitations.create')} variant="brand" icon={Plus}>Invite someone</Button>}
                    />
                </div>
            )}
        </AdministrationShell>
    );
}
