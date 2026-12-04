@php
    $data = $dashboard;
    $canReprocessIntegration = auth()->user()?->hasPermission('leadsya.leads_module.reprocesar_integracion') ?? false;
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
            <h1 class="text-xl font-semibold text-indigo-200">{{ $data['title'] }}</h1>
            <div class="flex flex-wrap gap-2">
                @if(auth()->user()->hasPermission('leadsya.dashboard_general.exportar'))
                <a href="{{ $data['export_url'] }}" class="inline-flex min-h-10 items-center rounded-xl border border-emerald-300/25 bg-emerald-500/15 px-4 py-2 text-sm font-semibold text-emerald-100 hover:bg-emerald-500/25">Descargar toda la tabla Excel</a>
                @endif
                <a href="{{ $data['back_url'] }}" class="inline-flex min-h-10 items-center rounded-xl border border-white/10 bg-white/10 px-4 py-2 text-sm text-white/80 hover:bg-white/15">Volver A Dashboard</a>
            </div>
        </div>
    </x-slot>

    <div class="mx-auto max-w-[2200px] space-y-4 p-4 sm:p-6">
        <section class="rounded-2xl border border-white/10 bg-zinc-950/25 p-4 backdrop-blur">
            <h2 class="text-lg font-semibold text-white">Periodo Consultado</h2>
            <p class="mt-1 text-sm text-white/70">{{ $data['period'] }}</p>
        </section>

        @if(session('status'))
            <div role="status" class="rounded-xl border border-emerald-300/25 bg-emerald-500/15 px-4 py-3 text-sm font-medium text-emerald-100">{{ session('status') }}</div>
        @endif
        @if($errors->has('reprocess'))
            <div role="alert" class="rounded-xl border border-red-300/25 bg-red-500/15 px-4 py-3 text-sm font-medium text-red-100">{{ $errors->first('reprocess') }}</div>
        @endif

        <section class="rounded-2xl border border-white/10 bg-zinc-950/25 p-4 backdrop-blur">
            <h2 class="mb-4 text-lg font-semibold text-white">Filtros de leads</h2>
            <form method="GET" action="{{ request()->routeIs('leads-module.*') ? route('leads-module.period') : route('dashboard.general-leads.list') }}" class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4 xl:grid-cols-5">
                <div>
                    <label for="search" class="mb-1 block text-sm text-white/70">Buscar</label>
                    <input id="search" name="search" type="search" value="{{ request('search') }}" placeholder="ID, nombre, correo o teléfono" class="w-full rounded-xl border-white/10 bg-slate-900/60 text-white">
                </div>
                <div>
                    <label for="integration_status" class="mb-1 block text-sm text-white/70">Estado de integración</label>
                    <select id="integration_status" name="integration_status" class="w-full rounded-xl border-white/10 bg-slate-900/60 text-white">
                        <option value="">Todos los estados</option>
                        @foreach(['failed' => 'Fallida', 'pending' => 'Pendiente', 'completed' => 'Completada'] as $statusValue => $statusLabel)
                            <option value="{{ $statusValue }}" @selected(request('integration_status') === $statusValue)>{{ $statusLabel }}</option>
                        @endforeach
                    </select>
                </div>
                @foreach([
                    ['customer_id', 'Cliente', $data['filters']['customers']],
                    ['integration_id', 'Integración', $data['filters']['integrations']],
                    ['source', 'Fuente', $data['filters']['sources']],
                    ['campaign_origin', 'Origen', $data['filters']['origins']],
                    ['plataforma', 'Medio', $data['filters']['types']],
                    ['crm_state', 'Estado CRM', $data['filters']['crm_states']],
                    ['qualification', 'Calificación', $data['filters']['qualifications']],
                    ['lenguaje', 'Idioma', $data['filters']['languages']],
                    ['geo', 'Geografía', $data['filters']['geos']],
                ] as [$field, $label, $options])
                    <div>
                        <label for="{{ $field }}" class="mb-1 block text-sm text-white/70">{{ $label }}</label>
                        <select id="{{ $field }}" name="{{ $field }}" class="w-full rounded-xl border-white/10 bg-slate-900/60 text-white">
                            @foreach($options as $option)
                                <option value="{{ $option['value'] }}" @selected($option['selected'])>{{ $option['label'] }}</option>
                            @endforeach
                        </select>
                    </div>
                @endforeach
                <div>
                    <label for="from" class="mb-1 block text-sm text-white/70">Desde</label>
                    <input id="from" name="from" type="datetime-local" value="{{ $data['filters']['from'] }}" class="w-full rounded-xl border-white/10 bg-slate-900/60 text-white">
                </div>
                <div>
                    <label for="to" class="mb-1 block text-sm text-white/70">Hasta</label>
                    <input id="to" name="to" type="datetime-local" value="{{ $data['filters']['to'] }}" class="w-full rounded-xl border-white/10 bg-slate-900/60 text-white">
                </div>
                <div class="flex items-end gap-2 sm:col-span-2 lg:col-span-4 xl:col-span-5">
                    <button type="submit" class="min-h-11 rounded-xl border border-white/10 bg-white/10 px-4 py-2 text-sm font-semibold text-white hover:bg-white/15">Aplicar filtros</button>
                    <a href="{{ $data['filters']['clear_url'] }}" class="inline-flex min-h-11 items-center rounded-xl border border-white/10 bg-zinc-950/25 px-4 py-2 text-sm font-semibold text-white/80 hover:bg-white/10">Limpiar filtros</a>
                </div>
            </form>
        </section>

        <section class="rounded-2xl border border-white/10 bg-zinc-950/25 p-4 backdrop-blur">
            <div class="mb-4 flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between">
                <h2 class="text-lg font-semibold text-white">Datos Completos De Leads en LQ</h2>
                <p class="text-xs text-white/50">Incluye los campos solicitados, sin Agent, Fields Custom ni Message.</p>
            </div>

            <div class="overflow-x-auto rounded-xl border border-white/10">
                <table class="min-w-max text-xs">
                    <thead class="bg-white/5 text-white/70">
                        <tr>
                            @foreach($data['columns'] as $column)
                                <th class="whitespace-nowrap px-3 py-2 text-left font-semibold">{{ $column['label'] }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/10">
                        @forelse($data['leads'] as $lead)
                            <tr class="text-white/80 hover:bg-white/5">
                                @foreach($data['columns'] as $column)
                                    @php
                                        $display = $lead[$column['key']] ?? '';
                                        $display = $display === '' ? 'Sin Dato' : $display;
                                        $integrationBadges = $column['key'] === 'integration_statuses_text'
                                            ? ($lead['integration_statuses_badges'] ?? [])
                                            : [];
                                    @endphp

                                    @if($column['key'] === 'integration_statuses_text' && count($integrationBadges) > 0)
                                        <td class="max-w-sm px-3 py-2" title="{{ $display }}">
                                            <div class="flex max-w-sm flex-wrap gap-1.5">
                                                @foreach($integrationBadges as $badge)
                                                    @php
                                                        $badgeClass = ($badge['is_success'] ?? false)
                                                            ? 'border-emerald-300/25 bg-emerald-500/20 text-emerald-100'
                                                            : (($badge['is_pending'] ?? false)
                                                                ? 'border-amber-300/25 bg-amber-500/20 text-amber-100'
                                                                : 'border-red-300/25 bg-red-500/20 text-red-100');
                                                    @endphp
                                                    @if(($badge['can_reprocess'] ?? false) && $canReprocessIntegration)
                                                        <form method="POST" action="{{ route('leads-module.reprocess-integration', array_merge(['leadIntegration' => $badge['id']], request()->query())) }}" onsubmit="return confirm('¿Enviar nuevamente este lead únicamente a la integración seleccionada?');">
                                                            @csrf
                                                            <button type="submit" class="inline-flex max-w-full items-center gap-1.5 rounded-lg border px-2 py-1 text-left text-[11px] font-semibold leading-tight {{ $badgeClass }} hover:brightness-125 focus:outline-none focus:ring-2 focus:ring-white/60" title="Clic para reenviar a {{ $badge['integration'] }} · Reintentos realizados: {{ $badge['reprocess_count'] ?? 0 }}">
                                                                <span class="truncate">{{ $badge['text'] }}</span>
                                                                <span class="shrink-0 text-[10px] opacity-75">↻ Reenviar</span>
                                                            </button>
                                                        </form>
                                                    @else
                                                        <span class="inline-flex max-w-full items-center rounded-lg border px-2 py-1 text-[11px] font-semibold leading-tight {{ $badgeClass }}" title="{{ $badge['text'] ?? '' }}">
                                                            <span class="truncate">{{ $badge['text'] ?? '' }}</span>
                                                        </span>
                                                    @endif
                                                @endforeach
                                            </div>
                                        </td>
                                    @else
                                        <td class="max-w-xs truncate whitespace-nowrap px-3 py-2" title="{{ $display }}">
                                            {{ $display }}
                                        </td>
                                    @endif
                                @endforeach
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ count($data['columns']) }}" class="px-3 py-8 text-center text-white/50">Sin Leads Para Estos Filtros</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="mt-4">
                {{ $data['leads']->links() }}
            </div>
        </section>
    </div>
</x-app-layout>
