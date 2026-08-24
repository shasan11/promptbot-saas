/**
 * Desktop notifications for the open tab.
 *
 * The in-app bell is delivered through Inertia's shared props, which only
 * refresh on a page visit — so a teammate sitting on one screen would learn
 * about an assignment whenever they next navigated, which is not a
 * notification. This polls a small JSON endpoint instead and raises a real
 * OS-level notification through the Notifications API.
 *
 * Deliberately not WebSockets. Broadcasting is not configured in this
 * application, and standing up a realtime stack for "tell me when a
 * conversation is assigned to me" would be a large amount of new
 * infrastructure for an event that is not latency-critical. A 30-second poll
 * of one indexed query is the proportionate mechanism.
 *
 * The server decides what is eligible: the feed only returns notifications
 * whose `browser` preference is on. This module never second-guesses that.
 */

const SEEN_KEY = 'promptbot_desktop_seen';
const SEEN_LIMIT = 200;

/** True when the browser can show notifications at all (HTTPS or localhost). */
export function isSupported() {
    return typeof window !== 'undefined' && 'Notification' in window;
}

export function permission() {
    return isSupported() ? Notification.permission : 'unsupported';
}

/**
 * Asks the browser for permission.
 *
 * Must be called from a user gesture — browsers ignore (and Chrome
 * permanently blocks) permission requests raised on page load, which is why
 * this is exported for a button to call rather than being invoked by `start()`.
 */
export function requestPermission() {
    if (!isSupported()) return Promise.resolve('unsupported');
    return Notification.requestPermission();
}

/**
 * Ids already shown, so a notification that stays unread does not re-alert on
 * every poll. Kept in localStorage because it must survive a page navigation —
 * Inertia visits do not reload the module, but a full refresh does.
 */
function loadSeen() {
    try {
        const raw = JSON.parse(localStorage.getItem(SEEN_KEY) || '[]');
        return Array.isArray(raw) ? raw : [];
    } catch (error) {
        return [];
    }
}

function saveSeen(ids) {
    try {
        // Trimmed so the key cannot grow without bound on a long-lived session.
        localStorage.setItem(SEEN_KEY, JSON.stringify(ids.slice(-SEEN_LIMIT)));
    } catch (error) {
        /* Private browsing or a full quota — alerts still work, they just repeat. */
    }
}

function show(item) {
    const notification = new Notification(item.title || 'PromptBot', {
        body: item.message || '',
        // Tagging by id lets the OS collapse a duplicate rather than stacking
        // it, which matters if two tabs are open on the same account.
        tag: item.id,
        icon: '/favicon.ico',
    });

    notification.onclick = () => {
        window.focus();
        if (item.url) window.location.href = item.url;
        notification.close();
    };
}

/**
 * Starts polling. Returns a stop function.
 *
 * @param {string}   feedUrl   Endpoint returning `{ unread_count, inbox_unread, items }`.
 * @param {function} onFeed    Called with the whole payload on every poll, so
 *                             callers can drive more than one live counter
 *                             (the bell and the sidebar's inbox badge) without
 *                             each opening a poll of its own.
 * @param {number}   intervalMs
 */
export function start(feedUrl, onFeed, intervalMs = 30000) {
    if (typeof window === 'undefined') return () => {};

    let seen = loadSeen();
    let timer = null;
    let stopped = false;

    const poll = () => {
        // Nothing to do for a backgrounded tab: the alert would be raised
        // against a page the user is not looking at, and it costs a query per
        // tab per interval for no benefit. The next foreground poll catches up.
        if (document.hidden) return;

        fetch(feedUrl, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
            .then((response) => (response.ok ? response.json() : null))
            .then((body) => {
                if (!body || stopped) return;

                if (typeof onFeed === 'function') onFeed(body);

                if (permission() !== 'granted') return;

                const fresh = (body.items || []).filter((item) => item && !seen.includes(item.id));
                if (!fresh.length) return;

                // Oldest first, so the newest alert ends up on top of the stack.
                fresh.slice().reverse().forEach(show);

                seen = seen.concat(fresh.map((item) => item.id));
                saveSeen(seen);
            })
            .catch(() => {
                /* A failed poll is not worth surfacing; the next one retries. */
            });
    };

    poll();
    timer = window.setInterval(poll, intervalMs);
    // Coming back to the tab should feel immediate rather than waiting out the
    // remainder of the interval.
    document.addEventListener('visibilitychange', poll);

    return () => {
        stopped = true;
        window.clearInterval(timer);
        document.removeEventListener('visibilitychange', poll);
    };
}
