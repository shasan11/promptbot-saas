import EngagementShell from '@/Components/Tenant/Engagement/EngagementShell';
import Button from '@/Components/UI/Button';
import FormField from '@/Components/UI/FormField';
import Input from '@/Components/UI/Input';
import Markdown from '@/Components/UI/Markdown';
import Select from '@/Components/UI/Select';
import Textarea from '@/Components/UI/Textarea';
import { Head, useForm } from '@inertiajs/react';
import { AlertTriangle, Play, Plus, X } from 'lucide-react';
import { useState } from 'react';
import useConfirm from '@/Lib/useConfirm';

function ErrorSummary({ errors }) {
    const messages = Object.entries(errors);
    if (!messages.length) return null;

    return (
        <div id="bot-profile-form-errors" role="alert" className="rounded-lg border border-rose-500/30 bg-rose-500/10 p-4">
            <div className="flex gap-3">
                <AlertTriangle className="mt-0.5 h-5 w-5 shrink-0 text-rose-600 dark:text-rose-400" />
                <div>
                    <h2 className="text-sm font-bold text-rose-700 dark:text-rose-300">Bot profile could not be saved</h2>
                    <ul className="mt-2 list-disc space-y-1 pl-4 text-xs text-rose-600 dark:text-rose-300">
                        {messages.map(([key, message]) => <li key={key}>{message}</li>)}
                    </ul>
                </div>
            </div>
        </div>
    );
}

function Section({ title, description, children, columns = 2 }) {
    return (
        <section className="rounded-lg border border-slate-200 bg-white p-5 shadow-soft">
            <h2 className="text-sm font-bold text-slate-900">{title}</h2>
            {description && <p className="mt-1 text-xs text-slate-500">{description}</p>}
            <div className={`mt-4 grid gap-4 ${columns === 2 ? 'md:grid-cols-2' : ''}`}>{children}</div>
        </section>
    );
}

function Toggle({ checked, onChange, label, hint }) {
    return (
        <label className="flex items-start gap-2.5 rounded-lg border border-slate-200 p-3">
            <input type="checkbox" checked={checked} onChange={(event) => onChange(event.target.checked)} className="mt-0.5 rounded border-slate-300 text-brand-600 focus:ring-brand-500" />
            <span>
                <span className="block text-sm font-medium text-slate-700">{label}</span>
                <span className="mt-0.5 block text-[11px] leading-4 text-slate-500">{hint}</span>
            </span>
        </label>
    );
}

/**
 * A list of short strings edited as chips.
 *
 * Used for preferred/avoided terms. A textarea would be simpler, but these
 * values are concatenated into a system prompt one-per-item, and a free-text
 * box invites a paragraph where a term list is wanted.
 */
function ChipList({ values, onChange, placeholder, max }) {
    const [draft, setDraft] = useState('');
    const items = values || [];

    const add = () => {
        const value = draft.trim();
        if (!value || items.includes(value) || items.length >= max) return;
        onChange([...items, value]);
        setDraft('');
    };

    return (
        <div>
            <div className="flex flex-wrap gap-1.5">
                {items.map((item) => (
                    <span key={item} className="inline-flex items-center gap-1 rounded-full bg-slate-100 py-1 pl-2.5 pr-1 text-xs text-slate-700">
                        {item}
                        <button type="button" onClick={() => onChange(items.filter((value) => value !== item))} className="rounded-full p-0.5 text-slate-400 hover:bg-slate-200 hover:text-slate-700" aria-label={`Remove ${item}`}>
                            <X className="h-3 w-3" />
                        </button>
                    </span>
                ))}
                {!items.length && <span className="text-xs text-slate-400">None yet.</span>}
            </div>
            <div className="mt-2 flex gap-2">
                <Input
                    value={draft}
                    onChange={(event) => setDraft(event.target.value)}
                    onKeyDown={(event) => { if (event.key === 'Enter') { event.preventDefault(); add(); } }}
                    placeholder={placeholder}
                    disabled={items.length >= max}
                />
                <Button type="button" variant="secondary" size="sm" icon={Plus} onClick={add} disabled={items.length >= max}>Add</Button>
            </div>
        </div>
    );
}

