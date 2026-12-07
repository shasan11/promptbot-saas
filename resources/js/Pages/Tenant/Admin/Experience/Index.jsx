import ModuleActions from '@/Components/Tenant/ModuleActions';
import SegmentRules, { newGroup } from '@/Components/Tenant/Customers/SegmentRules';
import EngagementShell from '@/Components/Tenant/Engagement/EngagementShell';
import Badge from '@/Components/UI/Badge';
import Button from '@/Components/UI/Button';
import EmptyState from '@/Components/UI/EmptyState';
import FormField from '@/Components/UI/FormField';
import Input from '@/Components/UI/Input';
import Modal from '@/Components/UI/Modal';
import Select from '@/Components/UI/Select';
import Switch from '@/Components/UI/Switch';
import Textarea from '@/Components/UI/Textarea';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import {
    BarChart3, CheckCircle2, ClipboardList, ExternalLink, FileText, Globe2,
    ListFilter, ListPlus, MessageSquareText, Plus, Save, UsersRound,
} from 'lucide-react';
import { useMemo, useState } from 'react';

const tabs = [
    { value: 'forms', label: 'Forms', icon: FileText },
    { value: 'help-center', label: 'Help center', icon: Globe2 },
    { value: 'csat', label: 'CSAT', icon: MessageSquareText },
    { value: 'segments', label: 'Segments', icon: ListFilter },
    { value: 'lists', label: 'Lists', icon: UsersRound },
    { value: 'submissions', label: 'Submissions', icon: ClipboardList },
];

const createTabs = ['forms', 'csat', 'segments', 'lists'];

function formatDate(value) {
    if (!value) return 'Not available';
    return new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(value));
}

function ResourceCard({ icon: Icon, title, badge, badgeTone = 'brand', description, children }) {
    return (
        <article className="group flex flex-col rounded-xl border border-slate-200 bg-white p-4 shadow-soft transition duration-200 hover:-translate-y-0.5 hover:border-brand-300 hover:shadow-soft-lg motion-reduce:transform-none">
            <div className="flex items-start justify-between gap-3">
                <span className="flex min-w-0 items-start gap-2.5">
                    {Icon && (
                        <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-brand-500/10 text-brand-600 dark:text-brand-400">
                            <Icon className="h-4 w-4" strokeWidth={2} aria-hidden="true" />
                        </span>
                    )}

                    <span className="min-w-0">
                        <h3 className="truncate text-sm font-semibold text-slate-900">{title}</h3>
                        {description && <p className="mt-1 line-clamp-2 text-xs leading-5 text-slate-500">{description}</p>}
                    </span>
                </span>

                {badge && <Badge tone={badgeTone}>{badge}</Badge>}
            </div>

            {children && <div className="mt-3 border-t border-slate-100 pt-3">{children}</div>}
        </article>
    );
}

function ResourceGrid({ items, empty }) {
    if (!items.length) return <div className="flex min-h-[280px] items-center justify-center">{empty}</div>;

    return <div className="grid gap-3 md:grid-cols-2 xl:grid-cols-3">{items}</div>;
}

/* A segmented control rather than a second row of underline tabs — the shell
   above already owns that pattern, and two identical tab bars read as one
   broken one. */
function TabNavigation({ active, onChange, counts }) {
    return (
        <div className="overflow-x-auto pb-1">
            <nav
                className="inline-flex min-w-full gap-1 rounded-xl border border-slate-200 bg-slate-50 p-1 sm:min-w-0"
                aria-label="Customer experience sections"
            >
                {tabs.map((tab) => {
                    const Icon = tab.icon;
                    const selected = active === tab.value;

                    return (
                        <button
                            key={tab.value}
                            type="button"
                            onClick={() => onChange(tab.value)}
                            aria-current={selected ? 'page' : undefined}
                            className={`flex shrink-0 items-center gap-1.5 rounded-lg px-3 py-2 text-[13px] font-semibold transition ${
                                selected
                                    ? 'bg-white text-slate-900 shadow-soft'
                                    : 'text-slate-500 hover:text-slate-800'
                            }`}
                        >
                            <Icon
                                className={`h-4 w-4 ${selected ? 'text-brand-600 dark:text-brand-400' : 'text-slate-400'}`}
                                strokeWidth={2}
                                aria-hidden="true"
                            />
                            {tab.label}
                            {counts[tab.value] !== undefined && (
                                <span
                                    className={`rounded-full px-1.5 text-[10px] font-bold leading-4 ${
                                        selected ? 'bg-brand-500/10 text-brand-700 dark:text-brand-400' : 'bg-slate-200 text-slate-600'
                                    }`}
                                >
                                    {counts[tab.value]}
                                </span>
                            )}
                        </button>
                    );
                })}
            </nav>
        </div>
    );
}

