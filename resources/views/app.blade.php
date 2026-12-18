<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <meta name="color-scheme" content="light dark">
    <title>{{ \CipiGui\Support\Theme::NAME }}</title>
    @include('cipi-gui::partials.favicon')
    {{-- The theme before the first paint: the account's choice, else the system's. --}}
    <script>
        (function () {
            var theme = null;
            try { theme = localStorage.getItem('cipi-gui-theme'); } catch (e) {}
            if (theme !== 'light' && theme !== 'dark') {
                theme = window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
            }
            document.documentElement.classList.toggle('dark', theme === 'dark');
        })();
    </script>
    {!! \CipiGui\Support\Assets::tags() !!}
    @inertiaHead
</head>
<body class="min-h-svh bg-background font-sans text-foreground antialiased">
    @inertia
</body>
</html>
