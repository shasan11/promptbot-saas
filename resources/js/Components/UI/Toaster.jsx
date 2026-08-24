import { useEffect, useRef, useState } from 'react';
import { usePage } from '@inertiajs/react';
import { CheckCircle2, X, XCircle } from 'lucide-react';

/**
 * Flash messages, shown where they can actually be seen.
 *
 * They previously rendered as a static `Alert` at the top of the content area,
 * above the page heading, with no way to dismiss them. Two problems followed
 * from that: most actions in this app use `preserveScroll`, so saving from
 * halfway down a long form put the confirmation off-screen and the user got no
 * feedback at all; and when it was visible it permanently displaced the page
 * title.
 *
 * A fixed-position toast is visible regardless of scroll. Success messages
 * auto-dismiss because they only confirm what the user just did; errors stay
 * until dismissed because they carry information the user still needs.
 *
 * `Alert` is unchanged and remains the right component for inline, contextual
 * messages that belong in the flow of a page.
 */

const TONES = {
    success: {
        icon: CheckCircle2,
        classes: 'border-brand-200 bg-white text-brand-900',
        iconClass: 'text-brand-600',
        // A confirmation has served its purpose once it has been read.
        ttl: 4500,
    },
    danger: {
        icon: XCircle,
        classes: 'border-rose-200 bg-white text-rose-900',
        iconClass: 'text-rose-600',
        // Errors persist: dismissing one is a decision the user should make.
        ttl: null,
    },
};

function Toast({ toast, onDismiss }) {
    const { icon: Icon, classes, iconClass, ttl } = TONES[toast.tone] || TONES.success;

    useEffect(() => {
        if (!ttl) return undefined;

        const timer = window.setTimeout(() => onDismiss(toast.id), ttl);

        return () => window.clearTimeout(timer);
    }, [toast.id, ttl, onDismiss]);

    return (
        <div
            className={`pointer-events-auto flex w-full items-start gap-3 rounded-lg border px-4 py-3 text-sm shadow-lg ${classes}`}
        >
            <Icon className={`mt-0.5 h-4 w-4 shrink-0 ${iconClass}`} aria-hidden="true" />
            <p className="min-w-0 flex-1 break-words">{toast.message}</p>
            <button
                type="button"
                onClick={() => onDismiss(toast.id)}
                aria-label="Dismiss notification"
                className="-mr-1 -mt-1 rounded p-1 text-slate-400 transition hover:bg-slate-100 hover:text-slate-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-slate-400"
            >
                <X className="h-3.5 w-3.5" />
            </button>
        </div>
    );
}

export default function Toaster() {
    const { flash } = usePage().props;
    const [toasts, setToasts] = useState([]);
    // Inertia re-shares the same flash object on a partial reload, so the raw
    // value cannot be used to decide "is this new". Tracking the last message
    // handled keeps a re-render from stacking duplicates.
    const lastSeen = useRef({ status: null, error: null });

    useEffect(() => {
        const next = [];

        if (flash?.status && flash.status !== lastSeen.current.status) {
            next.push({ id: `s-${Date.now()}`, tone: 'success', message: flash.status });
        }

        if (flash?.error && flash.error !== lastSeen.current.error) {
            next.push({ id: `e-${Date.now()}`, tone: 'danger', message: flash.error });
        }

        lastSeen.current = { status: flash?.status ?? null, error: flash?.error ?? null };

        if (next.length) setToasts((current) => [...current, ...next]);
    }, [flash?.status, flash?.error]);

    const dismiss = (id) => setToasts((current) => current.filter((toast) => toast.id !== id));

    if (!toasts.length) return null;

    return (
        <div
            // `polite` rather than `assertive`: a save confirmation should not
            // interrupt whatever a screen reader is currently announcing.
            aria-live="polite"
            aria-atomic="false"
            className="pointer-events-none fixed inset-x-0 bottom-0 z-50 flex flex-col items-center gap-2 p-4 sm:inset-x-auto sm:right-0 sm:top-0 sm:bottom-auto sm:w-[380px] sm:items-end"
        >
            {toasts.map((toast) => (
                <Toast key={toast.id} toast={toast} onDismiss={dismiss} />
            ))}
        </div>
    );
}
