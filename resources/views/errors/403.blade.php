<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Acceso no autorizado | LeadsYa</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-[#111827] font-sans antialiased text-white selection:bg-teal-400 selection:text-slate-950">
    <main class="relative isolate flex min-h-screen items-center justify-center overflow-hidden px-4 py-10 sm:px-6">
        <div class="absolute inset-0 -z-10 bg-[radial-gradient(circle_at_12%_12%,rgba(160,107,217,.42),transparent_35%),radial-gradient(circle_at_90%_85%,rgba(0,169,157,.32),transparent_34%),linear-gradient(135deg,#24113f_0%,#18152f_48%,#0f2930_100%)]"></div>
        <section class="w-full max-w-xl text-center">
            <a href="/" class="mb-7 inline-flex items-center justify-center gap-3" aria-label="LeadsYa">
                <x-application-logo class="h-12 w-12 fill-current text-white" />
                <span class="text-2xl font-bold tracking-wide">Leads<span class="text-teal-300">Ya</span></span>
            </a>

            <div class="rounded-3xl border border-white/15 bg-slate-950/45 px-6 py-9 shadow-2xl shadow-purple-950/30 backdrop-blur-xl sm:px-10 sm:py-12">
                <div class="mx-auto mb-6 flex h-20 w-20 items-center justify-center rounded-2xl border border-rose-200/20 bg-rose-400/10 text-rose-100">
                    <svg class="h-10 w-10" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path d="M12 8v5m0 3h.01M10.3 3.86 1.82 18.55A1.65 1.65 0 0 0 3.25 21h17.5a1.65 1.65 0 0 0 1.43-2.45L13.7 3.86a1.96 1.96 0 0 0-3.4 0Z" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </div>
                <p class="text-sm font-semibold uppercase tracking-[.2em] text-rose-200">Error 403</p>
                <h1 class="mt-3 text-2xl font-bold sm:text-3xl">No tienes permiso para ver esta página</h1>
                <p class="mx-auto mt-3 max-w-md text-sm leading-6 text-white/65">
                    Tu cuenta inició sesión correctamente, pero no tiene acceso a este módulo. Si necesitas entrar, solicita que un administrador revise tu rol, permisos y clientes asignados.
                </p>

                <div class="mt-8 flex flex-col justify-center gap-3 sm:flex-row">
                    @auth
                        @php($landingRoute = app(\App\Services\AccessControl\PermissionCatalog::class)->landingRoute(auth()->user()))
                        @if ($landingRoute)
                            <a href="{{ route($landingRoute) }}" class="inline-flex min-h-11 items-center justify-center rounded-xl bg-gradient-to-r from-purple-500 to-teal-500 px-5 py-3 text-sm font-bold text-white shadow-lg shadow-purple-950/25 transition hover:brightness-110">Ir a un módulo disponible</a>
                        @endif
                        <a href="{{ route('inicio') }}" class="inline-flex min-h-11 items-center justify-center rounded-xl border border-white/20 bg-white/5 px-5 py-3 text-sm font-semibold text-white/85 transition hover:bg-white/10">Ir al inicio</a>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="inline-flex min-h-11 w-full items-center justify-center rounded-xl border border-white/20 bg-white/5 px-5 py-3 text-sm font-semibold text-white/85 transition hover:bg-white/10 sm:w-auto">Cerrar sesión</button>
                        </form>
                    @else
                        <a href="{{ route('login') }}" class="inline-flex min-h-11 items-center justify-center rounded-xl bg-gradient-to-r from-purple-500 to-teal-500 px-5 py-3 text-sm font-bold text-white shadow-lg shadow-purple-950/25 transition hover:brightness-110">Ir al inicio de sesión</a>
                    @endauth
                </div>
                <p class="mt-7 text-xs text-white/40">LeadsYa &copy; {{ now()->year }}</p>
            </div>
        </section>
    </main>
</body>
</html>
