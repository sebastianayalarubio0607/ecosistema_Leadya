<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name', 'Laravel') }}</title>

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @if (request()->routeIs('login') && config('services.recaptcha.site_key'))
            <script src="https://www.google.com/recaptcha/api.js?render={{ urlencode(config('services.recaptcha.site_key')) }}" defer></script>
        @endif
    </head>
    <body class="min-h-screen font-sans antialiased text-white selection:bg-teal-400 selection:text-slate-950">
        <main class="relative isolate flex min-h-screen items-center justify-center overflow-hidden bg-[#111827] px-4 py-10 sm:px-6">
            <div class="absolute inset-0 -z-10 bg-[radial-gradient(circle_at_12%_12%,rgba(160,107,217,.42),transparent_35%),radial-gradient(circle_at_90%_85%,rgba(0,169,157,.32),transparent_34%),linear-gradient(135deg,#24113f_0%,#18152f_48%,#0f2930_100%)]"></div>
            <div class="absolute -left-24 top-1/4 -z-10 h-72 w-72 rounded-full bg-purple-500/10 blur-3xl"></div>
            <div class="absolute -right-24 bottom-1/4 -z-10 h-72 w-72 rounded-full bg-teal-400/10 blur-3xl"></div>

            <section class="w-full max-w-md">
                <a href="/" wire:navigate class="mb-6 flex items-center justify-center gap-3" aria-label="LeadsYa, ir al inicio">
                    <x-application-logo class="h-12 w-12 fill-current text-white" />
                    <span class="text-2xl font-bold tracking-wide text-white">Leads<span class="text-teal-300">Ya</span></span>
                </a>
                <div class="rounded-3xl border border-white/15 bg-slate-950/45 p-6 shadow-2xl shadow-purple-950/30 backdrop-blur-xl sm:p-8">
                    {{ $slot }}
                </div>
                <p class="mt-5 text-center text-xs text-white/45">LeadsYa &copy; {{ now()->year }}</p>
            </section>
        </main>
    </body>
</html>
