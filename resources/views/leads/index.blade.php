@extends('meta.layout')

@section('title', 'Leads')
@section('subtitle', 'Centro de navegación para consultar leads y procesarlos en integraciones')

@section('content')
    @php
        $sections = [
            [
                'title' => 'Leads en LQ en el periodo',
                'description' => 'Consulta, filtra y exporta los leads recibidos en el periodo seleccionado.',
                'route' => 'leads-module.period',
                'label' => 'Abrir leads',
                'icon' => 'leads',
            ],
        ];

        if (auth()->user()?->hasPermission('leadsya.leads_module.procesar_lote')) {
            $sections[] = [
                'title' => 'Procesar leads a una integración por lotes',
                'description' => 'Selecciona una integración y vuelve a poner en cola sus entregas fallidas.',
                'route' => 'leads-module.batch.index',
                'label' => 'Procesar por lotes',
                'icon' => 'batch',
            ];
        }
    @endphp

    <section class="space-y-4">
        <div>
            <h2 class="text-2xl font-bold text-white">Menú de Leads</h2>
            <p class="mt-1 text-sm text-white/60">Selecciona la vista que quieres abrir.</p>
        </div>

        <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
            @foreach($sections as $section)
                <a href="{{ route($section['route']) }}"
                   class="group rounded-2xl border border-white/10 bg-zinc-950/25 p-5 backdrop-blur transition hover:bg-white/5">
                    <div class="inline-flex h-12 items-center gap-2 rounded-xl bg-white/10 px-3 text-white/80">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-7 w-7 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 5.5A2.5 2.5 0 0 1 6.5 3h11A2.5 2.5 0 0 1 20 5.5v13a2.5 2.5 0 0 1-2.5 2.5h-11A2.5 2.5 0 0 1 4 18.5v-13Z" />
                            <path stroke-linecap="round" stroke-linejoin="round" d="M8 8h8M8 12h8M8 16h4" />
                        </svg>
                        <span class="text-white/40">-&gt;</span>
                        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-white/10">
                            @if($section['icon'] === 'batch')
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M3 3a1 1 0 0 1 1-1h8a1 1 0 0 1 .7.29l4 4A1 1 0 0 1 17 7v10a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V3Zm2 1v12h10V7.41L11.59 4H5Zm2 4a1 1 0 0 1 1-1h4a1 1 0 1 1 0 2H8a1 1 0 0 1-1-1Zm0 4a1 1 0 0 1 1-1h4a1 1 0 1 1 0 2H8a1 1 0 0 1-1-1Z" clip-rule="evenodd" /></svg>
                            @else
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M10 2a1 1 0 0 1 1 1v1.1a6 6 0 0 1 4.9 4.9H17a1 1 0 1 1 0 2h-1.1a6 6 0 0 1-4.9 4.9V17a1 1 0 1 1-2 0v-1.1A6 6 0 0 1 4.1 11H3a1 1 0 1 1 0-2h1.1A6 6 0 0 1 9 4.1V3a1 1 0 0 1 1-1Zm0 5a3 3 0 1 0 0 6 3 3 0 0 0 0-6Z" /></svg>
                            @endif
                        </span>
                    </div>

                    <h3 class="mt-4 text-lg font-semibold text-white">{{ $section['title'] }}</h3>
                    <p class="mt-2 min-h-10 text-sm text-white/60">{{ $section['description'] }}</p>
                    <div class="mt-5 inline-flex min-h-10 items-center rounded-xl border border-white/10 bg-white/10 px-4 py-2 text-sm text-white/80 group-hover:bg-white/15">
                        {{ $section['label'] }}
                    </div>
                </a>
            @endforeach
        </div>
    </section>
@endsection
