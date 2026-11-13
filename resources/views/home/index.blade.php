<x-app-layout>
    <x-slot name="header">
        <div>
            <p class="text-sm font-semibold uppercase tracking-[.18em] text-teal-200">Inicio</p>
            <h1 class="mt-1 text-2xl font-bold text-white">Bienvenido, {{ $user->name }}</h1>
        </div>
    </x-slot>

    <div class="mx-auto max-w-7xl space-y-8 p-4 sm:p-6 lg:p-8">
        <section class="overflow-hidden rounded-3xl border border-white/10 bg-gradient-to-br from-violet-950/80 via-slate-950/70 to-teal-950/60 p-7 shadow-2xl shadow-black/20 sm:p-10">
            <p class="text-sm font-semibold uppercase tracking-[.2em] text-teal-200">LeadsYa</p>
            <h2 class="mt-3 max-w-3xl text-3xl font-bold leading-tight text-white sm:text-4xl">Tu espacio de trabajo está listo.</h2>
            <p class="mt-4 max-w-2xl text-base leading-7 text-white/65">Elige un módulo disponible para continuar. Los accesos dependen de los permisos y clientes asignados a tu cuenta.</p>
        </section>

        @if($modules->isNotEmpty())
            <section>
                <div class="mb-4">
                    <h2 class="text-xl font-semibold text-white">Accesos disponibles</h2>
                    <p class="mt-1 text-sm text-white/55">También puedes abrir estos módulos desde el menú lateral.</p>
                </div>
                <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    @foreach($modules as $module)
                        <a href="{{ route($module['route']) }}" class="group rounded-2xl border border-white/10 bg-gradient-to-br from-violet-500/20 to-teal-500/10 p-5 transition hover:-translate-y-0.5 hover:border-white/20 hover:bg-white/10">
                            <div class="flex h-11 w-11 items-center justify-center rounded-xl border border-white/10 bg-slate-950/35 text-lg font-bold text-white/85" aria-hidden="true">{{ mb_substr($module['title'], 0, 1) }}</div>
                            <h3 class="mt-5 text-lg font-semibold text-white">{{ $module['title'] }}</h3>
                            <p class="mt-2 min-h-12 text-sm leading-6 text-white/60">{{ $module['description'] }}</p>
                            <span class="mt-5 inline-flex items-center gap-2 text-sm font-semibold text-teal-200 group-hover:text-teal-100">Abrir módulo <span aria-hidden="true">→</span></span>
                        </a>
                    @endforeach
                </div>
            </section>
        @else
            <section class="rounded-2xl border border-amber-200/15 bg-amber-400/5 p-6">
                <h2 class="text-lg font-semibold text-white">Tu cuenta aún no tiene módulos asignados</h2>
                <p class="mt-2 text-sm leading-6 text-white/60">Un administrador puede asignarte permisos y clientes. Esta página de bienvenida seguirá disponible mientras tanto.</p>
            </section>
        @endif
    </div>
</x-app-layout>
