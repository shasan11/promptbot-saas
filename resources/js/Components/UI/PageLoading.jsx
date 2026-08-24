import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { SkeletonTable } from '@/Components/UI/Skeleton';

/**
 * Replaces page content with a skeleton while a slow navigation is in flight.
 *
 * `Skeleton` and `SkeletonTable` shipped with the design system and were used
 * zero times. The only progress signal in the app was Inertia's 2px top bar,
 * which is easy to miss — so on screens that run retrieval, provider calls or
 * analytics aggregation, the previous page sat there looking interactive for
 * seconds while people re-clicked.
 *
 * Two deliberate choices:
 *
 *  - It only engages after a delay. Most navigations in this app are fast, and
 *    flashing a skeleton for 80ms is worse than showing nothing — it reads as
 *    a flicker. Below the threshold the top bar remains the only signal, which
 *    is the right amount for a fast page.
 *  - It watches `router` events rather than taking a prop, so any screen gets
 *    the behaviour by rendering it once, with no per-page state to maintain.
 */
export default function PageLoading({ children, rows = 6, columns = 4, delay = 350 }) {
    const [loading, setLoading] = useState(false);

    useEffect(() => {
        let timer = null;

        const start = router.on('start', (event) => {
            // GET only. `start` also fires for form submissions, and swapping
            // a half-filled form for a table skeleton while it saves would
            // destroy the user's sense of where they are — and briefly hide
            // the very fields any validation error is about to point at.
            if ((event.detail?.visit?.method || 'get').toLowerCase() !== 'get') return;

            timer = window.setTimeout(() => setLoading(true), delay);
        });

        const finish = router.on('finish', () => {
            window.clearTimeout(timer);
            setLoading(false);
        });

        return () => {
            window.clearTimeout(timer);
            start();
            finish();
        };
    }, [delay]);

    if (!loading) return children;

    return (
        <div role="status" aria-live="polite" aria-busy="true">
            <span className="sr-only">Loading…</span>
            <SkeletonTable rows={rows} columns={columns} />
        </div>
    );
}
