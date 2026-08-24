<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="theme-color" content="{{ config('platform.branding.primary_color', '#0F172A') }}">

        <title inertia>{{ config('app.name', 'PromptBot') }}</title>

        {{--
            Resolved server-side rather than through Inertia's head manager.
            A client-side <link rel="icon"> is applied after first paint, by
            which point the browser has already fetched and cached /favicon.ico
            and will usually keep showing it. Emitting the tag here — with a
            cache-busting fingerprint, because browsers cache favicons far more
            aggressively than they cache pages — is what actually changes the
            tab icon.
        --}}
        <link rel="icon" @if ($faviconType) type="{{ $faviconType }}" @endif href="{{ $faviconUrl }}">
        <link rel="shortcut icon" href="{{ $faviconUrl }}">
        <link rel="apple-touch-icon" href="{{ $faviconUrl }}">

        {{--
            Applied before first paint, so a dark-mode user never sees a white
            flash on load. Has to be inline and synchronous for that reason —
            deferring it to the React bundle would put the swap after the
            browser has already painted the light theme.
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

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700&display=swap" rel="stylesheet" />

        <!-- Scripts -->
        @routes
        @viteReactRefresh
        @vite(['resources/js/app.jsx', "resources/js/Pages/{$page['component']}.jsx"])
        @inertiaHead
    </head>
    <body class="font-sans antialiased">
        @inertia
    </body>
</html>