/** A short list of example replies, each edited as its own row. */
function ExampleList({ values, onChange, placeholder, max, maxLength }) {
    const items = values || [];

    return (
        <div className="space-y-2">
            {items.map((item, index) => (
                <div key={index} className="flex gap-2">
                    <Textarea
                        rows={2}
                        maxLength={maxLength}
                        value={item}
                        onChange={(event) => onChange(items.map((value, i) => (i === index ? event.target.value : value)))}
                        placeholder={placeholder}
                    />
                    <button type="button" onClick={() => onChange(items.filter((_, i) => i !== index))} className="self-start rounded-md p-2 text-slate-400 hover:bg-slate-100 hover:text-slate-700" aria-label="Remove example">
                        <X className="h-4 w-4" />
                    </button>
                </div>
            ))}
            <Button type="button" variant="secondary" size="sm" icon={Plus} onClick={() => onChange([...items, ''])} disabled={items.length >= max}>
                Add example
            </Button>
        </div>
    );
}

const TONE_LABELS = {
    professional: 'Professional: courteous and neutral',
    friendly: 'Friendly: warm, like a helpful colleague',
    casual: 'Casual: plain, everyday language',
    empathetic: 'Empathetic: acknowledges how the customer feels first',
    custom: 'Custom: described in the voice notes below',
};

const LENGTH_LABELS = {
    very_short: 'Very short: a single sentence',
    short: 'Short: one or two sentences',
    balanced: 'Balanced: two to four sentences',
    detailed: 'Detailed: caveats and next steps',
};

const KNOWLEDGE_LABELS = {
    off: 'Never look anything up: conversation only',
    optional: 'Look things up when the question needs it (recommended)',
    required: 'Only answer from verified knowledge: never guess',
};

const CITATION_LABELS = {
    hidden: 'Hidden: a natural answer with no source list',
    sources: 'Show sources: a collapsible list under the answer',
    inline: 'Inline markers: [1], [2] in the text itself',
};

const CLARIFICATION_LABELS = {
    best_effort: 'Answer the likely meaning, then offer to clarify',
    ask_when_uncertain: 'Ask when the ambiguity changes the answer',
    strict: 'Always ask before answering anything ambiguous',
};

const HANDOFF_LABELS = {
    immediate: 'Hand over as soon as it is needed',
    after_failures: 'Hand over only after the failure limit below',
    ask_first: 'Offer a teammate and wait for the customer to accept',
};

const SALES_LABELS = {
    support_only: 'Support only: never recommend a purchase',
    soft_recommendations: 'May gently mention a fitting plan after answering',
    product_suggestions: 'May recommend products that fit the described need',
};

const EMOJI_LABELS = { never: 'Never', rare: 'Rarely: at most one', moderate: 'Moderately: up to two' };
const GREETING_LABELS = { default: 'Default', formal: 'Formal', friendly: 'Friendly', custom: 'Custom message' };
const FORMATTING_LABELS = { rich: 'Rich text: bold, lists and links are rendered', plain: 'Plain text only' };
const LANGUAGE_LABELS = {
    match_customer: "Reply in the customer's language",
    fixed: 'Always reply in the default language',
    multilingual: 'Reply in a supported language, otherwise the default',
};

function Options({ values, labels }) {
    return values.map((value) => <option key={value} value={value}>{labels[value] || value}</option>);
}

/**
 * Runs a real generation against the saved profile.
 *
 * Only offered when editing, because previewing requires a persisted profile
 * to run against: and because a preview of unsaved changes would be a lie.
 */
