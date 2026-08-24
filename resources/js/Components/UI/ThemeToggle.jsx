import { Moon, Sun } from 'lucide-react';
import { useEffect, useState } from 'react';

const STORAGE_KEY = 'promptbot_theme';

/**
 * Switches between the light and dark themes.
 *
 * The class is applied before first paint by an inline script in
 * `app.blade.php`, so this component's only job is to reflect and change the
 * current state — it deliberately does not set the initial value, because
 * doing that here would put the swap after the browser had already painted.
 *
 * The stored preference wins over the OS setting once a choice is made:
 * someone who picks light on a machine set to dark meant it.
 */
export default function ThemeToggle({ className = '', onDark = false }) {
    const [dark, setDark] = useState(false);

    useEffect(() => {
        setDark(document.documentElement.classList.contains('dark'));
    }, []);

    const toggle = () => {
        const next = !dark;

        document.documentElement.classList.toggle('dark', next);

        try {
            localStorage.setItem(STORAGE_KEY, next ? 'dark' : 'light');
        } catch (error) {
            /* Private browsing — the theme still applies for this session. */
        }

        setDark(next);
    };

    return (
        <button
            type="button"
            onClick={toggle}
            // The label states the *result*, which is what a control should
            // say — "Switch to dark theme", not "Theme: light".
            aria-label={dark ? 'Switch to light theme' : 'Switch to dark theme'}
            title={dark ? 'Switch to light theme' : 'Switch to dark theme'}
            className={`inline-flex h-9 w-9 items-center justify-center rounded-lg border transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 ${
                onDark
                    ? 'border-white/15 bg-white/5 text-slate-300 hover:border-white/25 hover:bg-white/10 hover:text-white'
                    : 'border-slate-200 text-slate-500 hover:border-slate-300 hover:bg-slate-50 hover:text-slate-900'
            } ${className}`}
        >
            {dark
                ? <Sun className="h-[18px] w-[18px]" aria-hidden="true" />
                : <Moon className="h-[18px] w-[18px]" aria-hidden="true" />}
        </button>
    );
}
