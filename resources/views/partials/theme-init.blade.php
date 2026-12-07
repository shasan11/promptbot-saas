{{--
    Applies the saved light or dark theme before first paint, so a dark-mode
    user never sees a white flash on load. It has to be inline and synchronous:
    deferring it to a bundle would swap the theme after the browser has already
    painted the light one.

    The choice is stored in localStorage under `promptbot_theme` and is shared
    by every page on the same domain (website, customer portal, super admin).
    With no saved choice, the operating system's setting decides.
--}}
<script>
    (function () {
        try {
            var stored = localStorage.getItem('promptbot_theme');
            var dark = stored
                ? stored === 'dark'
                : window.matchMedia('(prefers-color-scheme: dark)').matches;
            if (dark) document.documentElement.classList.add('dark');
        } catch (e) {}
    })();
</script>