export default function Index({ segments = [], segmentRuleOptions = {}, lists = [], forms = [], submissions = [], helpCenter, surveys = [], csat = {} }) {
    const { url, props } = usePage();
    const permissions = props.auth?.permissions ?? [];
    const canManage = permissions.includes('experience.manage');
    const [tab, setTab] = useState(() => { const initial = new URLSearchParams(url.split('?')[1]).get('tab'); return tabs.some((item) => item.value === initial) ? initial : 'forms'; });
    const [createOpen, setCreateOpen] = useState(false);

    const segment = useForm({ name: '', description: '', conditions: newGroup() });
    const list = useForm({ name: '', description: '' });
    const supportForm = useForm({ name: '', slug: '', description: '' });
    const survey = useForm({ name: 'Standard CSAT', question: 'How satisfied are you with the support you received?', resource_type: 'conversation', scale: 5 });
    const help = useForm({
        name: helpCenter?.name || 'Help Center',
        slug: helpCenter?.slug || 'help',
        welcome_text: helpCenter?.welcome_text || 'How can we help?',
        primary_color: helpCenter?.primary_color || '#2563eb',
        active: Boolean(helpCenter?.active),
        allow_ticket_submission: helpCenter ? Boolean(helpCenter.allow_ticket_submission) : true,
        allow_portal: helpCenter ? Boolean(helpCenter.allow_portal) : true,
    });

    const counts = useMemo(() => ({
        forms: forms.length,
        csat: surveys.length,
        segments: segments.length,
        lists: lists.length,
        submissions: submissions.length,
    }), [forms, surveys, segments, lists, submissions]);

    const activeForm = { forms: supportForm, csat: survey, segments: segment, lists: list }[tab];
    const createLabels = {
        forms: ['Create support form', 'Create form'],
        csat: ['Create CSAT survey', 'Create survey'],
        segments: ['Create dynamic segment', 'Create segment'],
        lists: ['Create contact list', 'Create list'],
    };

    const closeCreate = () => {
        if (!activeForm?.processing) setCreateOpen(false);
    };

    const submitCreate = (event) => {
        event.preventDefault();
        const config = {
            forms: ['tenant.admin.experience.forms.store', supportForm],
            csat: ['tenant.admin.experience.csat.store', survey],
            segments: ['tenant.admin.experience.segments.store', segment],
            lists: ['tenant.admin.experience.lists.store', list],
        }[tab];
        if (!config) return;
        const [routeName, form] = config;
        form.post(route(routeName), {
            preserveScroll: true,
            onSuccess: () => {
                setCreateOpen(false);
                form.reset();
            },
        });
    };

    const switchTab = (next) => {
        setCreateOpen(false);
        setTab(next);
    };

    return (
        <EngagementShell
            title="Customer experience"
            description="Everything customers touch outside the inbox: forms, your help center, satisfaction surveys, and the audiences you group them into."
            actions={canManage && createTabs.includes(tab) && <Button variant="brand" size="sm" icon={Plus} onClick={() => setCreateOpen(true)}>{createLabels[tab][1]}</Button>}
        >
            <Head title="Customer experience" />

            <div className="mb-5">
                <TabNavigation active={tab} onChange={switchTab} counts={counts} />
            </div>

            {tab === 'forms' && (
                <ResourceGrid
                    items={forms.map((item) => (
                        <ResourceCard
                            key={item.public_uuid}
                            icon={FileText}
                            title={item.name}
                            description={item.description || 'Public support request form'}
                            badge={item.active ? 'Active' : 'Disabled'}
                            badgeTone={item.active ? 'brand' : 'neutral'}
                        >
                            <div className="flex flex-wrap gap-3 text-sm font-semibold text-brand-700">
                                {canManage && <Link href={route('tenant.admin.experience.forms.edit', item.public_uuid)}>Edit form</Link>}
                                {permissions.includes('customers.view') && permissions.includes('tickets.view') && <Link href={route('tenant.admin.experience.forms.submissions', item.public_uuid)}>Submissions</Link>}
                                {Boolean(item.active) && <a className="inline-flex items-center gap-1" href={route('tenant.forms.show', item.slug)} target="_blank" rel="noreferrer">
                                    Open public form <ExternalLink className="h-3.5 w-3.5" aria-hidden="true" />
                                </a>}
                            </div>
                            {canManage && <ModuleActions record={item} routeBase="tenant.admin.experience.forms" label="form"
                                hasSubmissions={Number(item.submissions_count) > 0}
                                deleteMessage={Number(item.submissions_count) ? 'This form has submissions. Pausing keeps them available to staff.' : undefined} />}
                        </ResourceCard>
                    ))}
                    empty={<EmptyState icon={FileText} title="No forms yet" description="A public form lets someone send you a structured request without signing in. Handy for bug reports or refund requests." action={canManage && <Button variant="brand" icon={Plus} onClick={() => setCreateOpen(true)}>Create form</Button>} />}
                />
            )}

            {tab === 'help-center' && (
                <div className="grid gap-4 xl:grid-cols-[minmax(0,1fr)_300px]">
                    <form
                        onSubmit={(event) => { event.preventDefault(); help.put(route('tenant.admin.experience.help-center.update'), { preserveScroll: true }); }}
                        className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-soft"
                    >
                        <div className="border-b border-slate-100 px-5 py-4">
                            <h2 className="text-sm font-semibold text-slate-900">Help center settings</h2>
                            <p className="mt-1 text-xs text-slate-500">How the public help center introduces itself, and what customers can do there.</p>
                        </div>

                        <div className="grid gap-4 p-5 sm:grid-cols-2">
                            <FormField label="Name" required error={help.errors.name}>
                                <Input value={help.data.name} onChange={(event) => help.setData('name', event.target.value)} />
                            </FormField>
                            <FormField label="URL slug" required error={help.errors.slug} hint="This becomes part of the public help center address.">
                                <Input value={help.data.slug} onChange={(event) => help.setData('slug', event.target.value.toLowerCase().replace(/[^a-z0-9_-]/g, '-'))} />
                            </FormField>
                            <FormField label="Welcome message" className="sm:col-span-2" error={help.errors.welcome_text}>
                                <Textarea rows={3} value={help.data.welcome_text} onChange={(event) => help.setData('welcome_text', event.target.value)} />
                            </FormField>
                            <FormField label="Brand color" error={help.errors.primary_color}>
                                <div className="flex gap-2">
                                    <Input type="color" value={help.data.primary_color} onChange={(event) => help.setData('primary_color', event.target.value)} className="w-14 px-1" />
                                    <Input value={help.data.primary_color} onChange={(event) => help.setData('primary_color', event.target.value)} />
                                </div>
                            </FormField>
                        </div>

                        <div className="space-y-3 border-t border-slate-100 px-5 py-4">
                            <Switch checked={help.data.active} onChange={(value) => help.setData('active', value)} label="Publish help center" description="Make the help center available to customers." />
                            <Switch checked={help.data.allow_ticket_submission} onChange={(value) => help.setData('allow_ticket_submission', value)} label="Allow support requests" description="Customers can open support requests from the help center." />
                            <Switch checked={help.data.allow_portal} onChange={(value) => help.setData('allow_portal', value)} label="Allow customer portal" description="Customers can access their own support history." />
                        </div>

                        {canManage && (
                            <div className="flex justify-end border-t border-slate-100 bg-slate-50 px-5 py-3">
                                <Button type="submit" variant="brand" size="sm" icon={Save} loading={help.processing}>Save settings</Button>
                            </div>
                        )}
                    </form>

                    <aside className="h-fit rounded-xl border border-slate-200 bg-white p-5 shadow-soft">
                        <span className="flex h-10 w-10 items-center justify-center rounded-lg bg-brand-500/10 text-brand-600 dark:text-brand-400">
                            <Globe2 className="h-5 w-5" strokeWidth={2} aria-hidden="true" />
                        </span>

                        <h3 className="mt-4 text-sm font-semibold text-slate-900">Publication status</h3>

                        <div className="mt-2">
                            <Badge tone={help.data.active ? 'brand' : 'neutral'}>{help.data.active ? 'Live for customers' : 'Not published yet'}</Badge>
                        </div>

                        <p className="mt-3 text-xs leading-5 text-slate-500">
                            {help.data.active
                                ? 'Save your changes, then open the help center yourself to check the welcome message and branding look right.'
                                : 'Nobody can reach the help center until you publish it. Everything you set here is saved either way.'}
                        </p>
                    </aside>
                </div>
            )}

            {tab === 'csat' && (
                <div className="space-y-4">
                    <div className="grid gap-3 sm:grid-cols-3">
                        <Metric icon={BarChart3} label="Average rating" value={Number(csat.average || 0).toFixed(2)} />
                        <Metric icon={CheckCircle2} label="Responses collected" value={csat.responses || 0} />
                        <Metric icon={MessageSquareText} label="Surveys running" value={surveys.filter((item) => item.active).length} />
                    </div>

                    <ResourceGrid
                        items={surveys.map((item) => (
                            <ResourceCard key={item.public_uuid} icon={MessageSquareText} title={item.name} description={item.question} badge={item.active ? `${item.scale}-point scale` : 'Disabled'}>
                                {canManage && <ModuleActions record={item} routeBase="tenant.admin.experience.csat" label="survey" editUrl={route('tenant.admin.experience.csat.edit', item.public_uuid)} deleteMessage="This will remove the survey and its responses from reporting." />}
                            </ResourceCard>
                        ))}
                        empty={<EmptyState icon={MessageSquareText} title="No surveys yet" description="Ask customers how a conversation went once it wraps up. It is the cheapest quality signal you will get." action={canManage && <Button variant="brand" icon={Plus} onClick={() => setCreateOpen(true)}>Create survey</Button>} />}
                    />
                </div>
            )}

            {tab === 'segments' && (
                <ResourceGrid
                    items={segments.map((item) => (
                        <ResourceCard
                            key={item.public_uuid}
                            icon={ListFilter}
                            title={item.name}
                            description={item.description || 'Updates itself as contact details change'}
                            badge={`${item.cached_count || 0} contacts`}
                            badgeTone="neutral"
                        >
                            {permissions.includes('customers.view') && <Link className="text-sm font-semibold text-brand-700" href={route('tenant.admin.experience.segments.show', item.public_uuid)}>{canManage ? 'View and edit segment' : 'View segment'}</Link>}
                            {canManage && <ModuleActions record={item} routeBase="tenant.admin.experience.segments" label="segment" />}
                        </ResourceCard>
                    ))}
                    empty={<EmptyState icon={ListFilter} title="No segments yet" description="A segment is a saved rule (everyone in Germany, everyone on a trial) that keeps itself up to date." action={canManage && <Button variant="brand" icon={Plus} onClick={() => setCreateOpen(true)}>Create segment</Button>} />}
                />
            )}

            {tab === 'lists' && (
                <ResourceGrid
                    items={lists.map((item) => (
                        <ResourceCard
                            key={item.public_uuid}
                            icon={UsersRound}
                            title={item.name}
                            description={item.description || 'A fixed group of contacts you picked by hand'}
                            badge={item.active ? 'Active' : 'Disabled'}
                            badgeTone={item.active ? 'brand' : 'neutral'}
                        >
                            {permissions.includes('customers.view') && <Link className="text-sm font-semibold text-brand-700" href={route('tenant.admin.experience.lists.show', item.public_uuid)}>View members</Link>}
                            {canManage && <ModuleActions record={item} routeBase="tenant.admin.experience.lists" label="contact list" edit={{ initial: { name: item.name, description: item.description ?? '' }, fields: [{ name: 'name', label: 'Name', required: true }, { name: 'description', label: 'Description', type: 'textarea' }] }} />}
                        </ResourceCard>
                    ))}
                    empty={<EmptyState icon={ListPlus} title="No lists yet" description="Use a list when you want to hand-pick the audience instead of describing it with a rule." action={canManage && <Button variant="brand" icon={Plus} onClick={() => setCreateOpen(true)}>Create list</Button>} />}
                />
            )}

            {tab === 'submissions' && (
                submissions.length ? (
                    <div className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-soft">
                        <div className="overflow-x-auto">
                            <table className="min-w-full divide-y divide-slate-100 text-sm">
                                <thead className="bg-slate-50">
                                    <tr>
                                        <th className="px-4 py-3 text-left text-[11px] font-semibold uppercase tracking-[0.08em] text-slate-500">Reference</th>
                                        <th className="px-4 py-3 text-left text-[11px] font-semibold uppercase tracking-[0.08em] text-slate-500">Status</th>
                                        <th className="px-4 py-3 text-left text-[11px] font-semibold uppercase tracking-[0.08em] text-slate-500">Received</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100">
                                    {submissions.map((item) => (
                                        <tr key={item.public_uuid} className="transition-colors hover:bg-slate-50">
                                            <td className="px-4 py-3 font-mono text-xs text-slate-700">{item.public_uuid}</td>
                                            <td className="px-4 py-3"><Badge tone={item.status === 'processed' ? 'brand' : 'neutral'}>{item.status}</Badge></td>
                                            <td className="whitespace-nowrap px-4 py-3 text-xs text-slate-500">{formatDate(item.submitted_at)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </div>
                ) : (
                    <div className="flex min-h-[280px] items-center justify-center">
                        <EmptyState icon={ClipboardList} title="Nothing submitted yet" description="Public form submissions will appear here." />
                    </div>
                )
            )}

            <Modal open={createOpen} onClose={closeCreate} title={createLabels[tab]?.[0]} description="Fill in the essentials. Everything here can be changed later." size="lg" footer={<><Button variant="secondary" onClick={closeCreate}>Cancel</Button><Button variant="brand" onClick={submitCreate} loading={activeForm?.processing}>{createLabels[tab]?.[1]}</Button></>}>
                <form id="experience-create-form" onSubmit={submitCreate} className="space-y-4">
                    {tab === 'forms' && <><FormField label="Form name" required error={supportForm.errors.name}><Input autoFocus value={supportForm.data.name} onChange={(event) => supportForm.setData('name', event.target.value)} placeholder="Contact support" /></FormField><FormField label="Public URL slug" required error={supportForm.errors.slug} hint="Letters, numbers, dashes, and underscores only."><Input value={supportForm.data.slug} onChange={(event) => supportForm.setData('slug', event.target.value.toLowerCase().replace(/[^a-z0-9_-]/g, '-'))} placeholder="contact-support" /></FormField><FormField label="Description" error={supportForm.errors.description}><Textarea rows={3} value={supportForm.data.description} onChange={(event) => supportForm.setData('description', event.target.value)} placeholder="Tell customers when to use this form." /></FormField></>}
                    {tab === 'csat' && <><FormField label="Survey name" required error={survey.errors.name}><Input autoFocus value={survey.data.name} onChange={(event) => survey.setData('name', event.target.value)} /></FormField><FormField label="Question" required error={survey.errors.question}><Textarea rows={3} value={survey.data.question} onChange={(event) => survey.setData('question', event.target.value)} /></FormField><div className="grid gap-4 sm:grid-cols-2"><FormField label="Measure after" required error={survey.errors.resource_type}><Select value={survey.data.resource_type} onChange={(event) => survey.setData('resource_type', event.target.value)}><option value="conversation">Conversation</option><option value="ticket">Ticket</option></Select></FormField><FormField label="Rating scale" required error={survey.errors.scale}><Select value={survey.data.scale} onChange={(event) => survey.setData('scale', Number(event.target.value))}>{[3, 5, 10].map((value) => <option key={value} value={value}>{value} points</option>)}</Select></FormField></div></>}
                    {tab === 'segments' && <>
                        <FormField label="Segment name" required error={segment.errors.name}><Input autoFocus value={segment.data.name} onChange={(event) => segment.setData('name', event.target.value)} /></FormField>
                        <FormField label="Description" error={segment.errors.description}><Textarea rows={2} value={segment.data.description} onChange={(event) => segment.setData('description', event.target.value)} /></FormField>
                        <SegmentRules group={segment.data.conditions} onChange={(value) => segment.setData('conditions', value)} options={segmentRuleOptions} errors={segment.errors} />
                    </>}
                    {tab === 'lists' && <><FormField label="List name" required error={list.errors.name}><Input autoFocus value={list.data.name} onChange={(event) => list.setData('name', event.target.value)} placeholder="Product launch audience" /></FormField><FormField label="Description" error={list.errors.description}><Textarea rows={3} value={list.data.description} onChange={(event) => list.setData('description', event.target.value)} placeholder="Explain who belongs in this list." /></FormField></>}
                </form>
            </Modal>
        </EngagementShell>
    );
}

function Metric({ icon: Icon, label, value }) {
    return (
        <div className="flex items-center gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-soft">
            <span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-brand-500/10 text-brand-600 dark:text-brand-400">
                <Icon className="h-[18px] w-[18px]" strokeWidth={2} aria-hidden="true" />
            </span>

            <div className="min-w-0">
                <p className="text-xl font-bold leading-none tracking-tight text-slate-900">{value}</p>
                <p className="mt-1.5 truncate text-xs text-slate-500">{label}</p>
            </div>
        </div>
    );
}
