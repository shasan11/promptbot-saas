<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Website chat preview</title>
    <style>
        body { margin: 0; background: #f8fafc; color: #334155; font: 1rem/1.5 system-ui, sans-serif; }
        p { margin: 1rem; }
        @media (prefers-color-scheme: dark) {
            body { background: #0f172a; color: #e2e8f0; }
        }
    </style>
</head>
<body>
    <p>Use the chat launcher to reopen the preview.</p>
    <script defer src="{{ $widgetUrl }}" data-promptbot-preview></script>
</body>
</html>
