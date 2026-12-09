import Button from '@/Components/UI/Button';
import FormField from '@/Components/UI/FormField';
import Input from '@/Components/UI/Input';
import Select from '@/Components/UI/Select';
import Textarea from '@/Components/UI/Textarea';
import EngagementShell from '@/Components/Tenant/Engagement/EngagementShell';
import ChannelTypeIcon from '@/Components/Tenant/Channels/ChannelTypeIcon';
import { humanize } from '@/Lib/humanize';
import { Head, useForm } from '@inertiajs/react';
import { AlertTriangle, Check, Lock } from 'lucide-react';

function ErrorSummary({ errors }) {
    const messages = Object.entries(errors);
    if (!messages.length) return null;

    return (
        <div id="channel-form-errors" role="alert" className="rounded-xl border border-rose-200 bg-rose-50 p-4">
            <div className="flex gap-3">
                <AlertTriangle className="mt-0.5 h-5 w-5 shrink-0 text-rose-500" />
                <div>
                    <h2 className="text-sm font-bold text-rose-800">Channel could not be saved</h2>
                    <p className="mt-1 text-xs text-rose-600">Review the highlighted configuration and try again.</p>
                    <ul className="mt-2 list-disc space-y-1 pl-4 text-xs text-rose-600">
                        {messages.map(([key, message]) => <li key={key}>{message}</li>)}
                    </ul>
                </div>
            </div>
        </div>
    );
}

/** A small pill marking a credential field as already saved — never the value itself, just that one exists. */
function SetBadge() {
    return (
        <span className="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-1.5 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-emerald-700 ring-1 ring-inset ring-emerald-600/20">
            <Check className="h-2.5 w-2.5" strokeWidth={3} />
            Set
        </span>
    );
}

/**
 * A credential input that tells the truth about what's already there without
 * ever showing the value: a "Set" badge and a masked placeholder when
 * `configured` is true, and — critically — no `required` demand in that
 * case, since re-typing an unchanged secret should never be mandatory.
 * `type="password"` fields get a dot placeholder; plain ones (a host, a
 * username) get worded placeholder text instead, since dots on a non-secret
 * field would misrepresent it as one.
 */
function SecretField({ label, configured, required, error, hint, type = 'text', ...inputProps }) {
    return (
        <FormField
            label={
                <span className="inline-flex items-center gap-1.5">
                    {label}
                    {configured && <SetBadge />}
                </span>
            }
            required={required && !configured}
            error={error}
            hint={hint ?? (configured ? 'Leave blank to keep the current value.' : undefined)}
        >
            <Input
                type={type}
                autoComplete={type === 'password' ? 'new-password' : 'off'}
                placeholder={configured ? (type === 'password' ? '••••••••••••••••' : 'Currently configured') : undefined}
                {...inputProps}
            />
        </FormField>
    );
}

/** A section card: icon, title, description, then a two-column field grid. `icon` is a rendered element, e.g. `<ChannelTypeIcon type="email" size="sm" />`. */
function Section({ icon, title, description, children }) {
    return (
        <section className="rounded-xl border border-slate-200 bg-white p-6 shadow-soft">
            <div className="mb-5 flex items-start gap-3 border-b border-slate-100 pb-4">
                {icon}
                <div>
                    <h2 className="text-sm font-bold text-slate-900">{title}</h2>
                    {description && <p className="mt-0.5 text-xs text-slate-500">{description}</p>}
                </div>
            </div>
            <div className="grid gap-5 md:grid-cols-2">{children}</div>
        </section>
    );
}

/** A visual sub-heading inside a section, for a credential group (SMTP vs IMAP, etc). */
function SubHeading({ children, hint }) {
    return (
        <div className="md:col-span-2 mt-1 border-t border-slate-100 pt-4">
            <h3 className="text-xs font-bold uppercase tracking-wide text-slate-500">{children}</h3>
            {hint && <p className="mt-1 text-xs text-slate-500">{hint}</p>}
        </div>
    );
}

