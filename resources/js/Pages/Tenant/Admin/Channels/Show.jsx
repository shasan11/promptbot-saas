import Badge from '@/Components/UI/Badge';
import Button from '@/Components/UI/Button';
import { SectionCard } from '@/Components/UI/Card';
import CopyButton from '@/Components/UI/CopyButton';
import ConfirmDialog from '@/Components/UI/ConfirmDialog';
import EngagementShell from '@/Components/Tenant/Engagement/EngagementShell';
import ChannelTypeIcon from '@/Components/Tenant/Channels/ChannelTypeIcon';
import { humanize } from '@/Lib/humanize';
import { Head, router, usePage } from '@inertiajs/react';
import { AlertTriangle, KeyRound, Lock, Pencil, ShieldCheck, Trash2 } from 'lucide-react';
import { useState } from 'react';

function Field({ label, children }) {
    return (
        <div className="min-w-0">
            <dt className="text-[11px] font-semibold uppercase tracking-[0.08em] text-slate-400">{label}</dt>
            <dd className="mt-1 truncate text-sm text-slate-800">{children}</dd>
        </div>
    );
}

/** A copyable value — the thing people actually come to this page for. */
function CopyField({ label, value, hint }) {
    return (
        <div>
            <p className="text-[11px] font-semibold uppercase tracking-[0.08em] text-slate-400">{label}</p>
            <div className="mt-1.5 flex items-start gap-2 rounded-lg border border-slate-200 bg-slate-50 p-2.5 font-mono text-xs">
                <span className="min-w-0 flex-1 break-all text-slate-700">{value}</span>
                <CopyButton value={value} />
            </div>
            {hint && <p className="mt-2 text-xs leading-5 text-slate-500">{hint}</p>}
        </div>
    );
}

function Notice({ tone = 'amber', title, children }) {
    const tones = {
        amber: 'border-amber-500/30 bg-amber-500/10 text-amber-700 dark:text-amber-300',
        brand: 'border-brand-500/30 bg-brand-500/10 text-brand-700 dark:text-brand-400',
    };

    return (
        <div className={`rounded-xl border p-4 ${tones[tone]}`}>
            {title && (
                <p className="flex items-center gap-2 text-sm font-semibold">
                    <AlertTriangle className="h-4 w-4 shrink-0" aria-hidden="true" />
                    {title}
                </p>
            )}
            <div className={title ? 'mt-2' : ''}>{children}</div>
        </div>
    );
}

