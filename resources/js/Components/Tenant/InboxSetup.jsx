import Button from '@/Components/UI/Button';
import { Link, router, useForm } from '@inertiajs/react';
import { Check, Circle, Globe2, Mail, MessageSquare, Radio } from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';

const steps = [
    { key: 'channel', label: 'Add a channel' },
    { key: 'test', label: 'Send a test message' },
    { key: 'reply', label: 'Reply from the Inbox' },
];

export default function InboxSetup({ setup }) {
    const frame = useRef(null);
    const confirmation = useRef(false);
    const [message, setMessage] = useState(null);
    const [confirmationError, setConfirmationError] = useState(false);
    const [showPreview, setShowPreview] = useState(false);
    const create = useForm({});
    const { step, channel, channelName, channelType, conversation, preview, replyStatus } = setup;
    const current = steps.findIndex((item) => item.key === step);
    const channelHref = channel && route('tenant.admin.channels.show', channel);

    const confirmMessage = useCallback(
        (uuid) => {
            if (confirmation.current) return;
            confirmation.current = true;
            setMessage(uuid);
            setConfirmationError(false);
            router.post(
                route('tenant.admin.inbox-setup.confirm', channel),
                { message: uuid },
                {
                    preserveScroll: true,
                    onError: () => setConfirmationError(true),
                    onFinish: () => {
                        confirmation.current = false;
                    },
                },
            );
        },
        [channel],
    );

    useEffect(() => {
        if (step !== 'test' || !preview) return;

        function receiveMessage(event) {
            if (
                event.source === frame.current?.contentWindow &&
                event.origin === window.location.origin &&
                event.data?.type === 'promptbot:preview-message' &&
                typeof event.data.message === 'string'
            ) {
                confirmMessage(event.data.message);
            }
        }

        window.addEventListener('message', receiveMessage);
        return () => window.removeEventListener('message', receiveMessage);
    }, [step, preview, confirmMessage]);

    if (step === 'complete') {
        return (
            <section className="mb-6 rounded-xl border border-brand-200 bg-brand-50 px-5 py-4 dark:border-brand-800 dark:bg-brand-900/30">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div className="flex items-center gap-3">
                        <Check className="h-5 w-5 shrink-0 text-brand-700" aria-hidden="true" />
                        <div>
                            <h2 className="text-sm font-semibold text-slate-900">Your first reply was sent</h2>
                            <p className="mt-0.5 text-sm text-slate-600">
                                Add your website to the allowed list and copy the embed code when you’re ready to go live.
                            </p>
                        </div>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        {preview && (
                            <Button variant="ghost" onClick={() => setShowPreview(!showPreview)} aria-expanded={showPreview}>
                                {showPreview ? 'Hide chat preview' : 'View chat preview'}
                            </Button>
                        )}
                        <Button href={channelHref} variant="secondary">
                            Install website chat
                        </Button>
                    </div>
                </div>
                {preview && showPreview && (
                    <iframe
                        className="mt-4 h-[34rem] w-full rounded-lg border border-slate-200"
                        src={route('tenant.admin.inbox-setup.preview', channel)}
                        title="Website chat preview"
                    />
                )}
            </section>
        );
    }

    return (
        <section aria-labelledby="inbox-setup-title" className="mb-6 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-soft">
            <div className="border-b border-slate-200 bg-slate-50 px-5 py-5 sm:px-7">
                <h2 id="inbox-setup-title" className="text-xl font-semibold tracking-tight text-slate-950">
                    Set up your inbox
                </h2>
                <ol className="mt-4 flex flex-col gap-2 text-sm sm:flex-row sm:flex-wrap sm:gap-x-6">
                    {steps.map(({ key, label }, index) => {
                        const done = index < current;
                        const active = index === current;
                        const Icon = done ? Check : Circle;
                        return (
                            <li
                                key={key}
                                aria-current={active ? 'step' : undefined}
                                className={`flex items-center gap-2 ${active ? 'font-semibold text-brand-700' : 'text-slate-600'}`}
                            >
                                <Icon className={`h-4 w-4 ${done ? 'text-brand-700' : ''}`} aria-hidden="true" />
                                {done && <span className="sr-only">Completed</span>}
                                {label}
                            </li>
                        );
                    })}
                </ol>
            </div>

            <div className="p-5 sm:p-7">
                {step === 'channel' && (
                    <>
                        <h3 className="text-base font-semibold text-slate-900">Where do customers reach you?</h3>
                        <p className="mt-1 text-sm text-slate-600">Try website chat right here, or connect the email address you use for support.</p>
                        <div className="mt-4 flex flex-wrap items-center gap-2">
                            <Button
                                icon={Globe2}
                                variant="brand"
                                size="lg"
                                loading={create.processing}
                                onClick={() => create.post(route('tenant.admin.inbox-setup.web-chat'))}
                            >
                                Set up website chat
                            </Button>
                            <Button icon={Mail} variant="secondary" size="lg" href={route('tenant.admin.channels.create', { type: 'email' })}>
                                Connect email
                            </Button>
                            <Link className="px-3 py-2 text-sm font-medium text-brand-700 hover:underline" href={route('tenant.admin.channels.index')}>
                                More channels
                            </Link>
                        </div>
                        {create.errors.setup && (
                            <p role="alert" className="mt-3 text-sm text-rose-700">
                                {create.errors.setup}
                            </p>
                        )}
                    </>
                )}

                {step === 'test' && (
                    <>
                        <h3 className="text-base font-semibold text-slate-900">Send yourself a message</h3>
                        <p className="mt-1 max-w-xl text-sm text-slate-600">
                            {preview
                                ? 'Use the chat preview below to send a test message. It will appear in your Inbox.'
                                : `Send a test message using ${channelName}. Then check whether it arrived in your Inbox.`}
                        </p>
                        {preview ? (
                            <>
                                <iframe
                                    ref={frame}
                                    title="Website chat preview"
                                    src={route('tenant.admin.inbox-setup.preview', channel)}
                                    className="mt-4 h-[34rem] w-full rounded-lg border border-slate-200"
                                />
                                <div className="mt-4 flex flex-wrap items-center gap-3">
                                    <span role="status" className="flex items-center gap-2 text-sm font-medium text-slate-700">
                                        <Radio className="h-4 w-4 text-brand-700" aria-hidden="true" />
                                        {message ? 'Test message received' : 'Waiting for a message'}
                                    </span>
                                    {confirmationError && (
                                        <Button variant="brand" onClick={() => confirmMessage(message)}>
                                            Check again
                                        </Button>
                                    )}
                                </div>
                                {confirmationError && (
                                    <p role="alert" className="mt-3 text-sm text-rose-700">
                                        The message reached the widget, but setup couldn’t find it in the Inbox. Send another test message or open the Inbox.
                                    </p>
                                )}
                            </>
                        ) : (
                            <div className="mt-4 flex flex-wrap gap-2">
                                <Button variant="brand" onClick={() => router.reload({ only: ['inboxSetup'] })}>
                                    Check for message
                                </Button>
                                <Button href={channelHref} variant="secondary">
                                    View channel instructions
                                </Button>
                            </div>
                        )}
                    </>
                )}

                {step === 'reply' && (
                    <>
                        <h3 className="text-base font-semibold text-slate-900">
                            {replyStatus === 'pending'
                                ? 'Your reply is queued'
                                : replyStatus === 'failed'
                                  ? 'Your reply couldn’t be sent'
                                  : 'Your message reached the Inbox'}
                        </h3>
                        <p className="mt-1 max-w-xl text-sm text-slate-600">
                            {replyStatus === 'pending'
                                ? 'Check the conversation for its latest delivery status.'
                                : replyStatus === 'failed'
                                  ? 'Open the conversation to see what happened and try again.'
                                  : 'Open the conversation and send a reply to finish setting up your inbox.'}
                        </p>
                        <div className="mt-4 flex flex-wrap gap-2">
                            <Button icon={MessageSquare} variant="brand" size="lg" href={route('tenant.admin.inbox.show', conversation)}>
                                Open conversation
                            </Button>
                            {channelType === 'web_chat' && (
                                <Button href={channelHref} variant="secondary" size="lg">
                                    Website chat settings
                                </Button>
                            )}
                        </div>
                    </>
                )}
            </div>
        </section>
    );
}
