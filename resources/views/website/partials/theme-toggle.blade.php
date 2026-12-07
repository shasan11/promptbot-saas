{{--
    Light/dark switch for the public website. It writes the same
    `promptbot_theme` key as the React ThemeToggle, so the choice carries over
    to the customer portal and super admin on this domain.
    Pass `$class` to add classes to the button.
--}}
<button type="button" data-theme-toggle
    class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-slate-200 text-slate-500 transition hover:bg-slate-50 hover:text-slate-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-600 {{ $class ?? '' }}"
    aria-label="Switch to dark theme" title="Switch to dark theme">
    {{-- Moon, shown in light mode --}}
    <svg class="h-[18px] w-[18px] dark:hidden" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"/></svg>
    {{-- Sun, shown in dark mode --}}
    <svg class="hidden h-[18px] w-[18px] dark:block" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2m-7.07-14.07 1.41 1.41m11.32 11.32 1.41 1.41M2 12h2m16 0h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"/></svg>
</button>
@once
    <script>
        (function () {
            function label() {
                var next = document.documentElement.classList.contains('dark') ? 'Switch to light theme' : 'Switch to dark theme';
                document.querySelectorAll('[data-theme-toggle]').forEach(function (button) {
                    button.setAttribute('aria-label', next);
                    button.setAttribute('title', next);
                });
            }

            document.addEventListener('click', function (event) {
                if (!event.target.closest('[data-theme-toggle]')) return;
                var dark = document.documentElement.classList.toggle('dark');
                try { localStorage.setItem('promptbot_theme', dark ? 'dark' : 'light'); } catch (e) {}
                label();
            });

            if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', label); else label();
        })();
    </script>
@endonce