function LivePreview({ profile, presets, dirty }) {
    const [message, setMessage] = useState(presets?.[0] || 'Hi');
    const [result, setResult] = useState(null);
    const [running, setRunning] = useState(false);
    const [error, setError] = useState('');

    const run = () => {
        setRunning(true);
        setError('');

        fetch(route('tenant.admin.bot-profiles.preview', profile.public_uuid), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify({ message }),
        })
            .then((response) => response.json().then((body) => ({ ok: response.ok, body })))
            .then(({ ok, body }) => {
                if (!ok) throw new Error(body.message || 'The preview could not be generated.');
                setResult(body.result);
            })
            .catch((exception) => setError(exception.message))
            .finally(() => setRunning(false));
    };

    return (
        <section className="rounded-xl border border-brand-500/25 bg-brand-500/5 p-5">
            <div className="flex items-start justify-between gap-3">
                <div>
                    <h2 className="text-sm font-bold text-slate-900">Live preview</h2>
                    <p className="mt-1 text-xs text-slate-500">
                        Runs the real bot with this profile&apos;s saved settings. Nothing here is sent to a customer.
                    </p>
                </div>
            </div>

            {dirty && (
                <p className="mt-3 rounded-md border border-amber-500/30 bg-amber-500/10 px-3 py-2 text-[11px] text-amber-700 dark:text-amber-300">
                    You have unsaved changes. The preview uses the last saved version of this profile.
                </p>
            )}

            <div className="mt-4 flex flex-wrap gap-1.5">
                {(presets || []).map((preset) => (
                    <button key={preset} type="button" onClick={() => setMessage(preset)} className="rounded-full border border-slate-200 bg-white px-2.5 py-1 text-[11px] text-slate-600 hover:border-brand-400 hover:text-brand-700">
                        {preset}
                    </button>
                ))}
            </div>

            <div className="mt-3 flex gap-2">
                <Input value={message} onChange={(event) => setMessage(event.target.value)} placeholder="What would a customer ask?" />
                <Button type="button" variant="brand" icon={Play} onClick={run} loading={running} disabled={!message.trim()}>Test</Button>
            </div>

            {error && <p className="mt-3 text-xs text-rose-600 dark:text-rose-400">{error}</p>}

            {result && (
                <div className="mt-4 rounded-lg border border-slate-200 bg-white p-4">
                    <p className="text-[11px] font-semibold uppercase tracking-wide text-slate-400">Bot</p>
                    {result.text
                        ? <Markdown text={result.text} className="mt-1.5" />
                        : <p className="mt-1.5 text-sm text-slate-400">No reply was generated.</p>}

                    {result.sources?.length > 0 && (
                        <ul className="mt-3 list-disc border-t border-slate-100 pt-3 pl-4 text-[11px] text-slate-500">
                            {result.sources.map((source, index) => <li key={index}>{source.label}</li>)}
                        </ul>
                    )}

                    <dl className="mt-3 flex flex-wrap gap-x-4 gap-y-1 border-t border-slate-100 pt-3 text-[11px] text-slate-500">
                        <div><dt className="inline font-semibold">Outcome: </dt><dd className="inline">{result.status}</dd></div>
                        <div><dt className="inline font-semibold">Read as: </dt><dd className="inline">{result.intent?.replace(/_/g, ' ')}</dd></div>
                        <div><dt className="inline font-semibold">Looked anything up: </dt><dd className="inline">{result.knowledge_used ? 'yes' : 'no'}</dd></div>
                        {result.latency_ms != null && <div><dt className="inline font-semibold">Took: </dt><dd className="inline">{result.latency_ms} ms</dd></div>}
                    </dl>

                    {result.note && <p className="mt-2 text-[11px] text-slate-500">{result.note}</p>}

                    {result.quality_reasons?.length > 0 && (
                        <p className="mt-2 text-[11px] text-amber-700">
                            Withheld from customers: {result.quality_reasons.join(' ')}
                        </p>
                    )}
                </div>
            )}
        </section>
    );
}