export default function Form({ channel, selectedType, catalog, teams, users, businessHours, hasCredentials, credentialGroups, knowledgeBases = [], botProfiles = [] }) {
    const editing = Boolean(channel);
    const groups = credentialGroups ?? { smtp: false, imap: false, channel: hasCredentials };
    const email = channel?.email_settings || {};
    const widget = channel?.web_chat_widget || {};
    const whatsapp = channel?.whatsapp_settings || {};
    const messenger = channel?.messenger_settings || {};
    const instagram = channel?.instagram_settings || {};
    const sms = channel?.sms_settings || {};
    const form = useForm({
        type: channel?.type || selectedType,
        name: channel?.name || '',
        status: channel?.status || 'draft',
        team_id: channel?.team_id || '',
        default_assignee_id: channel?.default_assignee_id || '',
        business_hours_policy_id: channel?.business_hours_policy_id || '',
        bot_profile_id: channel?.bot_profile_id || '',
        auto_reply_enabled: channel?.auto_reply_enabled || false,
        signature: channel?.signature || '',
        email: {
            inbox_address: email.inbox_address || '',
            incoming_provider: email.incoming_provider || 'webhook',
            outgoing_provider: email.outgoing_provider || 'laravel_mail',
            from_name: email.from_name || '',
            reply_to_address: email.reply_to_address || '',
            imap_mailbox: email.imap_mailbox || 'INBOX',
        },
        credentials: {
            host: '', port: 587, username: '', password: '', encryption: 'tls',
            imap_host: '', imap_port: 993, imap_username: '', imap_password: '', imap_encryption: 'ssl',
            access_token: '', page_access_token: '', app_secret: '', verify_token: '',
            bot_token: '', webhook_secret: '', account_sid: '', auth_token: '',
        },
        whatsapp: {
            phone_number_id: whatsapp.phone_number_id || '',
            whatsapp_business_account_id: whatsapp.whatsapp_business_account_id || '',
            display_phone_number: whatsapp.display_phone_number || '',
        },
        messenger: {
            page_id: messenger.page_id || '',
            page_name: messenger.page_name || '',
        },
        instagram: {
            instagram_business_account_id: instagram.instagram_business_account_id || '',
            page_id: instagram.page_id || '',
            username: instagram.username || '',
        },
        sms: {
            from_number: sms.from_number || '',
        },
        widget: {
            widget_name: widget.widget_name || '',
            primary_color: widget.primary_color || '#2563eb',
            launcher_position: widget.launcher_position || 'right',
            welcome_message: widget.welcome_message || 'How can we help?',
            offline_message: widget.offline_message || 'We are currently offline. Leave a message and we will get back to you.',
            no_answer_message: widget.no_answer_message || '',
            handoff_on_no_answer: widget.handoff_on_no_answer ?? true,
            supported_languages: widget.supported_languages || ['en'],
            allowed_origins: (widget.allowed_origins || []).join(', '),
            privacy_url: widget.privacy_url || '',
            terms_url: widget.terms_url || '',
            allow_attachments: widget.allow_attachments ?? true,
            require_email: widget.require_email ?? true,
            require_name: widget.require_name ?? true,
            ai_auto_reply_enabled: widget.ai_auto_reply_enabled ?? false,
            knowledge_base_id: widget.knowledge_base_id || '',
        },
    });

    const setNested = (group, key, value) => form.setData(group, { ...form.data[group], [key]: value });
    const selected = catalog.find((item) => item.type === form.data.type);

    const submit = (event) => {
        event.preventDefault();
        form.clearErrors();
        form.transform((data) => ({
            ...data,
            widget: {
                ...data.widget,
                allowed_origins: data.widget.allowed_origins.split(',').map((origin) => origin.trim()).filter(Boolean),
            },
        }));
        const options = {
            preserveScroll: true,
            onError: () => requestAnimationFrame(() => document.getElementById('channel-form-errors')?.scrollIntoView({ behavior: 'smooth', block: 'center' })),
        };

        if (editing) {
            form.put(route('tenant.admin.channels.update', channel.public_uuid), options);
        } else {
            form.post(route('tenant.admin.channels.store'), options);
        }
    };

    return (
        <EngagementShell
            title={
                <span className="inline-flex items-center gap-2.5">
                    {editing && <ChannelTypeIcon type={channel.type} size="sm" />}
                    {editing ? `Edit ${channel.name}` : 'Add channel'}
                </span>
            }
            description="Configure routing and provider settings. Credentials are encrypted and never returned after saving — fields that already have a value show a “Set” badge instead."
        >
            <Head title={editing ? 'Edit channel' : 'Add channel'} />

            <form onSubmit={submit} className="mx-auto max-w-4xl space-y-5">
                <ErrorSummary errors={form.errors} />

                <Section title="Channel details" description="Choose how this channel is identified, routed, and made available.">
                    {!editing ? (
                        <div className="md:col-span-2">
                            <span className="flex items-baseline justify-between text-sm font-medium text-slate-700">
                                Channel type<span className="ml-0.5 text-rose-600">*</span>
                            </span>
                            <div className="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-4">
                                {catalog.map((item) => {
                                    const isSelected = form.data.type === item.type;
                                    return (
                                        <button
                                            key={item.type}
                                            type="button"
                                            disabled={!item.available}
                                            onClick={() => form.setData('type', item.type)}
                                            className={`flex flex-col items-center gap-2 rounded-xl border p-3 text-center transition disabled:cursor-not-allowed disabled:opacity-40 ${
                                                isSelected ? 'border-brand-600 bg-brand-50/60 ring-2 ring-brand-600 ring-offset-1' : 'border-slate-200 hover:border-slate-300 hover:bg-slate-50'
                                            }`}
                                        >
                                            <ChannelTypeIcon type={item.type} size="sm" />
                                            <span className="text-xs font-semibold text-slate-700">{item.label}</span>
                                        </button>
                                    );
                                })}
                            </div>
                            {selected && !selected.available && <p className="mt-2 text-xs font-medium text-amber-700">This provider adapter is not installed, so this channel type cannot be created yet.</p>}
                            {form.errors.type && <p className="mt-2 text-xs font-medium text-rose-600">{form.errors.type}</p>}
                        </div>
                    ) : (
                        <FormField label="Channel type" error={form.errors.type}>
                            <Select value={form.data.type} disabled>
                                <option value={form.data.type}>{selected?.label || humanize(form.data.type)}</option>
                            </Select>
                        </FormField>
                    )}

                    <FormField label="Name" required error={form.errors.name}>
                        <Input value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} />
                    </FormField>
                    <FormField label="Status" hint="Draft channels are saved privately and cannot receive public traffic." error={form.errors.status}>
                        <Select value={form.data.status} onChange={(event) => form.setData('status', event.target.value)}>
                            <option value="draft">Draft</option><option value="active">Active</option><option value="disabled">Disabled</option>
                        </Select>
                    </FormField>
                    <FormField label="Team" error={form.errors.team_id}>
                        <Select value={form.data.team_id} onChange={(event) => form.setData('team_id', event.target.value)}>
                            <option value="">No default team</option>{teams.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
                        </Select>
                    </FormField>
                    <FormField label="Default assignee" error={form.errors.default_assignee_id}>
                        <Select value={form.data.default_assignee_id} onChange={(event) => form.setData('default_assignee_id', event.target.value)}>
                            <option value="">Unassigned</option>{users.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
                        </Select>
                    </FormField>
                    <FormField label="Business hours" error={form.errors.business_hours_policy_id}>
                        <Select value={form.data.business_hours_policy_id} onChange={(event) => form.setData('business_hours_policy_id', event.target.value)}>
                            <option value="">Always available</option>{businessHours.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
                        </Select>
                    </FormField>
                    <FormField label="Bot profile" hint="How the bot behaves on this channel: tone, answer length and when it hands over." error={form.errors.bot_profile_id}>
                        <Select value={form.data.bot_profile_id} onChange={(event) => form.setData('bot_profile_id', event.target.value)}>
                            <option value="">{botProfiles.some((item) => item.is_default) ? 'Use the workspace default profile' : 'Built-in default behaviour'}</option>
                            {botProfiles.map((item) => <option key={item.id} value={item.id}>{item.name}{item.is_default ? ' (default)' : ''}</option>)}
                        </Select>
                    </FormField>
                    <label className="flex items-center gap-2 self-end pb-2 text-sm font-medium text-slate-700">
                        <input type="checkbox" checked={form.data.auto_reply_enabled} onChange={(event) => form.setData('auto_reply_enabled', event.target.checked)} className="rounded border-slate-300 text-brand-600 focus:ring-brand-500" />
                        Enable automatic replies
                    </label>
                </Section>

                {form.data.type === 'email' && (
                    <Section icon={<ChannelTypeIcon type="email" size="sm" />} title="Email configuration" description="Set the receiving address and outbound delivery method.">
                        <FormField label="Inbox address" required error={form.errors['email.inbox_address']}><Input type="email" value={form.data.email.inbox_address} onChange={(event) => setNested('email', 'inbox_address', event.target.value)} /></FormField>
                        <FormField label="From name" error={form.errors['email.from_name']}><Input value={form.data.email.from_name} onChange={(event) => setNested('email', 'from_name', event.target.value)} /></FormField>
                        <FormField label="Incoming provider" error={form.errors['email.incoming_provider']}><Select value={form.data.email.incoming_provider} onChange={(event) => setNested('email', 'incoming_provider', event.target.value)}><option value="webhook">Signed inbound webhook</option><option value="imap">IMAP polling</option></Select></FormField>
                        <FormField label="Outgoing provider" error={form.errors['email.outgoing_provider']}><Select value={form.data.email.outgoing_provider} onChange={(event) => setNested('email', 'outgoing_provider', event.target.value)}><option value="laravel_mail">Application mail configuration</option><option value="smtp">Channel-specific SMTP</option></Select></FormField>
                        <FormField label="Reply-to" error={form.errors['email.reply_to_address']}><Input type="email" value={form.data.email.reply_to_address} onChange={(event) => setNested('email', 'reply_to_address', event.target.value)} /></FormField>
                        <FormField label="Signature" error={form.errors.signature}><Textarea value={form.data.signature} onChange={(event) => form.setData('signature', event.target.value)} /></FormField>

                        {form.data.email.incoming_provider === 'imap' && <>
                            <SubHeading hint="PromptBot checks this mailbox on a schedule (every few minutes) and imports new mail as inbound messages. It does not require any special server extension — just standard IMAP access to the mailbox, exactly like adding it to a mail client.">
                                IMAP mailbox
                            </SubHeading>
                            <SecretField label="IMAP host" configured={groups.imap} required error={form.errors['credentials.imap_host']} hint={groups.imap ? undefined : 'e.g. imap.gmail.com or mail.yourdomain.com'} value={form.data.credentials.imap_host} onChange={(event) => setNested('credentials', 'imap_host', event.target.value)} />
                            <SecretField label="Port" configured={groups.imap} required type="number" error={form.errors['credentials.imap_port']} value={form.data.credentials.imap_port} onChange={(event) => setNested('credentials', 'imap_port', event.target.value)} />
                            <SecretField label="Username" configured={groups.imap} required error={form.errors['credentials.imap_username']} hint={groups.imap ? undefined : 'Usually the full mailbox address'} value={form.data.credentials.imap_username} onChange={(event) => setNested('credentials', 'imap_username', event.target.value)} />
                            <SecretField label="Password" configured={groups.imap} required type="password" error={form.errors['credentials.imap_password']} value={form.data.credentials.imap_password} onChange={(event) => setNested('credentials', 'imap_password', event.target.value)} />
                            <FormField label="Encryption" error={form.errors['credentials.imap_encryption']}><Select value={form.data.credentials.imap_encryption} onChange={(event) => setNested('credentials', 'imap_encryption', event.target.value)}><option value="ssl">SSL</option><option value="tls">STARTTLS</option><option value="none">None</option></Select></FormField>
                            <FormField label="Mailbox folder" error={form.errors['email.imap_mailbox']} hint="Leave as INBOX unless mail is filtered into a subfolder"><Input value={form.data.email.imap_mailbox} onChange={(event) => setNested('email', 'imap_mailbox', event.target.value)} /></FormField>
                        </>}

                        {form.data.email.outgoing_provider === 'smtp' && <>
                            <SubHeading>SMTP delivery</SubHeading>
                            <SecretField label="SMTP host" configured={groups.smtp} required error={form.errors['credentials.host']} value={form.data.credentials.host} onChange={(event) => setNested('credentials', 'host', event.target.value)} />
                            <SecretField label="Port" configured={groups.smtp} required type="number" error={form.errors['credentials.port']} value={form.data.credentials.port} onChange={(event) => setNested('credentials', 'port', event.target.value)} />
                            <SecretField label="Username" configured={groups.smtp} required error={form.errors['credentials.username']} value={form.data.credentials.username} onChange={(event) => setNested('credentials', 'username', event.target.value)} />
                            <SecretField label="Password" configured={groups.smtp} required type="password" error={form.errors['credentials.password']} value={form.data.credentials.password} onChange={(event) => setNested('credentials', 'password', event.target.value)} />
                            <FormField label="Encryption" error={form.errors['credentials.encryption']}><Select value={form.data.credentials.encryption} onChange={(event) => setNested('credentials', 'encryption', event.target.value)}><option value="tls">TLS</option><option value="ssl">SSL</option><option value="none">None</option></Select></FormField>
                        </>}
                    </Section>
                )}

                {form.data.type === 'web_chat' && (
                    <Section icon={<ChannelTypeIcon type="web_chat" size="sm" />} title="Widget configuration" description="Control where the widget runs and what customers see.">
                        <FormField label="Widget name" required error={form.errors['widget.widget_name']}><Input value={form.data.widget.widget_name} onChange={(event) => setNested('widget', 'widget_name', event.target.value)} /></FormField>
                        <FormField label="Brand color" error={form.errors['widget.primary_color']}><Input type="color" className="h-10 p-1" value={form.data.widget.primary_color} onChange={(event) => setNested('widget', 'primary_color', event.target.value)} /></FormField>
                        <FormField label="Launcher position" error={form.errors['widget.launcher_position']}><Select value={form.data.widget.launcher_position} onChange={(event) => setNested('widget', 'launcher_position', event.target.value)}><option value="right">Right</option><option value="left">Left</option></Select></FormField>
                        <FormField id="widget-allowed-origins" label="Allowed websites" hint="Enter website origins such as https://example.com, separated by commas." error={form.errors['widget.allowed_origins'] || Object.entries(form.errors).find(([key]) => key.startsWith('widget.allowed_origins.'))?.[1]}>
                            <Input id="widget-allowed-origins" value={form.data.widget.allowed_origins} onChange={(event) => setNested('widget', 'allowed_origins', event.target.value)} />
                        </FormField>
                        <FormField label="Welcome message" error={form.errors['widget.welcome_message']} className="md:col-span-2"><Input value={form.data.widget.welcome_message} onChange={(event) => setNested('widget', 'welcome_message', event.target.value)} /></FormField>
                        <FormField label="Offline message" error={form.errors['widget.offline_message']} className="md:col-span-2"><Input value={form.data.widget.offline_message} onChange={(event) => setNested('widget', 'offline_message', event.target.value)} /></FormField>
                        <FormField label="Privacy URL" optional error={form.errors['widget.privacy_url']}><Input type="url" value={form.data.widget.privacy_url} onChange={(event) => setNested('widget', 'privacy_url', event.target.value)} /></FormField>
                        <FormField label="Terms URL" optional error={form.errors['widget.terms_url']}><Input type="url" value={form.data.widget.terms_url} onChange={(event) => setNested('widget', 'terms_url', event.target.value)} /></FormField>
                        <div className="flex flex-wrap gap-5 md:col-span-2">
                            {[['require_name', 'Require name'], ['require_email', 'Require email'], ['allow_attachments', 'Allow attachments']].map(([key, label]) => <label key={key} className="flex items-center gap-2 text-sm font-medium text-slate-700"><input type="checkbox" checked={form.data.widget[key]} onChange={(event) => setNested('widget', key, event.target.checked)} className="rounded border-slate-300 text-brand-600 focus:ring-brand-500" />{label}</label>)}
                        </div>
                    </Section>
                )}

                {form.data.type === 'web_chat' && (
                    <Section title="AI auto-reply" description="When enabled, visitor messages are answered automatically from the selected knowledge base, grounded only in its content, before a human agent ever sees them. Requires AI and Knowledge Answers to be enabled by your platform administrator.">
                        <label className="flex items-center gap-2 text-sm font-medium text-slate-700 md:col-span-2"><input type="checkbox" checked={form.data.widget.ai_auto_reply_enabled} onChange={(event) => setNested('widget', 'ai_auto_reply_enabled', event.target.checked)} className="rounded border-slate-300 text-brand-600 focus:ring-brand-500" />Automatically answer with AI</label>
                        <FormField label="Knowledge base" hint="Required for AI auto-reply to run." error={form.errors['widget.knowledge_base_id']}>
                            <Select value={form.data.widget.knowledge_base_id} onChange={(event) => setNested('widget', 'knowledge_base_id', event.target.value)}>
                                <option value="">Select a knowledge base…</option>
                                {knowledgeBases.map((base) => <option key={base.id} value={base.id}>{base.name}</option>)}
                            </Select>
                        </FormField>
                        <FormField label="When AI can't answer" className="md:col-span-2" hint="Sent when nothing in the knowledge base confidently answers the question. Leave blank to use the default wording." error={form.errors['widget.no_answer_message']}>
                            <Input value={form.data.widget.no_answer_message} onChange={(event) => setNested('widget', 'no_answer_message', event.target.value)} placeholder="I couldn't find a confident answer to that…" />
                        </FormField>
                        <label className="flex items-center gap-2 text-sm font-medium text-slate-700 md:col-span-2">
                            <input type="checkbox" checked={form.data.widget.handoff_on_no_answer} onChange={(event) => setNested('widget', 'handoff_on_no_answer', event.target.checked)} className="rounded border-slate-300 text-brand-600 focus:ring-brand-500" />
                            Flag unanswered questions for a human
                        </label>
                    </Section>
                )}

                {form.data.type === 'whatsapp' && (
                    <Section icon={<ChannelTypeIcon type="whatsapp" size="sm" />} title="WhatsApp configuration">
                        <p className="md:col-span-2 -mt-2 text-xs text-slate-500">
                            Create a Meta App with the WhatsApp product in{' '}
                            <a href="https://developers.facebook.com/apps" target="_blank" rel="noreferrer" className="font-medium text-brand-600 underline underline-offset-2">Meta for Developers</a>,
                            then copy the phone number ID, WhatsApp Business Account ID, and a permanent access token from its API Setup page.
                            The app secret is under App Settings → Basic. The verify token is one you choose yourself. Reuse the same value when you subscribe the webhook below.
                        </p>
                        <FormField label="Phone number ID" required error={form.errors['whatsapp.phone_number_id']}><Input value={form.data.whatsapp.phone_number_id} onChange={(event) => setNested('whatsapp', 'phone_number_id', event.target.value)} /></FormField>
                        <FormField label="WhatsApp Business Account ID" error={form.errors['whatsapp.whatsapp_business_account_id']}><Input value={form.data.whatsapp.whatsapp_business_account_id} onChange={(event) => setNested('whatsapp', 'whatsapp_business_account_id', event.target.value)} /></FormField>
                        <FormField label="Display phone number" optional error={form.errors['whatsapp.display_phone_number']}><Input value={form.data.whatsapp.display_phone_number} onChange={(event) => setNested('whatsapp', 'display_phone_number', event.target.value)} /></FormField>

                        <SubHeading>Credentials</SubHeading>
                        <SecretField label="Access token" configured={groups.channel} required error={form.errors['credentials.access_token']} value={form.data.credentials.access_token} onChange={(event) => setNested('credentials', 'access_token', event.target.value)} />
                        <SecretField label="App secret" configured={groups.channel} required type="password" error={form.errors['credentials.app_secret']} value={form.data.credentials.app_secret} onChange={(event) => setNested('credentials', 'app_secret', event.target.value)} />
                        <SecretField label="Verify token" configured={groups.channel} required error={form.errors['credentials.verify_token']} hint={groups.channel ? undefined : 'Any value you choose. Enter it again in Meta when you subscribe the webhook.'} value={form.data.credentials.verify_token} onChange={(event) => setNested('credentials', 'verify_token', event.target.value)} />
                    </Section>
                )}

                {form.data.type === 'messenger' && (
                    <Section icon={<ChannelTypeIcon type="messenger" size="sm" />} title="Messenger configuration">
                        <p className="md:col-span-2 -mt-2 text-xs text-slate-500">
                            Add the Messenger product to your Meta App, generate a Page access token for the Facebook Page you want connected, and find your Page ID under the Page's About section.
                            The app secret is under App Settings → Basic. The verify token is one you choose yourself.
                        </p>
                        <FormField label="Page ID" required error={form.errors['messenger.page_id']}><Input value={form.data.messenger.page_id} onChange={(event) => setNested('messenger', 'page_id', event.target.value)} /></FormField>
                        <FormField label="Page name" optional error={form.errors['messenger.page_name']}><Input value={form.data.messenger.page_name} onChange={(event) => setNested('messenger', 'page_name', event.target.value)} /></FormField>

                        <SubHeading>Credentials</SubHeading>
                        <SecretField label="Page access token" configured={groups.channel} required error={form.errors['credentials.page_access_token']} value={form.data.credentials.page_access_token} onChange={(event) => setNested('credentials', 'page_access_token', event.target.value)} />
                        <SecretField label="App secret" configured={groups.channel} required type="password" error={form.errors['credentials.app_secret']} value={form.data.credentials.app_secret} onChange={(event) => setNested('credentials', 'app_secret', event.target.value)} />
                        <SecretField label="Verify token" configured={groups.channel} required error={form.errors['credentials.verify_token']} hint={groups.channel ? undefined : 'Any value you choose. Enter it again in Meta when you subscribe the webhook.'} value={form.data.credentials.verify_token} onChange={(event) => setNested('credentials', 'verify_token', event.target.value)} />
                    </Section>
                )}

                {form.data.type === 'instagram' && (
                    <Section icon={<ChannelTypeIcon type="instagram" size="sm" />} title="Instagram configuration">
                        <p className="md:col-span-2 -mt-2 text-xs text-slate-500">
                            Your Instagram professional account must be linked to a Facebook Page. Add the Instagram product to your Meta App, then find the Instagram Business Account ID and its linked Page ID in the Page's Instagram settings, and generate a Page access token.
                            The app secret is under App Settings → Basic. The verify token is one you choose yourself.
                        </p>
                        <FormField label="Instagram Business Account ID" required error={form.errors['instagram.instagram_business_account_id']}><Input value={form.data.instagram.instagram_business_account_id} onChange={(event) => setNested('instagram', 'instagram_business_account_id', event.target.value)} /></FormField>
                        <FormField label="Linked Page ID" required error={form.errors['instagram.page_id']}><Input value={form.data.instagram.page_id} onChange={(event) => setNested('instagram', 'page_id', event.target.value)} /></FormField>
                        <FormField label="Instagram username" optional error={form.errors['instagram.username']}><Input value={form.data.instagram.username} onChange={(event) => setNested('instagram', 'username', event.target.value)} /></FormField>

                        <SubHeading>Credentials</SubHeading>
                        <SecretField label="Page access token" configured={groups.channel} required error={form.errors['credentials.page_access_token']} value={form.data.credentials.page_access_token} onChange={(event) => setNested('credentials', 'page_access_token', event.target.value)} />
                        <SecretField label="App secret" configured={groups.channel} required type="password" error={form.errors['credentials.app_secret']} value={form.data.credentials.app_secret} onChange={(event) => setNested('credentials', 'app_secret', event.target.value)} />
                        <SecretField label="Verify token" configured={groups.channel} required error={form.errors['credentials.verify_token']} hint={groups.channel ? undefined : 'Any value you choose. Enter it again in Meta when you subscribe the webhook.'} value={form.data.credentials.verify_token} onChange={(event) => setNested('credentials', 'verify_token', event.target.value)} />
                    </Section>
                )}

                {form.data.type === 'telegram' && (
                    <Section icon={<ChannelTypeIcon type="telegram" size="sm" />} title="Telegram configuration">
                        <p className="md:col-span-2 -mt-2 text-xs text-slate-500">
                            Create a bot by messaging <span className="font-semibold">@BotFather</span> on Telegram and copy the token it gives you.
                            The webhook secret is any value you choose. PromptBot registers the webhook with Telegram automatically when you save, so there is nothing to paste into Telegram's own settings.
                        </p>
                        <SecretField label="Bot token" configured={groups.channel} required type="password" error={form.errors['credentials.bot_token']} value={form.data.credentials.bot_token} onChange={(event) => setNested('credentials', 'bot_token', event.target.value)} />
                        <SecretField label="Webhook secret" configured={groups.channel} required type="password" error={form.errors['credentials.webhook_secret']} hint={groups.channel ? undefined : 'Any value you choose.'} value={form.data.credentials.webhook_secret} onChange={(event) => setNested('credentials', 'webhook_secret', event.target.value)} />
                        {channel?.telegram_settings?.bot_username && (
                            <p className="md:col-span-2 inline-flex items-center gap-1.5 text-sm font-medium text-emerald-700">
                                <Check className="h-4 w-4" /> Connected as @{channel.telegram_settings.bot_username}
                            </p>
                        )}
                    </Section>
                )}

                {form.data.type === 'sms' && (
                    <Section icon={<ChannelTypeIcon type="sms" size="sm" />} title="SMS configuration">
                        <p className="md:col-span-2 -mt-2 text-xs text-slate-500">
                            Find your Account SID and Auth Token on the{' '}
                            <a href="https://console.twilio.com" target="_blank" rel="noreferrer" className="font-medium text-brand-600 underline underline-offset-2">Twilio Console</a> dashboard, and use one of your Twilio phone numbers as the From number.
                            After saving, paste the webhook URL shown on this channel's page into that number's "A Message Comes In" setting.
                        </p>
                        <FormField label="From number" required error={form.errors['sms.from_number']} hint="E.164 format, e.g. +15551234567"><Input value={form.data.sms.from_number} onChange={(event) => setNested('sms', 'from_number', event.target.value)} /></FormField>
                        <div />
                        <SubHeading>Credentials</SubHeading>
                        <SecretField label="Account SID" configured={groups.channel} required error={form.errors['credentials.account_sid']} value={form.data.credentials.account_sid} onChange={(event) => setNested('credentials', 'account_sid', event.target.value)} />
                        <SecretField label="Auth token" configured={groups.channel} required type="password" error={form.errors['credentials.auth_token']} value={form.data.credentials.auth_token} onChange={(event) => setNested('credentials', 'auth_token', event.target.value)} />
                    </Section>
                )}

                {editing && hasCredentials && (
                    <p className="flex items-center gap-2 text-xs text-slate-400">
                        <Lock className="h-3.5 w-3.5" /> Stored credentials are encrypted at rest and are never sent back to this form — only whether a value is set.
                    </p>
                )}

                <div className="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                    <Button href={route('tenant.admin.channels.index')} variant="secondary">Cancel</Button>
                    <Button type="submit" variant="brand" loading={form.processing} disabled={!selected?.available}>{editing ? 'Save channel' : 'Create channel'}</Button>
                </div>
            </form>
        </EngagementShell>
    );
}
