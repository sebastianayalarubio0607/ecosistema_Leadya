<div class="space-y-6 p-6 text-white">
    <header>
        <p class="text-xs uppercase tracking-[.2em] text-white/60">Centro de configuración</p>
        <h1 class="mt-2 text-2xl font-semibold">Configuración</h1>
        <p class="mt-1 text-sm text-white/70">Selecciona la sección que quieres administrar.</p>
    </header>

    <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
        @foreach ($sections as $section)
            <a wire:navigate href="{{ route($section['route']) }}"
                class="group rounded-2xl border border-white/10 bg-zinc-950/25 p-5 backdrop-blur transition hover:bg-white/5">
                <span class="inline-flex h-12 items-center gap-2 rounded-xl bg-white/10 px-3 text-white/80">
                    <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-white/10">
                        @switch($section['icon'])
                            @case('users') <span aria-hidden="true">♙</span> @break
                            @case('currency') <span aria-hidden="true">$</span> @break
                            @case('target') <span aria-hidden="true">◎</span> @break
                            @case('link') <span aria-hidden="true">↗</span> @break
                            @case('language') <span aria-hidden="true">文</span> @break
                            @case('globe') <span aria-hidden="true">◉</span> @break
                            @case('origin') <span aria-hidden="true">⌖</span> @break
                            @case('platform') <span aria-hidden="true">▦</span> @break
                            @case('source') <span aria-hidden="true">≋</span> @break
                            @case('tag') <span aria-hidden="true">◆</span> @break
                            @case('funnel') <span aria-hidden="true">▽</span> @break
                            @case('puzzle') <span aria-hidden="true">✣</span> @break
                            @case('spark') <span aria-hidden="true">✦</span> @break
                        @endswitch
                    </span>
                    <span class="text-white/40">→</span>
                    <span>{{ $section['title'] }}</span>
                </span>
                <h2 class="mt-5 text-lg font-semibold">{{ $section['title'] }}</h2>
                <p class="mt-2 min-h-10 text-sm text-white/60">{{ $section['description'] }}</p>
                <span class="mt-5 inline-flex rounded-xl border border-white/10 bg-white/10 px-3 py-2 text-sm text-white/80 transition group-hover:bg-white/15">
                    Abrir sección
                </span>
            </a>
        @endforeach
    </div>
</div>
