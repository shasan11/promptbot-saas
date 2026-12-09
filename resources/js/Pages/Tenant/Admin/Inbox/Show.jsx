import Pagination from '@/Components/UI/Pagination';
import Markdown from '@/Components/UI/Markdown';
import Avatar from '@/Components/UI/Avatar';
import Badge from '@/Components/UI/Badge';
import Button from '@/Components/UI/Button';
import Select from '@/Components/UI/Select';
import Textarea from '@/Components/UI/Textarea';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { toPlainText } from '@/Lib/markdown';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    ArrowLeft, Bell, Bot, Building2, Check, Languages, Mail, MessageSquareText,
    Phone,
    Paperclip, Send, Sparkles, StickyNote, Wand2, X,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

const priorityTones = { urgent: 'danger', high: 'warning', normal: 'info', low: 'neutral' };

function humanize(value) {
    return String(value ?? '').replaceAll('_', ' ').trim().replace(/\b\w/g, (letter) => letter.toUpperCase());
}

function timeAgo(value) {
    if (!value) return '';

    const minutes = Math.round((Date.now() - new Date(value).getTime()) / 60000);

    if (minutes < 1) return 'just now';
    if (minutes < 60) return `${minutes}m ago`;
    if (minutes < 60 * 24) return `${Math.round(minutes / 60)}h ago`;
    if (minutes < 60 * 48) return 'yesterday';

    return new Date(value).toLocaleDateString([], { day: 'numeric', month: 'short' });
}

function dayLabel(value) {
    const date = new Date(value);
    const today = new Date();
    const yesterday = new Date();
    yesterday.setDate(today.getDate() - 1);

    if (date.toDateString() === today.toDateString()) return 'Today';
    if (date.toDateString() === yesterday.toDateString()) return 'Yesterday';

    return date.toLocaleDateString([], { weekday: 'long', day: 'numeric', month: 'long' });
}