export default function Show({ channel, adapter, embedUrl, inboundWebhookUrl }) {
    const { auth, flash } = usePage().props;
    const [removeOpen, setRemoveOpen] = useState(false);
    const permissions = auth?.permissions || [];
    const snippet = embedUrl ? `<script async src="${embedUrl}"></script>` : '';
    const remove = () => router.delete(route('tenant.admin.channels.destroy', channel.public_uuid), { onFinish: () => setRemoveOpen(false) });

    return (
        <EngagementShell
            title={
                <span className="inline-flex items-center gap-2.5">
                    <ChannelTypeIcon type={channel.type} size="sm" />
                    {channel.name}
                </span>
            }
            description={`${humanize(channel.type)} channel`}
            actions={
                <div className="flex items-center gap-2">
                    <Badge tone={channel.status === 'active' ? 'brand' : channel.status === 'disabled' ? 'danger' : 'warning'}>{humanize(channel.status)}</Badge>
                    {permissions.includes('channels.update') && <Button href={route('tenant.admin.channels.edit', channel.public_uuid)} variant="secondary" icon={Pencil}>Edit</Button>}
                    {permissions.includes('channels.delete') && <Button variant="danger" icon={Trash2} onClick={() => setRemoveOpen(true)}>Remove</Button>}
                </div>
            }
        >
            <Head title={channel.name} />

            {flash?.channel_secret && (
                <div className="mb-4">
                    <Notice title="Copy this signing secret now. It will not be shown again">
                        <div className="flex items-start gap-2 rounded-lg bg-white p-2.5 font-mono text-xs">
                            <span className="min-w-0 flex-1 break-all text-slate-700">{flash.channel_secret}</span>
                            <CopyButton value={flash.channel_secret} />
                        </div>
                    </Notice>
                </div>
            )}

            {adapter.configurationErrors.length > 0 && (
                <div className="mb-4">
                    <Notice title="This channel is not ready yet">
                        <p className="text-sm leading-6">{adapter.configurationErrors.join(' ')}</p>
                    </Notice>
                </div>
            )}

            <div className="grid gap-4 lg:grid-cols-2">
                <SectionCard title="Routing" description="Where conversations from this channel land.">
                    <dl className="grid grid-cols-2 gap-4">
                        <Field label="Team">{channel.team?.name || 'None'}</Field>
                        <Field label="Assignee">{channel.default_assignee?.name || 'Unassigned'}</Field>
                        <Field label="Business hours">{channel.business_hours?.name || 'Always open'}</Field>
                        <Field label="Credentials">
                            {channel.credential ? (
                                <span className="inline-flex items-center gap-1.5 text-emerald-700 dark:text-emerald-400">
                                    <ShieldCheck className="h-3.5 w-3.5" strokeWidth={2.25} />
                                    Encrypted · {humanize(channel.credential.status)}
                                </span>
                            ) : (
                                <span className="inline-flex items-center gap-1.5 text-slate-400">
                                    <Lock className="h-3.5 w-3.5" strokeWidth={2.25} />
                                    None stored
                                </span>
                            )}
                        </Field>
                    </dl>
                </SectionCard>

                <SectionCard title="What this channel can do" description="Message types and features available here.">
                    {adapter.capabilities.length ? (
                        <div className="flex flex-wrap gap-2">
                            {adapter.capabilities.map((capability) => (
                                <Badge key={capability}>{humanize(capability)}</Badge>
                            ))}
                        </div>
                    ) : (
                        <p className="text-sm text-slate-500">Nothing extra is available on this channel type.</p>
                    )}
                </SectionCard>

                {channel.email_settings && (
                    <SectionCard title="Email settings" description="The mailbox behind this channel, and where your provider should deliver mail.">
                        <dl className="grid gap-4 sm:grid-cols-2">
                            <Field label="Inbox">{channel.email_settings.inbox_address}</Field>
                            <Field label="Incoming">{humanize(channel.email_settings.incoming_provider)}</Field>
                            <Field label="Outgoing">{humanize(channel.email_settings.outgoing_provider)}</Field>
                            {channel.email_settings.incoming_provider === 'imap' && (
                                <Field label="Mailbox last checked">
                                    {channel.email_settings.imap_last_synced_at ? new Date(channel.email_settings.imap_last_synced_at).toLocaleString() : 'Not checked yet'}
                                </Field>
                            )}
                        </dl>

                        {channel.email_settings.incoming_provider === 'imap' && channel.email_settings.imap_last_error && (
                            <div role="alert" className="mt-4 flex gap-3 rounded-lg border border-rose-200 bg-rose-50 p-3 text-sm text-rose-800">
                                <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" />
                                <div className="min-w-0">
                                    <p className="font-semibold">The last mailbox check failed</p>
                                    <p className="mt-0.5 break-words text-rose-700">{channel.email_settings.imap_last_error}</p>
                                    <p className="mt-1 text-xs text-rose-700">New email will not arrive until this is fixed. Check the IMAP host, port, username and password.</p>
                                </div>
                            </div>
                        )}

                        <div className="mt-5">
                            <CopyField label="Inbound webhook" value={inboundWebhookUrl} />
                        </div>

                        {permissions.includes('channels.credentials.manage') && (
                            <Button
                                className="mt-3"
                                size="sm"
                                variant="secondary"
                                icon={KeyRound}
                                onClick={() => router.post(route('tenant.admin.channels.rotate-inbound-secret', channel.public_uuid))}
                            >
                                Rotate signing secret
                            </Button>
                        )}
                    </SectionCard>
                )}

                {['whatsapp', 'messenger', 'instagram', 'sms'].includes(channel.type) && (
                    <SectionCard
                        title={`${humanize(channel.type)} webhook`}
                        description={channel.type === 'sms'
                            ? 'Paste this URL into the Twilio Console, under this number\'s "A Message Comes In" setting.'
                            : "Paste this URL into Meta's webhook configuration for this product, along with the verify token you set when configuring this channel."}
                    >
                        <dl className="grid gap-4 sm:grid-cols-2">
                            {channel.type === 'whatsapp' && channel.whatsapp_settings && (
                                <>
                                    <Field label="Phone number ID">{channel.whatsapp_settings.phone_number_id}</Field>
                                    <Field label="WABA ID">{channel.whatsapp_settings.whatsapp_business_account_id || 'Not set'}</Field>
                                </>
                            )}
                            {channel.type === 'messenger' && channel.messenger_settings && (
                                <Field label="Page ID">{channel.messenger_settings.page_id}</Field>
                            )}
                            {channel.type === 'instagram' && channel.instagram_settings && (
                                <>
                                    <Field label="Instagram business account ID">{channel.instagram_settings.instagram_business_account_id}</Field>
                                    <Field label="Linked page ID">{channel.instagram_settings.page_id}</Field>
                                </>
                            )}
                            {channel.type === 'sms' && channel.sms_settings && (
                                <Field label="From number">{channel.sms_settings.from_number}</Field>
                            )}
                        </dl>

                        <div className="mt-5">
                            <CopyField label="Webhook callback URL" value={inboundWebhookUrl} />
                        </div>
                    </SectionCard>
                )}

                {channel.type === 'telegram' && (
                    <SectionCard title="Telegram" description="PromptBot registers this channel's webhook with Telegram automatically, so there is nothing to paste anywhere.">
                        {channel.telegram_settings?.bot_username ? (
                            <p className="flex items-center gap-2 text-sm font-medium text-emerald-600 dark:text-emerald-400">
                                <span className="h-2 w-2 rounded-full bg-emerald-500" aria-hidden="true" />
                                Connected as @{channel.telegram_settings.bot_username}
                            </p>
                        ) : (
                            <p className="text-sm text-slate-600">Not connected yet. Save a bot token and webhook secret to finish setup.</p>
                        )}
                    </SectionCard>
                )}

                {channel.web_chat_widget && (
                    <SectionCard title="Install website chat" description="Add your website to the allowed list, then paste the code into your site's HTML.">
                        {embedUrl ? (
                            <>
                                <div className="flex items-start gap-2 rounded-lg bg-navy-950 p-3 font-mono text-xs text-slate-100">
                                    <code className="min-w-0 flex-1 break-all">{snippet}</code>
                                    <CopyButton value={snippet} />
                                </div>
                                {permissions.includes('channels.update') && (
                                    <Button href={route('tenant.admin.channels.edit', channel.public_uuid) + '#widget-allowed-origins'} className="mt-3" size="sm" variant="secondary" icon={Pencil}>Edit allowed websites</Button>
                                )}
                            </>
                        ) : (
                            <Notice title="This widget is not publicly available">
                                <p className="text-xs leading-5">
                                    Set the channel status to Active before copying the embed script. Draft and disabled channels intentionally return an unavailable response.
                                </p>
                                {permissions.includes('channels.update') && (
                                    <Button href={route('tenant.admin.channels.edit', channel.public_uuid)} className="mt-3" size="sm" variant="secondary" icon={Pencil}>
                                        Review and activate
                                    </Button>
                                )}
                            </Notice>
                        )}
                    </SectionCard>
                )}
            </div>

            <ConfirmDialog
                open={removeOpen}
                title={`Remove ${channel.name}?`}
                confirmLabel="Remove channel"
                variant="danger"
                onCancel={() => setRemoveOpen(false)}
                onConfirm={remove}
            >
                Existing conversation history will be kept, but this channel will stop receiving new customer messages.
            </ConfirmDialog>
        </EngagementShell>
    );
}