export default function Form({ profile, teams = [], defaults, options }) {
    const editing = Boolean(profile);
    const [confirm, confirmDialog] = useConfirm();
    const value = (key) => (profile?.[key] ?? defaults[key]);

    const form = useForm({
        name: profile?.name || '',
        greeting_style: value('greeting_style'),
        greeting_message: profile?.greeting_message || '',
        tone: value('tone'),
        custom_voice_instructions: profile?.custom_voice_instructions || '',
        preferred_terms: profile?.preferred_terms || [],
        avoided_terms: profile?.avoided_terms || [],
        response_length: value('response_length'),
        formatting_mode: value('formatting_mode'),
        auto_lists: value('auto_lists'),
        emoji_policy: value('emoji_policy'),
        language_policy: value('language_policy'),
        default_language: value('default_language'),
        supported_languages: profile?.supported_languages || [],
        knowledge_policy: value('knowledge_policy'),
        citation_display: value('citation_display'),
        clarification_policy: value('clarification_policy'),
        escalate_on_request: value('escalate_on_request'),
        escalate_after_failures: value('escalate_after_failures'),
        escalate_on_negative_sentiment: value('escalate_on_negative_sentiment'),
        escalate_on_risk_flags: value('escalate_on_risk_flags'),
        escalation_team_id: profile?.escalation_team_id || '',
        handoff_style: value('handoff_style'),
        fallback_message: profile?.fallback_message || '',
        good_response_examples: profile?.good_response_examples || [],
        bad_response_examples: profile?.bad_response_examples || [],
        sales_behavior: value('sales_behavior'),
        is_default: profile?.is_default ?? false,
    });

    const set = (key) => (event) => form.setData(key, event.target.value);

    const submit = (event) => {
        event.preventDefault();
        form.clearErrors();
        const opts = {
            preserveScroll: true,
            onError: () => requestAnimationFrame(() => document.getElementById('bot-profile-form-errors')?.scrollIntoView({ behavior: 'smooth', block: 'center' })),
        };

        if (editing) {
            form.put(route('tenant.admin.bot-profiles.update', profile.public_uuid), opts);
        } else {
            form.post(route('tenant.admin.bot-profiles.store'), opts);
        }
    };

    const destroy = () => {
        const attached = profile.channels_count || 0;

        confirm(
            {
                title: `Delete "${profile.name}"?`,
                // Naming the blast radius is the whole point of a styled
                // dialog: a native confirm could only ask "are you sure?".
                consequence: attached > 0
                    ? `${attached} channel${attached === 1 ? '' : 's'} using this profile will revert to the built-in default behaviour, which may change how the bot sounds to customers.`
                    : 'No channels currently use this profile, so nothing else changes.',
                confirmLabel: 'Delete profile',
            },
            () => form.delete(route('tenant.admin.bot-profiles.destroy', profile.public_uuid)),
        );
    };

    return (
        <EngagementShell
            title={editing ? `Edit ${profile.name}` : 'New bot profile'}
            description="Behaviour and voice: how the bot sounds and what it is allowed to claim, the same wherever it runs. These settings apply to autonomous AI agents and to the web-chat knowledge bot alike."
        >
            <Head title={editing ? 'Edit bot profile' : 'New bot profile'} />

            <form onSubmit={submit} className="mx-auto max-w-4xl space-y-5">
                <ErrorSummary errors={form.errors} />

                <Section title="Voice & personality" description="How the bot sounds. Applied on every reply, whichever engine answers.">
                    <FormField label="Profile name" required error={form.errors.name}>
                        <Input value={form.data.name} onChange={set('name')} placeholder="Support bot" />
                    </FormField>
                    <FormField label="Tone" error={form.errors.tone}>
                        <Select value={form.data.tone} onChange={set('tone')}>
                            <Options values={options.tones} labels={TONE_LABELS} />
                        </Select>
                    </FormField>
                    <FormField label="Greeting" hint="How the bot opens when a customer just says hello." error={form.errors.greeting_style}>
                        <Select value={form.data.greeting_style} onChange={set('greeting_style')}>
                            <Options values={options.greeting_styles} labels={GREETING_LABELS} />
                        </Select>
                    </FormField>
                    {form.data.greeting_style === 'custom' && (
                        <FormField label="Custom greeting" required error={form.errors.greeting_message}>
                            <Input value={form.data.greeting_message} onChange={set('greeting_message')} placeholder="Hey! What can we help you with?" />
                        </FormField>
                    )}
                    <FormField label="How the bot may talk about products" error={form.errors.sales_behavior} className="md:col-span-2">
                        <Select value={form.data.sales_behavior} onChange={set('sales_behavior')}>
                            <Options values={options.sales_behaviors} labels={SALES_LABELS} />
                        </Select>
                    </FormField>
                </Section>

                <Section title="Response style" description="Length, formatting and emoji. Rich text is rendered for the customer, so they never see raw Markdown symbols.">
                    <FormField label="Answer length" error={form.errors.response_length}>
                        <Select value={form.data.response_length} onChange={set('response_length')}>
                            <Options values={options.response_lengths} labels={LENGTH_LABELS} />
                        </Select>
                    </FormField>
                    <FormField label="Formatting" error={form.errors.formatting_mode}>
                        <Select value={form.data.formatting_mode} onChange={set('formatting_mode')}>
                            <Options values={options.formatting_modes} labels={FORMATTING_LABELS} />
                        </Select>
                    </FormField>
                    <FormField label="Emoji" error={form.errors.emoji_policy}>
                        <Select value={form.data.emoji_policy} onChange={set('emoji_policy')}>
                            <Options values={options.emoji_policies} labels={EMOJI_LABELS} />
                        </Select>
                    </FormField>
                    <Toggle
                        label="Use lists when they help"
                        hint="A short bulleted list when the answer genuinely has several parts, prose otherwise."
                        checked={form.data.auto_lists}
                        onChange={(v) => form.setData('auto_lists', v)}
                    />
                </Section>

                <Section title="Knowledge & accuracy" description="What the bot is allowed to claim, and on what evidence. Ordinary conversation never requires a lookup.">
                    <FormField label="Business facts" hint="Pricing, policies, product capabilities and procedures." error={form.errors.knowledge_policy} className="md:col-span-2">
                        <Select value={form.data.knowledge_policy} onChange={set('knowledge_policy')}>
                            <Options values={options.knowledge_policies} labels={KNOWLEDGE_LABELS} />
                        </Select>
                    </FormField>
                    <FormField label="Sources" error={form.errors.citation_display}>
                        <Select value={form.data.citation_display} onChange={set('citation_display')}>
                            <Options values={options.citation_displays} labels={CITATION_LABELS} />
                        </Select>
                    </FormField>
                    <FormField label="When a request is ambiguous" error={form.errors.clarification_policy}>
                        <Select value={form.data.clarification_policy} onChange={set('clarification_policy')}>
                            <Options values={options.clarification_policies} labels={CLARIFICATION_LABELS} />
                        </Select>
                    </FormField>
                    <FormField label="When the bot cannot answer" hint="Leave blank to use wording that follows the tone above." error={form.errors.fallback_message} className="md:col-span-2">
                        <Textarea rows={2} value={form.data.fallback_message} onChange={set('fallback_message')} placeholder="I don't have enough verified information to answer that accurately. Would you like me to connect you with our team?" />
                    </FormField>
                </Section>

                <Section title="Language">
                    <FormField label="Language" error={form.errors.language_policy}>
                        <Select value={form.data.language_policy} onChange={set('language_policy')}>
                            <Options values={options.language_policies} labels={LANGUAGE_LABELS} />
                        </Select>
                    </FormField>
                    <FormField label="Default language" hint="Used when the customer's language cannot be determined." error={form.errors.default_language}>
                        <Input value={form.data.default_language} onChange={set('default_language')} placeholder="en" />
                    </FormField>
                    {form.data.language_policy === 'multilingual' && (
                        <FormField label="Supported languages" hint="Language codes the bot may reply in." error={form.errors.supported_languages} className="md:col-span-2">
                            <ChipList values={form.data.supported_languages} onChange={(v) => form.setData('supported_languages', v)} placeholder="fr" max={20} />
                        </FormField>
                    )}
                </Section>

                <Section title="Escalation & handoff" description="Once a conversation is handed over, the bot stops replying to it and a teammate owns the thread from then on.">
                    <FormField label="How handoff happens" error={form.errors.handoff_style} className="md:col-span-2">
                        <Select value={form.data.handoff_style} onChange={set('handoff_style')}>
                            <Options values={options.handoff_styles} labels={HANDOFF_LABELS} />
                        </Select>
                    </FormField>
                    <Toggle
                        label="When the customer asks for a person"
                        hint="Recognised from the message itself, before any answer is generated. Turning this off means a customer asking for a human keeps getting the bot."
                        checked={form.data.escalate_on_request}
                        onChange={(v) => form.setData('escalate_on_request', v)}
                    />
                    <Toggle
                        label="When the customer sounds unhappy"
                        hint="Negative sentiment combined with high urgency, from the conversation classifier."
                        checked={form.data.escalate_on_negative_sentiment}
                        onChange={(v) => form.setData('escalate_on_negative_sentiment', v)}
                    />
                    <Toggle
                        label="On risk flags"
                        hint="Chargebacks, legal threats, cancellations and similar flags raised by the classifier."
                        checked={form.data.escalate_on_risk_flags}
                        onChange={(v) => form.setData('escalate_on_risk_flags', v)}
                    />
                    <FormField label="After this many unanswered questions" hint="0 turns this off, so the bot will keep trying indefinitely." error={form.errors.escalate_after_failures}>
                        <Input type="number" min="0" max="10" value={form.data.escalate_after_failures} onChange={set('escalate_after_failures')} />
                    </FormField>
                    <FormField label="Hand over to" hint="Escalations go here specifically. Conversations that already have an owner are never reassigned." error={form.errors.escalation_team_id} className="md:col-span-2">
                        <Select value={form.data.escalation_team_id} onChange={set('escalation_team_id')}>
                            <option value="">Use the normal routing rules</option>
                            {teams.map((team) => <option key={team.id} value={team.id}>{team.name}</option>)}
                        </Select>
                    </FormField>
                </Section>

                <Section title="Examples" description="A few replies that show the shape you want. Used as style guidance only. The bot never reuses facts from them." columns={1}>
                    <FormField label="Good replies" hint={`Up to ${options.max_examples}. Short is better than complete.`} error={form.errors.good_response_examples}>
                        <ExampleList
                            values={form.data.good_response_examples}
                            onChange={(v) => form.setData('good_response_examples', v)}
                            placeholder="Yep, the Pro plan supports up to 20 team members."
                            max={options.max_examples}
                            maxLength={options.max_example_length}
                        />
                    </FormField>
                    <FormField label="Replies to avoid" error={form.errors.bad_response_examples}>
                        <ExampleList
                            values={form.data.bad_response_examples}
                            onChange={(v) => form.setData('bad_response_examples', v)}
                            placeholder="According to the supplied context, it appears that the Pro plan..."
                            max={options.max_examples}
                            maxLength={options.max_example_length}
                        />
                    </FormField>
                </Section>

                <Section title="Brand language" description="Wording the bot should reach for, and wording it should never use." columns={1}>
                    <FormField label="Preferred terms" error={form.errors.preferred_terms}>
                        <ChipList values={form.data.preferred_terms} onChange={(v) => form.setData('preferred_terms', v)} placeholder="Workspace" max={options.max_terms} />
                    </FormField>
                    <FormField label="Terms to avoid" error={form.errors.avoided_terms}>
                        <ChipList values={form.data.avoided_terms} onChange={(v) => form.setData('avoided_terms', v)} placeholder="provided context" max={options.max_terms} />
                    </FormField>
                </Section>

                <Section title="Advanced" description="Free-text guidance for anything the settings above do not cover. Platform safety rules always take priority over what you write here." columns={1}>
                    <FormField label="Custom voice instructions" error={form.errors.custom_voice_instructions}>
                        <Textarea rows={4} value={form.data.custom_voice_instructions} onChange={set('custom_voice_instructions')} placeholder="Always refer to our product as PromptBot, never as 'the system'. Sign off with the team name on longer answers." />
                    </FormField>
                    <Toggle
                        label="Use this profile for channels with none attached"
                        hint="Without a default profile, those channels run on the built-in behaviour instead."
                        checked={form.data.is_default}
                        onChange={(v) => form.setData('is_default', v)}
                    />
                </Section>

                {editing && <LivePreview profile={profile} presets={options.preview_presets} dirty={form.isDirty} />}

                <div className="flex items-center justify-between gap-3">
                    <div>
                        {editing && <Button type="button" variant="danger" onClick={destroy} disabled={form.processing}>Delete profile</Button>}
                    </div>
                    <div className="flex gap-3">
                        <Button type="button" variant="secondary" href={route('tenant.admin.bot-profiles.index')}>Cancel</Button>
                        <Button type="submit" variant="brand" disabled={form.processing}>{editing ? 'Save changes' : 'Create profile'}</Button>
                    </div>
                </div>
            </form>
            {confirmDialog}
        </EngagementShell>
    );
}