function dateTime(value) {
    return value ? new Date(value).toLocaleString([], { month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit' }) : 'Not set';
}

function ServiceLevel({ sla }) {
    if (!sla) {
        return <p className="rounded-lg border border-dashed border-slate-200 px-3 py-2.5 text-xs leading-5 text-slate-500">No service-level policy applies to this conversation.</p>;
    }

    const tone = sla.state === 'breached' ? 'danger' : sla.state === 'approaching' ? 'warning' : sla.state === 'fulfilled' ? 'success' : 'neutral';

    return (
        <div className="rounded-xl border border-slate-200 bg-slate-50/70 p-3">
            <div className="flex items-center justify-between gap-2">
                <p className="truncate text-xs font-semibold text-slate-800">{sla.policy?.name || 'Service level'}</p>
                <Badge tone={tone}>{humanize(sla.state)}</Badge>
            </div>
            <dl className="mt-3 grid grid-cols-2 gap-3 border-t border-slate-200/80 pt-3 text-xs">
                <div><dt className="text-slate-400">Next response</dt><dd className="mt-1 font-medium text-slate-700">{dateTime(sla.next_response_due_at)}</dd></div>
                <div><dt className="text-slate-400">Resolution</dt><dd className="mt-1 font-medium text-slate-700">{dateTime(sla.resolution_due_at)}</dd></div>
            </dl>
        </div>
    );
}

/**
 * Who is answering this conversation.
 *
 * Worth showing prominently: taking over from the AI is *implicit* — it
 * happens the moment a teammate sends a reply — so without this the bot going
 * quiet on a thread has no visible cause and reads as auto-reply being broken.
 */
function ControlStateBadge({ state }) {
    if (state === 'ai' || !state) return null;

    return state === 'pending_human'
        ? <Badge tone="warning">Waiting for a teammate</Badge>
        : <Badge tone="neutral">You are answering, AI paused</Badge>;
}

function DaySeparator({ children }) {
    return (
        <div className="flex items-center gap-3 py-2">
            <span className="h-px flex-1 bg-gradient-to-r from-transparent via-slate-200 to-slate-200 dark:via-slate-700 dark:to-slate-700" aria-hidden="true" />
            <span className="shrink-0 rounded-full border border-slate-200/80 bg-white/90 px-2.5 py-1 text-[10px] font-semibold text-slate-500 shadow-sm backdrop-blur dark:border-slate-700 dark:bg-slate-900/90 dark:text-slate-400">
                {children}
            </span>
            <span className="h-px flex-1 bg-gradient-to-l from-transparent via-slate-200 to-slate-200 dark:via-slate-700 dark:to-slate-700" aria-hidden="true" />
        </div>
    );
}

function MessageBubble({ message, contactName }) {
    const outbound = message.direction === 'outbound';
    const sentAt = message.sent_at || message.created_at;
    const aiGenerated = Boolean(message.metadata?.ai_generated);

    return (
        <article className={`flex items-end gap-2 ${outbound ? 'justify-end' : 'justify-start'}`}>
            {!outbound && (
                <Avatar name={message.sender_name || contactName} size="sm" className="!h-6 !w-6 !text-[10px] mb-5 hidden sm:flex" />
            )}

            <div className={`min-w-0 max-w-[90%] sm:max-w-[78%] lg:max-w-[70%] ${outbound ? 'items-end' : 'items-start'} flex flex-col`}>
                <div
                    className={`w-fit max-w-full rounded-2xl px-3.5 py-2.5 text-[13px] leading-5 shadow-[0_1px_2px_rgba(15,23,42,0.04),0_6px_18px_rgba(15,23,42,0.04)] ${
                        outbound
                            ? 'rounded-br-md bg-brand-600 text-white'
                            : 'rounded-bl-md border border-slate-200/80 bg-white text-slate-800 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100'
                    }`}
                >
                    {aiGenerated
                        ? <Markdown text={message.body} className={outbound ? 'pb-prose-invert' : ''} />
                        : <p className="whitespace-pre-wrap break-words">{message.body}</p>}

                    {message.attachments.length > 0 && (
                        <div className={`mt-2.5 space-y-1 border-t pt-2.5 ${outbound ? 'border-white/20' : 'border-slate-100'}`}>
                            {message.attachments.map((attachment) => (
                                <a
                                    key={attachment.public_uuid}
                                    href={attachment.download_url}
                                    className={`flex items-center gap-1.5 text-xs font-medium underline-offset-2 hover:underline ${
                                        outbound ? 'text-white' : 'text-brand-700'
                                    }`}
                                >
                                    <Paperclip className="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                                    <span className="truncate">{attachment.original_filename}</span>
                                </a>
                            ))}
                        </div>
                    )}
                </div>

                <p
                    className="mt-0.5 flex flex-wrap items-center gap-x-1.5 px-1 text-[10px] text-slate-400"
                    title={new Date(sentAt).toLocaleString()}
                >
                    <span className="font-medium text-slate-500">{message.sender_name || contactName}</span>
                    <span aria-hidden="true">·</span>
                    <span>{timeAgo(sentAt)}</span>
                    {aiGenerated && (
                        <>
                            <span aria-hidden="true">·</span>
                            <span className="inline-flex items-center gap-1 font-medium text-brand-600 dark:text-brand-400">
                                <Sparkles className="h-3 w-3" aria-hidden="true" />
                                AI
                            </span>
                        </>
                    )}
                    {outbound && message.status && (
                        <>
                            <span aria-hidden="true">·</span>
                            <span className={message.status === 'failed' ? 'font-semibold text-rose-600' : ''}>{humanize(message.status)}</span>
                        </>
                    )}
                </p>
                {outbound && message.status === 'failed' && message.failure_reason && (
                    <p className="mt-1 max-w-full rounded-md bg-rose-50 px-2 py-1 text-[10px] leading-4 text-rose-700">Not delivered: {message.failure_reason}</p>
                )}
            </div>
        </article>
    );
}

function CopilotPanel({ conversation, ai, replyForm }) {
    const [translating, setTranslating] = useState(false);
    const [language, setLanguage] = useState('');

    // preserveState matters on every one of these: without it, each visit swaps
    // in a fresh page component and any reply the agent was mid-typing — or, for
    // useSuggestion below, the draft that was just placed in the box a moment
    // earlier — is discarded along with it rather than merged with the new props.
    const run = (operation, extra = {}) => router.post(route('tenant.admin.inbox.ai.run', conversation.public_uuid), { operation, ...extra }, { preserveScroll: true, preserveState: true });

    const useSuggestion = (suggestion) => {
        // The draft is still Markdown at this point (the preview above rendered
        // it that way on purpose). A plain <textarea> can't render `**bold**` —
        // it would just land in the compose box, and then in the message sent
        // to the customer, as literal asterisks. One direct conversion, straight
        // into the field: no intermediate editing step for the agent to do by hand.
        replyForm.setData('body', toPlainText(suggestion.text));
        router.post(route('tenant.admin.ai.suggestions.feedback', suggestion.public_uuid), { decision: 'accepted' }, { preserveScroll: true, preserveState: true });
    };

    const reject = (suggestion) => router.post(route('tenant.admin.ai.suggestions.feedback', suggestion.public_uuid), { decision: 'rejected' }, { preserveScroll: true, preserveState: true });

    const translate = () => {
        const value = language.trim();
        if (!value) return;

        run('translate', { text: replyForm.data.body, language: value });
        setTranslating(false);
        setLanguage('');
    };

    const latestDraft = ai?.suggestions?.find((item) => ['draft', 'rewrite', 'translate'].includes(item.type) && item.status === 'generated');
    const hasDraftText = Boolean(replyForm.data.body.trim());

    return (
        <section className="border-b border-slate-100 bg-white">
            <div className="flex items-start gap-2.5 border-b border-slate-100 bg-white px-4 py-3.5">
                <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-brand-500/10 text-brand-600 dark:text-brand-400">
                    <Sparkles className="h-4 w-4" strokeWidth={2} aria-hidden="true" />
                </span>

                <div className="min-w-0">
                    <h2 className="text-sm font-semibold text-slate-900">AI copilot</h2>
                    <p className="mt-0.5 text-xs leading-5 text-slate-500">
                        It reads the thread and writes things for you. Nothing reaches the customer until you press send.
                    </p>
                </div>
            </div>

            <div className="space-y-3 p-4">
                {ai?.insight ? (
                    <div className="rounded-lg border border-slate-200 bg-slate-50 p-3">
                        <p className="text-[11px] font-semibold uppercase tracking-[0.08em] text-slate-400">Where this stands</p>

                        {ai.insight.summary && <Markdown text={ai.insight.summary} className="mt-1.5 text-xs" />}

                        <div className="mt-2 flex flex-wrap gap-1.5">
                            {ai.insight.intent && <Badge>{humanize(ai.insight.intent)}</Badge>}
                            {ai.insight.sentiment && <Badge>{humanize(ai.insight.sentiment)}</Badge>}
                            {ai.insight.urgency && (
                                <Badge tone={ai.insight.urgency === 'urgent' ? 'danger' : 'neutral'}>{humanize(ai.insight.urgency)}</Badge>
                            )}
                        </div>
                    </div>
                ) : (
                    <p className="rounded-lg border border-dashed border-slate-200 px-3 py-2.5 text-xs leading-5 text-slate-500">
                        Nothing read yet. Ask for a catch-up and it will tell you what this conversation is about.
                    </p>
                )}

                <div className="grid grid-cols-2 gap-2">
                    <Button size="sm" variant="secondary" onClick={() => run('summary')}>Catch me up</Button>
                    <Button size="sm" variant="secondary" onClick={() => run('classify')}>What is this about</Button>
                    <Button size="sm" icon={Wand2} onClick={() => run('draft')}>Write a reply</Button>
                    <Button size="sm" variant="secondary" onClick={() => run('suggest')}>What should I do</Button>
                </div>

                {hasDraftText && (
                    <div className="grid grid-cols-2 gap-2 border-t border-slate-100 pt-3">
                        <Button size="sm" variant="ghost" onClick={() => run('rewrite', { text: replyForm.data.body })}>Polish my draft</Button>
                        <Button size="sm" variant="ghost" icon={Languages} onClick={() => setTranslating((open) => !open)}>Translate it</Button>
                    </div>
                )}

                {hasDraftText && translating && (
                    <div className="rounded-lg border border-slate-200 bg-slate-50 p-3">
                        <label htmlFor="copilot-language" className="text-xs font-medium text-slate-600">
                            Which language should I put it in?
                        </label>

                        <div className="mt-2 flex gap-2">
                            <input
                                id="copilot-language"
                                value={language}
                                onChange={(event) => setLanguage(event.target.value)}
                                onKeyDown={(event) => event.key === 'Enter' && translate()}
                                placeholder="Spanish, Nepali, Japanese…"
                                className="h-9 w-full rounded-lg border border-slate-200 bg-white px-3 text-xs text-slate-900 placeholder:text-slate-400 focus:border-brand-300 focus:ring-2 focus:ring-brand-100"
                            />
                            <Button size="sm" onClick={translate} disabled={!language.trim()}>Go</Button>
                        </div>
                    </div>
                )}

                {latestDraft && (
                    <div className="rounded-lg border border-brand-500/25 bg-brand-500/5 p-3">
                        <p className="text-[11px] font-semibold uppercase tracking-[0.08em] text-brand-700 dark:text-brand-400">
                            Here is a draft
                        </p>

                        <div className="mt-2 text-xs leading-6 text-slate-700">
                            <Markdown text={latestDraft.text} />
                        </div>

                        {latestDraft.citations?.length > 0 && (
                            <ol className="mt-2.5 space-y-1 border-t border-brand-500/20 pt-2.5 text-[11px] text-slate-500">
                                {latestDraft.citations.map((citation, index) => (
                                    <li key={index}>[{index + 1}] {citation.document_title || citation.url || 'Workspace source'}</li>
                                ))}
                            </ol>
                        )}

                        <div className="mt-3 flex gap-2">
                            <Button size="sm" icon={Check} onClick={() => useSuggestion(latestDraft)}>Use this</Button>
                            <Button size="sm" variant="ghost" icon={X} onClick={() => reject(latestDraft)}>Not useful</Button>
                        </div>
                    </div>
                )}
            </div>
        </section>
    );
}

/**
 * Internal notes live here rather than in the thread.
 *
 * Mixing them into the conversation meant the one thing that must never reach
 * the customer sat in the same column as everything that does, told apart only
 * by colour. A separate panel makes the boundary structural.
 */
function NotesPanel({ conversation, notes, canReply }) {
    const note = useForm({ body: '', message_type: 'note' });

    const save = (event) => {
        event.preventDefault();
        note.post(route('tenant.admin.inbox.reply', conversation.public_uuid), {
            preserveScroll: true,
            onSuccess: () => note.reset('body'),
        });
    };

    return (
        <section className="border-b border-slate-100 bg-amber-50/45 px-4 py-4">
            <h2 className="flex items-center gap-1.5 text-[11px] font-semibold uppercase tracking-[0.1em] text-amber-700 dark:text-amber-300">
                <StickyNote className="h-3.5 w-3.5" aria-hidden="true" />
                Internal notes
            </h2>

            <p className="mt-1 text-[11px] leading-5 text-slate-500">
                Only your team sees these. Nothing here ever reaches the customer.
            </p>

            {notes.length > 0 && (
                <ol className="mt-3 space-y-2.5">
                    {notes.map((entry) => (
                        <li key={entry.public_uuid} className="rounded-lg border border-amber-500/20 bg-white p-2.5">
                            <p className="whitespace-pre-wrap text-xs leading-5 text-slate-700">{entry.body}</p>
                            <p
                                className="mt-1.5 text-[11px] text-slate-400"
                                title={new Date(entry.sent_at || entry.created_at).toLocaleString()}
                            >
                                {entry.sender_name || 'Teammate'} · {timeAgo(entry.sent_at || entry.created_at)}
                            </p>
                        </li>
                    ))}
                </ol>
            )}

            {canReply && (
                <form onSubmit={save} className="mt-3">
                    <Textarea
                        rows={2}
                        value={note.data.body}
                        onChange={(event) => note.setData('body', event.target.value)}
                        placeholder={notes.length ? 'Add another note…' : 'Leave context for whoever picks this up next. Mention someone with @name.'}
                        error={!!note.errors.body}
                        className="text-xs"
                    />

                    <div className="mt-2 flex justify-end">
                        <Button type="submit" size="sm" variant="secondary" loading={note.processing} disabled={!note.data.body.trim()}>
                            Save note
                        </Button>
                    </div>
                </form>
            )}
        </section>
    );
}

function RailSection({ title, children }) {
    return (
        <section className="border-b border-slate-100 bg-white last:border-b-0 dark:border-slate-800 dark:bg-slate-950">
            <div className="w-full px-4 pb-1 pt-4">
                <h2 className="text-[10px] font-bold uppercase tracking-[0.14em] text-slate-400 dark:text-slate-500">{title}</h2>
            </div>
            <div className="px-4 pb-4 pt-2.5">{children}</div>
        </section>
    );
}

function Labelled({ label, children }) {
    return (
        <label className="block">
            <span className="mb-1 block text-xs font-medium text-slate-600">{label}</span>
            {children}
        </label>
    );
}

export default function Show({ conversation, messages, users, teams, ai, sla, replyTarget = {} }) {
    const permissions = usePage().props.auth?.permissions || [];
    const form = useForm({ body: '', message_type: 'text' });
    const threadRef = useRef(null);
    const [panelTab, setPanelTab] = useState('details');
    const [showContext, setShowContext] = useState(false);

    const submit = (event) => {
        event.preventDefault();
        const noteMode = form.data.message_type === 'note';
        if (!form.data.body.trim() || (!noteMode && !replyTarget.available) || form.processing) return;
        form.post(route('tenant.admin.inbox.reply', conversation.public_uuid), { preserveScroll: true, onSuccess: () => form.reset('body') });
    };

    const update = (data) => router.put(route('tenant.admin.inbox.update', conversation.public_uuid), data, { preserveScroll: true });
    const assign = (key, value) => router.post(route('tenant.admin.inbox.assign', conversation.public_uuid), {
        assignee_id: key === 'assignee_id' ? value : conversation.assignee_id,
        team_id: key === 'team_id' ? value : conversation.team_id,
    }, { preserveScroll: true });

    // Newest message at the bottom is where the conversation actually is.
    const ordered = [...messages.data].reverse();
    const thread = ordered.filter((message) => message.direction !== 'internal');
    const notes = ordered.filter((message) => message.direction === 'internal');
    const internalNote = form.data.message_type === 'note';
    const canSubmit = Boolean(form.data.body.trim()) && (internalNote || replyTarget.available) && !form.processing;
    const panelTabs = [
        { key: 'details', label: 'Details' },
        ...(permissions.includes('inbox.assign') ? [{ key: 'assignment', label: 'Assignment' }] : []),
        ...(ai ? [{ key: 'ai', label: 'AI' }] : []),
        { key: 'notes', label: `Notes${notes.length ? ` (${notes.length})` : ''}` },
    ];

    const runComposerAI = (operation) => {
        setShowContext(true);
        setPanelTab('ai');
        router.post(route('tenant.admin.inbox.ai.run', conversation.public_uuid), {
            operation,
            ...(operation === 'rewrite' ? { text: form.data.body } : {}),
        }, { preserveScroll: true, preserveState: true });
    };

    useEffect(() => {
        const node = threadRef.current;
        if (node) node.scrollTop = node.scrollHeight;
    }, [messages.data.length]);

    let lastDay = null;

    return (
        <AuthenticatedLayout title="Inbox" flush>
            <Head title={conversation.subject || conversation.contact.display_name} />

            {/* No min-h floor here on purpose: on a short viewport, a minimum
                height taller than what's actually available made this whole
                block overflow its scroll container, which pushed the reply
                box off-screen with no visible scrollbar to explain why. The
                thread list shrinking on a short screen is normal; the
                composer disappearing is not. */}
            <div className="flex h-[calc(100dvh-4rem)] flex-col overflow-hidden bg-slate-100/70 dark:bg-slate-950">
                {/* Fixed conversation/contact header. The page itself never scrolls. */}
                <header className="relative z-30 flex w-full shrink-0 items-center gap-3 border-b border-slate-200/80 bg-white/95 px-3.5 py-3 shadow-[0_1px_0_rgba(15,23,42,0.02)] backdrop-blur-xl dark:border-slate-800 dark:bg-slate-950/95 sm:px-5">
                    <Link
                        href={route('tenant.admin.inbox.index')}
                        aria-label="Back to inbox"
                        className="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl border border-slate-200/80 bg-white text-slate-500 shadow-sm transition hover:-translate-x-0.5 hover:bg-slate-50 hover:text-slate-900 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-400 dark:hover:text-white"
                    >
                        <ArrowLeft className="h-4 w-4" aria-hidden="true" />
                    </Link>

                    <div className="relative shrink-0">
                        <Avatar name={conversation.contact.display_name} size="md" />
                        <span className="absolute -bottom-0.5 -right-0.5 h-3 w-3 rounded-full border-2 border-white bg-emerald-500 dark:border-slate-950" aria-hidden="true" />
                    </div>

                    <div className="min-w-0 flex-1">
                        <div className="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-0.5">
                            <h1 className="truncate text-sm font-bold tracking-[-0.01em] text-slate-950 dark:text-white">{conversation.subject || 'Conversation'}</h1>
                            <span className="text-xs font-semibold text-brand-700 dark:text-brand-300">{conversation.contact.display_name}</span>
                        </div>
                        <div className="mt-1 flex min-w-0 flex-wrap items-center gap-x-3 gap-y-1 text-[11px] text-slate-500 dark:text-slate-400">
                            <span className="inline-flex min-w-0 items-center gap-1"><Mail className="h-3 w-3 shrink-0" /><span className="truncate">{conversation.contact.email || 'No email'}</span></span>
                            {conversation.contact.secondary_email && <span className="inline-flex min-w-0 items-center gap-1"><Mail className="h-3 w-3 shrink-0" /><span className="truncate">{conversation.contact.secondary_email}</span></span>}
                            <span className="inline-flex items-center gap-1"><Phone className="h-3 w-3 shrink-0" />{conversation.contact.phone || 'No phone'}</span>
                            {conversation.contact.secondary_phone && <span className="inline-flex items-center gap-1"><Phone className="h-3 w-3 shrink-0" />{conversation.contact.secondary_phone}</span>}
                            <span className="inline-flex min-w-0 items-center gap-1"><Building2 className="h-3 w-3 shrink-0" /><span className="truncate">{conversation.contact.company?.name || 'No company'}</span></span>
                            <span className="rounded-md bg-slate-100 px-1.5 py-0.5 font-semibold capitalize text-slate-600 dark:bg-slate-800 dark:text-slate-300">{humanize(conversation.channel?.name || conversation.channel?.type)}</span>
                            {conversation.contact.country && <span>{conversation.contact.country}</span>}
                            {conversation.contact.preferred_language && <span className="inline-flex items-center gap-1"><Languages className="h-3 w-3" />{conversation.contact.preferred_language.toUpperCase()}</span>}
                            {conversation.contact.timezone && <span>{conversation.contact.timezone}</span>}
                        </div>
                    </div>

                    <div className="hidden shrink-0 items-center gap-2 sm:flex">
                        <Badge tone="neutral">{humanize(conversation.status)}</Badge>
                        <ControlStateBadge state={conversation.control_state} />
                        <Badge tone={priorityTones[conversation.priority] || 'neutral'}>{humanize(conversation.priority)}</Badge>
                    </div>
                    <Button size="md" variant="secondary" className="shrink-0" aria-expanded={showContext} aria-controls="conversation-context" onClick={() => setShowContext(!showContext)}>
                        {showContext ? 'Hide details' : 'Details'}
                    </Button>
                </header>

                <div className={`relative grid min-h-0 flex-1 ${showContext ? 'xl:grid-cols-[minmax(0,1fr)_19rem]' : 'grid-cols-1'}`}>
                    {/* Main thread has its own scrollbar between fixed header and fixed composer. */}
                    <main className="flex min-h-0 min-w-0 flex-col overflow-hidden bg-white dark:bg-slate-950">
                        <div
                            ref={threadRef}
                            className="sidebar-scroll min-h-0 flex-1 overflow-y-auto overscroll-contain [scrollbar-width:thin] [scrollbar-color:rgb(203_213_225)_transparent] [&::-webkit-scrollbar]:w-1.5 [&::-webkit-scrollbar-track]:bg-transparent [&::-webkit-scrollbar-thumb]:rounded-full [&::-webkit-scrollbar-thumb]:bg-slate-300/80 hover:[&::-webkit-scrollbar-thumb]:bg-slate-400/80 dark:[scrollbar-color:rgb(71_85_105)_transparent] dark:[&::-webkit-scrollbar-thumb]:bg-slate-700 bg-[radial-gradient(circle_at_top,rgba(248,250,252,0.95),rgba(248,250,252,0.55)_34%,rgba(255,255,255,1)_72%)] px-3 py-5 dark:bg-none dark:bg-slate-950 sm:px-5"
                        >
                            <div className="mx-auto w-full max-w-5xl space-y-3">
                                {thread.map((message) => {
                                    const day = dayLabel(message.sent_at || message.created_at);
                                    const showDay = day !== lastDay;
                                    lastDay = day;

                                    return (
                                        <div key={message.public_uuid} className="space-y-3">
                                            {showDay && <DaySeparator>{day}</DaySeparator>}
                                            <MessageBubble message={message} contactName={conversation.contact.display_name} />
                                        </div>
                                    );
                                })}

                                {thread.length === 0 && (
                                    <div className="flex min-h-[24rem] items-center justify-center text-center">
                                        <div className="rounded-2xl border border-dashed border-slate-200 bg-white/80 px-10 py-12 shadow-sm dark:border-slate-800 dark:bg-slate-900/60">
                                            <span className="mx-auto flex h-11 w-11 items-center justify-center rounded-2xl bg-slate-100 dark:bg-slate-800">
                                                <MessageSquareText className="h-5 w-5 text-slate-400" aria-hidden="true" />
                                            </span>
                                            <p className="mt-3 text-sm font-semibold text-slate-700 dark:text-slate-200">No messages on this thread yet</p>
                                            <p className="mt-1 text-xs text-slate-400">Start the conversation from the reply box below.</p>
                                        </div>
                                    </div>
                                )}
                            </div>
                        </div>

                        {messages.links?.length > 3 && (
                            <div className="shrink-0 border-t border-slate-100 bg-white px-4 py-2.5 dark:border-slate-800 dark:bg-slate-950 sm:px-5">
                                <Pagination links={messages.links} />
                            </div>
                        )}

                        {permissions.includes('inbox.reply') && (
                            <form
                                onSubmit={submit}
                                className="relative z-30 shrink-0 border-t border-slate-200/80 bg-white/95 px-3 pb-3 pt-2.5 shadow-[0_-14px_38px_rgba(15,23,42,0.07)] backdrop-blur-xl dark:border-slate-800 dark:bg-slate-950/95 sm:px-5 sm:pb-4"
                            >
                                <div className="mx-auto w-full max-w-5xl">
                                    <div className="mb-2 flex items-center justify-between gap-3 text-[11px]">
                                        <div className="inline-flex rounded-lg bg-slate-100 p-0.5 dark:bg-slate-800">
                                            <button type="button" onClick={() => { form.clearErrors('body'); form.setData('message_type', 'text'); }} className={`rounded-md px-2.5 py-1 font-semibold transition ${!internalNote ? 'bg-white text-brand-700 shadow-sm dark:bg-slate-700 dark:text-brand-300' : 'text-slate-500'}`}>Reply</button>
                                            <button type="button" onClick={() => { form.clearErrors('body'); form.setData('message_type', 'note'); }} className={`rounded-md px-2.5 py-1 font-semibold transition ${internalNote ? 'bg-amber-50 text-amber-700 shadow-sm dark:bg-amber-500/15 dark:text-amber-300' : 'text-slate-500'}`}>Internal note</button>
                                        </div>
                                        {internalNote ? (
                                            <span className="rounded-full bg-amber-50 px-2.5 py-1 font-semibold text-amber-700 dark:bg-amber-500/10 dark:text-amber-300">Visible to your team only</span>
                                        ) : replyTarget.available ? (
                                            <span className="hidden max-w-[45%] truncate rounded-full border border-brand-100 bg-brand-50 px-2.5 py-1 font-medium capitalize text-brand-700 dark:border-brand-500/20 dark:bg-brand-500/10 dark:text-brand-300 sm:block">
                                                {humanize(replyTarget.channel)} · {replyTarget.label || conversation.contact.display_name}
                                            </span>
                                        ) : (
                                            <span className="rounded-full bg-rose-50 px-2.5 py-1 font-semibold text-rose-700 dark:bg-rose-500/10 dark:text-rose-300">No reachable recipient</span>
                                        )}
                                    </div>

                                    <div className={`overflow-hidden rounded-xl border bg-white shadow-[0_4px_18px_rgba(15,23,42,0.05)] transition-all duration-200 focus-within:ring-2 dark:bg-slate-900 ${form.errors.body ? 'border-rose-300 focus-within:ring-rose-100 dark:border-rose-500/50' : internalNote ? 'border-amber-200 focus-within:border-amber-400 focus-within:ring-amber-100 dark:border-amber-500/30' : 'border-slate-200 focus-within:border-brand-400 focus-within:ring-brand-100 dark:border-slate-700 dark:focus-within:border-brand-500 dark:focus-within:ring-brand-500/10'}`}>
                                        <Textarea
                                            value={form.data.body}
                                            onChange={(event) => form.setData('body', event.target.value)}
                                            onKeyDown={(event) => {
                                                if ((event.metaKey || event.ctrlKey) && event.key === 'Enter') submit(event);
                                            }}
                                            rows={2}
                                            placeholder={internalNote ? 'Leave context for your teammates…' : `Write back to ${conversation.contact.display_name.split(' ')[0]}…`}
                                            disabled={!internalNote && !replyTarget.available}
                                            className="min-h-[58px] resize-none !rounded-none !border-0 !bg-transparent px-3.5 py-2.5 !shadow-none focus:!border-0 focus:!ring-0 dark:!text-slate-100"
                                        />

                                        <div className="flex items-center justify-between gap-3 border-t border-slate-100 bg-slate-50/70 px-2.5 py-2 dark:border-slate-800 dark:bg-slate-900/80">
                                            <div className="flex min-w-0 items-center gap-1">
                                                {ai && !internalNote && <button type="button" onClick={() => runComposerAI('draft')} className="inline-flex items-center gap-1 rounded-md px-2 py-1 text-[10px] font-semibold text-brand-700 hover:bg-brand-50 dark:text-brand-300"><Sparkles className="h-3 w-3" />Draft</button>}
                                                {ai && !internalNote && form.data.body.trim() && <button type="button" onClick={() => runComposerAI('rewrite')} className="inline-flex items-center gap-1 rounded-md px-2 py-1 text-[10px] font-semibold text-slate-600 hover:bg-slate-100 dark:text-slate-300"><Wand2 className="h-3 w-3" />Polish</button>}
                                                <span className="hidden text-[10px] text-slate-400 sm:inline">{form.data.body.length.toLocaleString()} / 50,000</span>
                                            </div>
                                            <Button type="submit" variant={internalNote ? 'secondary' : 'brand'} size="sm" icon={internalNote ? StickyNote : Send} loading={form.processing} disabled={!canSubmit}>
                                                {internalNote ? 'Add note' : 'Send reply'}
                                            </Button>
                                        </div>
                                    </div>

                                    {form.errors.body && <p className="mt-1.5 text-xs text-rose-600 dark:text-rose-400">{form.errors.body}</p>}
                                    {!internalNote && !replyTarget.available && <p className="mt-1.5 text-xs leading-5 text-rose-600 dark:text-rose-400">Add a valid contact method for this channel before replying, or switch to an internal note.</p>}
                                </div>
                            </form>
                        )}
                    </main>

                    {/* Right rail has a completely separate scrollbar. Tabs stay pinned. */}
                    <aside id="conversation-context" aria-label="Conversation details" className={`${showContext ? 'flex' : 'hidden'} absolute inset-0 z-20 min-h-0 min-w-0 flex-col overflow-hidden border-t border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-950 xl:static xl:border-l xl:border-t-0`}>
                        <nav className="relative z-20 grid shrink-0 border-b border-slate-200/80 bg-white/95 px-2 pt-2 backdrop-blur-xl dark:border-slate-800 dark:bg-slate-950/95" style={{ gridTemplateColumns: `repeat(${panelTabs.length}, minmax(0, 1fr))` }} aria-label="Conversation context">
                        {panelTabs.map((tab) => (
                            <button key={tab.key} type="button" onClick={() => setPanelTab(tab.key)} aria-current={panelTab === tab.key ? 'page' : undefined} className={`relative px-2 py-2.5 text-xs font-semibold transition-colors ${panelTab === tab.key ? 'text-brand-700' : 'text-slate-500 hover:text-slate-900'}`}>
                                {tab.label}
                                <span className={`absolute inset-x-2 bottom-0 h-0.5 rounded-t-full ${panelTab === tab.key ? 'bg-brand-600' : 'bg-transparent'}`} aria-hidden="true" />
                            </button>
                        ))}
                    </nav>

                    <div className="sidebar-scroll min-h-0 flex-1 overflow-y-auto overscroll-contain [scrollbar-width:thin] [scrollbar-color:rgb(203_213_225)_transparent] [&::-webkit-scrollbar]:w-1.5 [&::-webkit-scrollbar-track]:bg-transparent [&::-webkit-scrollbar-thumb]:rounded-full [&::-webkit-scrollbar-thumb]:bg-slate-300/80 hover:[&::-webkit-scrollbar-thumb]:bg-slate-400/80 dark:[scrollbar-color:rgb(71_85_105)_transparent] dark:[&::-webkit-scrollbar-thumb]:bg-slate-700">
                    {panelTab === 'details' && <>
                    <RailSection title="At a glance">
                        <div className="grid grid-cols-2 gap-2">
                            <div className="rounded-xl border border-slate-100 bg-slate-50/80 p-2.5 dark:border-slate-800 dark:bg-slate-900/70"><p className="text-[10px] font-bold uppercase tracking-wide text-slate-400">Owner</p><p className="mt-1 truncate text-xs font-semibold text-slate-700">{conversation.assignee?.name || 'Unassigned'}</p></div>
                            <div className="rounded-xl border border-slate-100 bg-slate-50/80 p-2.5 dark:border-slate-800 dark:bg-slate-900/70"><p className="text-[10px] font-bold uppercase tracking-wide text-slate-400">Team</p><p className="mt-1 truncate text-xs font-semibold text-slate-700">{conversation.team?.name || 'No team'}</p></div>
                            <div className="rounded-xl border border-slate-100 bg-slate-50/80 p-2.5 dark:border-slate-800 dark:bg-slate-900/70"><p className="text-[10px] font-bold uppercase tracking-wide text-slate-400">Channel</p><p className="mt-1 truncate text-xs font-semibold capitalize text-slate-700">{humanize(conversation.channel?.type || conversation.channel?.name)}</p></div>
                            <div className="rounded-xl border border-slate-100 bg-slate-50/80 p-2.5 dark:border-slate-800 dark:bg-slate-900/70"><p className="text-[10px] font-bold uppercase tracking-wide text-slate-400">Messages</p><p className="mt-1 flex items-center gap-1 text-xs font-semibold text-slate-700"><MessageSquareText className="h-3.5 w-3.5 text-brand-600" />{conversation.message_count || 0}</p></div>
                        </div>
                        {conversation.tags?.length > 0 && <div className="mt-3 flex flex-wrap gap-1.5">{conversation.tags.map((tag) => <Badge key={tag.public_uuid}>{tag.name}</Badge>)}</div>}
                    </RailSection>

                    <RailSection title="Service level">
                        <ServiceLevel sla={sla} />
                    </RailSection>

                    <RailSection title="Customer">
                        <Link
                            href={route('tenant.admin.customers.contacts.show', conversation.contact.public_uuid)}
                            className="flex items-center gap-2.5 rounded-xl border border-transparent p-2 transition-colors hover:border-slate-100 hover:bg-slate-50 dark:hover:border-slate-800 dark:hover:bg-slate-900"
                        >
                            <Avatar name={conversation.contact.display_name} size="sm" />
                            <span className="min-w-0">
                                <span className="block truncate text-sm font-semibold text-brand-700">{conversation.contact.display_name}</span>
                                <span className="block truncate text-xs text-slate-500">View full profile</span>
                            </span>
                        </Link>

                        <dl className="mt-3 space-y-2 border-t border-slate-100 pt-3 text-xs">
                            <div className="flex items-center gap-2 text-slate-600">
                                <Mail className="h-3.5 w-3.5 shrink-0 text-slate-400" aria-hidden="true" />
                                <span className="truncate">{conversation.contact.email || 'No email on file'}</span>
                            </div>

                            {conversation.contact.phone && <div className="flex items-center gap-2 text-slate-600"><Phone className="h-3.5 w-3.5 shrink-0 text-slate-400" aria-hidden="true" /><span className="truncate">{conversation.contact.phone}</span></div>}

                            <div className="flex items-center gap-2 text-slate-600">
                                <Building2 className="h-3.5 w-3.5 shrink-0 text-slate-400" aria-hidden="true" />
                                <span className="truncate">{conversation.contact.company?.name || 'No company'}</span>
                            </div>
                        </dl>
                    </RailSection>

                    <RailSection title="Manage conversation">
                        <div className="space-y-3">
                            <Labelled label="Status">
                                <Select value={conversation.status} onChange={(event) => update({ status: event.target.value })}>
                                    <option value="open">Open</option>
                                    <option value="pending">Pending</option>
                                    <option value="waiting_on_customer">Waiting on customer</option>
                                    <option value="resolved">Resolved</option>
                                    <option value="closed">Closed</option>
                                </Select>
                            </Labelled>

                            <Labelled label="Priority">
                                <Select value={conversation.priority} onChange={(event) => update({ priority: event.target.value })}>
                                    <option value="low">Low</option>
                                    <option value="normal">Normal</option>
                                    <option value="high">High</option>
                                    <option value="urgent">Urgent</option>
                                </Select>
                            </Labelled>

                            <div className="flex flex-col gap-2 border-t border-slate-100 pt-3">
                                <Button
                                    variant="secondary"
                                    size="sm"
                                    icon={Bell}
                                    onClick={() => router.post(route('tenant.admin.inbox.follow', conversation.public_uuid))}
                                >
                                    Follow or unfollow
                                </Button>

                                {conversation.control_state === 'human' && (
                                    <Button
                                        variant="secondary"
                                        size="sm"
                                        icon={Bot}
                                        onClick={() => router.post(route('tenant.admin.inbox.return-to-ai', conversation.public_uuid), {}, { preserveScroll: true })}
                                    >
                                        Let the AI answer again
                                    </Button>
                                )}
                            </div>
                        </div>
                    </RailSection>
                    </>}

                    {panelTab === 'assignment' && permissions.includes('inbox.assign') && (
                        <RailSection title="Assignment">
                            <div className="rounded-xl border border-brand-100 bg-brand-50/60 p-3 dark:border-brand-500/20 dark:bg-brand-500/5">
                                <p className="text-xs font-semibold text-slate-800 dark:text-slate-200">Route this conversation</p>
                                <p className="mt-1 text-[11px] leading-5 text-slate-500">Choose the responsible team and teammate. Changes apply immediately.</p>
                            </div>
                            <div className="mt-4 space-y-4">
                                <Labelled label="Team">
                                    <Select value={conversation.team_id || ''} onChange={(event) => assign('team_id', event.target.value || null)}>
                                        <option value="">No team</option>
                                        {teams.map((team) => <option key={team.id} value={team.id}>{team.name}</option>)}
                                    </Select>
                                </Labelled>
                                <Labelled label="Owner">
                                    <Select value={conversation.assignee_id || ''} onChange={(event) => assign('assignee_id', event.target.value || null)}>
                                        <option value="">Nobody yet</option>
                                        {users.map((user) => <option key={user.id} value={user.id}>{user.name}</option>)}
                                    </Select>
                                </Labelled>
                            </div>
                            <div className="mt-4 grid grid-cols-2 gap-2 border-t border-slate-100 pt-4 dark:border-slate-800">
                                <div className="rounded-lg bg-slate-50 p-2.5 dark:bg-slate-900"><p className="text-[10px] font-bold uppercase tracking-wide text-slate-400">Current team</p><p className="mt-1 truncate text-xs font-semibold text-slate-700 dark:text-slate-200">{conversation.team?.name || 'No team'}</p></div>
                                <div className="rounded-lg bg-slate-50 p-2.5 dark:bg-slate-900"><p className="text-[10px] font-bold uppercase tracking-wide text-slate-400">Current owner</p><p className="mt-1 truncate text-xs font-semibold text-slate-700 dark:text-slate-200">{conversation.assignee?.name || 'Unassigned'}</p></div>
                            </div>
                        </RailSection>
                    )}

                    {panelTab === 'ai' && ai && <CopilotPanel conversation={conversation} ai={ai} replyForm={form} />}

                    {panelTab === 'notes' && <NotesPanel
                        conversation={conversation}
                        notes={notes}
                        canReply={permissions.includes('inbox.reply')}
                    />}
                    </div>
                    </aside>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
