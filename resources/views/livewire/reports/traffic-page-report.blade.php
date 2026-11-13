<div class="mx-auto max-w-[1800px] space-y-6 p-4 sm:p-6" @if($reportIsPending || $investmentReportIsPending || $googleAdsReportIsPending || $metaAdsReportIsPending) wire:poll.3s="refreshAvailableReportStatuses" @endif>
    <header class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-3xl font-bold text-white">Reportes</h1>
        </div>
    </header>

    @error('report')<div class="rounded-xl border border-rose-300/20 bg-rose-500/10 px-4 py-3 text-sm text-rose-100">{{ $message }}</div>@enderror

    @if(!$selectedReport)
    <section class="rounded-2xl border border-white/10 bg-zinc-950/25 p-4 backdrop-blur sm:p-5">
        <form wire:submit.prevent="applyFilters" class="space-y-5">
            <div>
                <h2 class="text-lg font-semibold text-white">Filtros del reporte</h2>
                <p class="mt-1 text-sm text-white/55">Solo aparecen tus clientes. Las fechas incluyen días completos y permiten consultar hasta ayer.</p>
            </div>
            <div class="grid gap-4 md:grid-cols-2">
                <div>
                    <label for="traffic-date-from" class="mb-1 block text-sm text-white/70">Fecha desde</label>
                    <input id="traffic-date-from" type="date" wire:model="dateFrom" max="{{ now('America/Bogota')->startOfDay()->subDay()->toDateString() }}" class="min-h-11 w-full rounded-xl border-white/10 bg-slate-900/60 text-white">
                    @error('dateFrom')<p class="mt-1 text-xs text-rose-200">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="traffic-date-to" class="mb-1 block text-sm text-white/70">Fecha hasta</label>
                    <input id="traffic-date-to" type="date" wire:model="dateTo" max="{{ now('America/Bogota')->startOfDay()->subDay()->toDateString() }}" class="min-h-11 w-full rounded-xl border-white/10 bg-slate-900/60 text-white">
                    @error('dateTo')<p class="mt-1 text-xs text-rose-200">{{ $message }}</p>@enderror
                </div>
            </div>
            <fieldset>
                <legend class="mb-2 block w-full text-sm text-white/70"><span>Clientes <span class="text-white/45">(elige uno o varios)</span></span><span class="float-right text-xs text-white/55">{{ count($customerIds) }} seleccionados de {{ $totalCustomerOptions }}</span></legend>
                @error('customerIds')<p class="mb-2 text-xs text-rose-200">{{ $message }}</p>@enderror
                <div class="mb-2 flex flex-col gap-2 sm:flex-row">
                    <input type="search" wire:model.live.debounce.250ms="customerSearch" placeholder="Buscar cliente por nombre o ID…" aria-label="Buscar clientes" class="min-h-10 w-full rounded-xl border border-white/10 bg-slate-900/60 px-3 text-sm text-white placeholder:text-white/40 focus:border-violet-400 focus:ring-violet-400 sm:max-w-md">
                    <div class="flex gap-2">
                        <button type="button" wire:click="selectVisibleCustomers" @disabled($customers === []) class="min-h-10 rounded-xl border border-white/10 bg-white/5 px-3 text-xs font-semibold text-white/80 hover:bg-white/10 disabled:cursor-not-allowed disabled:opacity-40">Seleccionar resultados</button>
                        <button type="button" wire:click="clearCustomerSelection" @disabled($customerIds === []) class="min-h-10 rounded-xl border border-white/10 bg-white/5 px-3 text-xs font-semibold text-white/80 hover:bg-white/10 disabled:cursor-not-allowed disabled:opacity-40">Limpiar selección</button>
                    </div>
                </div>
                <p class="mb-2 text-xs text-white/45">Selecciona al menos un cliente. La búsqueda solo muestra clientes asociados a tu usuario.</p>
                <div class="grid max-h-56 grid-cols-1 gap-2 overflow-y-auto rounded-xl border border-white/10 bg-slate-950/30 p-3 sm:grid-cols-2 xl:grid-cols-3">
                    @forelse($customers as $customer)
                        <label class="flex cursor-pointer items-center gap-3 rounded-lg px-2 py-2 text-sm text-white/80 hover:bg-white/5">
                            <input type="checkbox" wire:model="customerIds" value="{{ $customer['id'] }}" class="rounded border-white/20 bg-slate-900 text-violet-500 focus:ring-violet-400">
                            <span>{{ $customer['name'] }}</span>
                        </label>
                    @empty
                        <p class="col-span-full py-2 text-sm text-white/50">{{ $totalCustomerOptions === 0 ? 'No hay clientes asociados a este usuario.' : 'No se encontraron clientes con esa búsqueda.' }}</p>
                    @endforelse
                </div>
                @error('customerIds.*')<p class="mt-1 text-xs text-rose-200">{{ $message }}</p>@enderror
            </fieldset>
            <div class="flex flex-wrap items-center gap-3">
                <button type="submit" class="inline-flex min-h-11 items-center rounded-xl bg-violet-600 px-5 py-2 text-sm font-semibold text-white hover:bg-violet-500 disabled:cursor-not-allowed disabled:opacity-50">
                    <span wire:loading.remove wire:target="applyFilters">Buscar reportes</span>
                    <span wire:loading wire:target="applyFilters">Buscando…</span>
                </button>
                <button type="button" wire:click="clearFilters" class="min-h-11 rounded-xl border border-white/10 bg-white/5 px-4 py-2 text-sm font-semibold text-white/80 hover:bg-white/10">Limpiar filtros</button>
            </div>
        </form>
    </section>
    @endif

    @if($hasSearched && !$selectedReport)
        <section>
            <div class="mb-4"><h2 class="text-2xl font-bold text-white">Reportes disponibles</h2><p class="mt-1 text-sm text-white/55">Elige el reporte que quieres consultar con los filtros seleccionados.</p></div>
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                @forelse($availableReports as $availableReport)
                    <article class="flex min-h-56 flex-col rounded-2xl border border-white/10 bg-zinc-950/25 p-5 backdrop-blur">
                        <div class="mb-4 flex h-12 w-12 items-center justify-center rounded-xl bg-white/10 text-xl text-white">▥</div>
                        <h3 class="text-lg font-bold text-white">{{ $availableReport['title'] }}</h3>
                        <p class="mt-2 flex-1 text-sm text-white/60">{{ $availableReport['description'] }}</p>
                        @if($availableReport['slug'] === 'trafico-pagina')
                        <div class="mt-4 flex items-center gap-2 text-xs {{ $reportStatus === 'ready' ? 'text-emerald-200' : ($reportStatus === 'failed' ? 'text-rose-200' : 'text-amber-100') }}">
                            @if($reportStatus === 'ready')<span>Datos listos en caché</span>@elseif($reportStatus === 'failed')<span>Consulta fallida</span>@else<span class="inline-flex items-center gap-2"><span class="h-2 w-2 animate-pulse rounded-full bg-amber-300"></span>Preparando consulta en reportes…</span>@endif
                        </div>
                        @elseif($availableReport['slug'] === 'google-ads')
                        <div class="mt-4 flex items-center gap-2 text-xs {{ $googleAdsStatus === 'ready' ? 'text-emerald-200' : ($googleAdsStatus === 'failed' ? 'text-rose-200' : 'text-amber-100') }}">
                            @if($googleAdsStatus === 'ready')<span>Datos de Google Ads listos en caché</span>@elseif($googleAdsStatus === 'failed')<span>Consulta fallida</span>@elseif($googleAdsStatus === 'stalled')<span>La cola reportes no ha iniciado el job. Reinicia el worker.</span>@else<span class="inline-flex items-center gap-2"><span class="h-2 w-2 animate-pulse rounded-full bg-amber-300"></span>Consultando Google Ads en reportes…</span>@endif
                        </div>
                        @elseif($availableReport['slug'] === 'meta-ads')
                        <div class="mt-4 flex items-center gap-2 text-xs {{ $metaAdsStatus === 'ready' ? 'text-emerald-200' : ($metaAdsStatus === 'failed' ? 'text-rose-200' : 'text-amber-100') }}">
                            @if($metaAdsStatus === 'ready')<span>Datos de Meta Ads listos en caché</span>@elseif($metaAdsStatus === 'failed')<span>Consulta fallida</span>@elseif($metaAdsStatus === 'stalled')<span>La cola reportes no ha iniciado el job. Reinicia el worker.</span>@else<span class="inline-flex items-center gap-2"><span class="h-2 w-2 animate-pulse rounded-full bg-amber-300"></span>Consultando Meta Ads en reportes…</span>@endif
                        </div>
                        @elseif(in_array($availableReport['slug'], ['meta-ads-mensual', 'google-ads-mensual'], true))
                        <div class="mt-4 flex items-center gap-2 text-xs text-white/50">Consulta anual bajo demanda; se prepara al abrir el reporte.</div>
                        @else
                        <div class="mt-4 flex items-center gap-2 text-xs {{ $investmentStatus === 'ready' ? 'text-emerald-200' : ($investmentStatus === 'failed' ? 'text-rose-200' : 'text-amber-100') }}">
                            @if($investmentStatus === 'ready')<span>Datos de Meta y Google Ads listos en caché</span>@elseif($investmentStatus === 'failed')<span>Consulta de plataformas fallida</span>@elseif($investmentStatus === 'stalled')<span>La cola reportes no ha iniciado el job. Reinicia el worker.</span>@else<span class="inline-flex items-center gap-2"><span class="h-2 w-2 animate-pulse rounded-full bg-amber-300"></span>Consultando Meta y Google Ads en reportes…</span>@endif
                        </div>
                        @endif
                        @if($availableReport['slug'] === 'presupuesto-inversion-general')
                        <a href="{{ route('reportes.inversion.general', ['dateFrom' => $appliedDateFrom, 'dateTo' => $appliedDateTo, 'customerIds' => $appliedCustomerIds]) }}" class="mt-4 w-fit rounded-xl bg-violet-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-violet-500">Abrir reporte</a>
                        @elseif($availableReport['slug'] === 'presupuesto-inversion-cliente')
                        <a href="{{ route('reportes.inversion.cliente', ['dateFrom' => $appliedDateFrom, 'dateTo' => $appliedDateTo, 'customerIds' => $appliedCustomerIds]) }}" class="mt-4 w-fit rounded-xl bg-violet-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-violet-500">Abrir reporte</a>
                        @elseif($availableReport['slug'] === 'google-ads')
                        <a href="{{ route('reportes.google-ads', ['dateFrom' => $appliedDateFrom, 'dateTo' => $appliedDateTo, 'customerIds' => $appliedCustomerIds]) }}" class="mt-4 w-fit rounded-xl bg-violet-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-violet-500">Abrir reporte</a>
                        @elseif($availableReport['slug'] === 'meta-ads')
                        <a href="{{ route('reportes.meta-ads', ['dateFrom' => $appliedDateFrom, 'dateTo' => $appliedDateTo, 'customerIds' => $appliedCustomerIds]) }}" class="mt-4 w-fit rounded-xl bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-500">Abrir reporte</a>
                        @elseif($availableReport['slug'] === 'meta-ads-mensual')
                        <a href="{{ route('reportes.meta-ads-mensual', ['year' => \Illuminate\Support\Carbon::parse($appliedDateFrom)->year, 'customerIds' => $appliedCustomerIds]) }}" class="mt-4 w-fit rounded-xl bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-500">Abrir reporte</a>
                        @elseif($availableReport['slug'] === 'google-ads-mensual')
                        <a href="{{ route('reportes.google-ads-mensual', ['year' => \Illuminate\Support\Carbon::parse($appliedDateFrom)->year, 'customerIds' => $appliedCustomerIds]) }}" class="mt-4 w-fit rounded-xl bg-violet-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-violet-500">Abrir reporte</a>
                        @else
                        <button type="button" wire:click="openReport('{{ $availableReport['slug'] }}')" wire:loading.attr="disabled" class="mt-4 w-fit rounded-xl bg-violet-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-violet-500 disabled:opacity-50">
                            <span wire:loading.remove wire:target="openReport">Abrir reporte</span><span wire:loading wire:target="openReport">Abriendo…</span>
                        </button>
                        @endif
                    </article>
                @empty
                    <p class="text-sm text-white/60">No hay reportes activos disponibles con tus permisos.</p>
                @endforelse
            </div>
        </section>
    @endif

    @if($selectedReport && !$report)
        <section class="rounded-2xl border border-white/10 bg-zinc-950/25 p-6 text-white">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div class="flex items-center gap-3">
                    @if($reportIsPending)<span class="h-4 w-4 animate-spin rounded-full border-2 border-white/25 border-t-violet-300"></span>@endif
                    <div><h2 class="font-semibold">{{ $reportIsPending ? 'Preparando reporte' : 'Reporte no disponible' }}</h2><p class="mt-1 text-sm text-white/60">{{ $reportIsPending ? 'La consulta está en la cola reportes. Esta vista se actualizará cuando termine.' : 'Revisa los filtros o vuelve a intentar la consulta.' }}</p></div>
                </div>
                <button type="button" wire:click="backToGrid" class="rounded-xl border border-white/10 bg-white/5 px-4 py-2 text-sm font-semibold text-white/80 hover:bg-white/10">← Volver a reportes</button>
            </div>
        </section>
    @endif

    @if($report && $selectedReport === 'trafico-pagina')
        <div class="flex flex-wrap items-end justify-between gap-4 rounded-2xl border border-white/10 bg-zinc-950/25 p-5 backdrop-blur">
            <div>
                <p class="text-xs font-semibold uppercase tracking-[.18em] text-violet-200">Leadsquality · Reporte de marketing</p>
                <h1 class="mt-2 text-2xl font-bold text-white">Reporte de tráfico de página web</h1>
                <p class="mt-1 text-sm text-white/65">{{ implode(', ', $appliedCustomerNames) ?: 'Clientes seleccionados' }} · {{ \Illuminate\Support\Carbon::parse($appliedDateFrom)->format('d/m/Y') }} al {{ \Illuminate\Support\Carbon::parse($appliedDateTo)->format('d/m/Y') }}</p>
                <p class="mt-1 text-xs text-white/50">Propiedades GA4 consultadas: {{ implode(', ', $report['property_names'] ?: ['sin nombre disponible']) }}</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <button type="button" wire:click="backToGrid" class="rounded-xl border border-white/10 bg-white/5 px-4 py-2 text-sm font-semibold text-white/80 hover:bg-white/10">← Volver a reportes</button>
                @if(auth()->user()?->hasPermission(\App\Services\AccessControl\PermissionCatalog::PREFIX.'.reportes_trafico_pagina.descargar_pdf'))
                    <button type="button" wire:click="downloadPdf" wire:loading.attr="disabled" class="rounded-xl bg-violet-600 px-4 py-2 text-sm font-semibold text-white hover:bg-violet-500 disabled:opacity-50">
                        <span wire:loading.remove wire:target="downloadPdf">Descargar PDF</span>
                        <span wire:loading wire:target="downloadPdf">Generando PDF…</span>
                    </button>
                @endif
            </div>
        </div>
        <section class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            <div class="rounded-2xl border border-white/10 bg-zinc-950/25 p-4"><p class="text-sm text-white/55">Usuarios totales</p><p class="mt-2 text-3xl font-bold text-white">{{ number_format($totalUsers, 0, ',', '.') }}</p></div>
            <div class="rounded-2xl border border-white/10 bg-zinc-950/25 p-4"><p class="text-sm text-white/55">Usuarios nuevos</p><p class="mt-2 text-3xl font-bold text-white">{{ number_format($newUsers, 0, ',', '.') }}</p></div>
            <div class="rounded-2xl border border-white/10 bg-zinc-950/25 p-4"><p class="text-sm text-white/55">Propiedades consultadas</p><p class="mt-2 text-3xl font-bold text-white">{{ $propertyCount }}</p></div>
            <div class="rounded-2xl border border-white/10 bg-zinc-950/25 p-4"><p class="text-sm text-white/55">Periodo</p><p class="mt-2 text-lg font-semibold text-white">{{ \Illuminate\Support\Carbon::parse($appliedDateFrom)->format('d/m/Y') }} – {{ \Illuminate\Support\Carbon::parse($appliedDateTo)->format('d/m/Y') }}</p><p class="mt-1 text-xs text-white/45">Comparación: periodo anterior de igual duración</p></div>
        </section>

        <section class="space-y-4">
            <article class="rounded-2xl border border-white/10 bg-zinc-950/25 p-4 backdrop-blur sm:p-5">
                <div><h2 class="text-xl font-bold text-white">Total de usuarios por canal</h2><p class="mt-1 text-sm text-white/55">Permite identificar la cantidad de usuarios por canal que llegan a la página web y su variación frente al periodo anterior.</p></div>
                <div class="mt-5 grid gap-5 xl:grid-cols-2">
                    <div class="overflow-x-auto">
                        <table data-sortable-table class="min-w-full text-left text-sm">
                            <thead class="bg-violet-600/80 text-xs text-white"><tr><x-sort-header :index="0" label="Canales" /><x-sort-header :index="1" label="Total de usuarios" align="right" /><x-sort-header :index="2" label="% Δ" align="right" /></tr></thead>
                            <tbody class="divide-y divide-white/5 text-white/75">
                                @foreach($report['channels'] as $channel)
                                    <tr><td class="px-3 py-2">{{ $channel['name'] }}</td><td data-sort-value="{{ $channel['users'] }}" class="px-3 py-2 text-right">{{ number_format($channel['users'], 0, ',', '.') }}</td><td data-sort-value="{{ $channel['change_percent'] ?? '' }}" class="px-3 py-2 text-right {{ ($channel['change_percent'] ?? 0) >= 0 ? 'text-emerald-200' : 'text-rose-200' }}">{{ $channel['change_percent'] === null ? '—' : number_format($channel['change_percent'], 1, ',', '.').' %' }}</td></tr>
                                @endforeach
                                <tr data-sort-fixed class="bg-white/[.04] font-semibold text-white"><td class="px-3 py-2">Total</td><td data-sort-value="{{ $totalUsers }}" class="px-3 py-2 text-right">{{ number_format($totalUsers, 0, ',', '.') }}</td><td data-sort-value="{{ $totalChangePercent ?? '' }}" class="px-3 py-2 text-right {{ ($totalChangePercent ?? 0) >= 0 ? 'text-emerald-200' : 'text-rose-200' }}">{{ $totalChangePercent === null ? '—' : number_format($totalChangePercent, 1, ',', '.').' %' }}</td></tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="min-w-0">
                        @if($hasDailyChannelData)
                            <div class="mb-2 flex flex-wrap gap-x-3 gap-y-1">
                                @foreach($channelSeries as $series)
                                    <span class="inline-flex items-center gap-1.5 text-[11px] text-white/65"><i class="h-2 w-2 rounded-full" style="background:{{ $series['color'] }}"></i>{{ $series['name'] }}</span>
                                @endforeach
                            </div>
                            <svg viewBox="0 0 780 230" class="h-72 w-full" role="img" aria-label="Tendencia diaria de usuarios por canal">
                                @foreach([30, 70, 110, 150, 190] as $y)
                                    <line x1="44" y1="{{ $y }}" x2="744" y2="{{ $y }}" stroke="rgba(255,255,255,.12)" stroke-width="1" />
                                @endforeach
                                @foreach($channelSeries as $series)
                                    <polyline points="{{ $series['points'] }}" fill="none" stroke="{{ $series['color'] }}" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round" />
                                @endforeach
                                @foreach($report['days'] as $index => $day)
                                    @if($index === 0 || $index === count($report['days']) - 1 || $index % max(1, (int) ceil(count($report['days']) / 8)) === 0)
                                        <text x="{{ 44 + ($index * 700 / max(1, count($report['days']) - 1)) }}" y="218" fill="rgba(255,255,255,.55)" font-size="10" text-anchor="middle">{{ $day['label'] }}</text>
                                    @endif
                                @endforeach
                            </svg>
                        @else
                            <div class="flex h-72 items-center justify-center rounded-xl border border-white/5 text-sm text-white/50">Google Analytics no devolvió actividad diaria para este período.</div>
                        @endif
                    </div>
                </div>
            </article>

            <article class="rounded-2xl border border-white/10 bg-zinc-950/25 p-4 backdrop-blur sm:p-5">
                <h2 class="text-xl font-bold text-white">Porcentaje total de usuarios por ciudad</h2>
                <p class="mt-1 text-sm text-white/55">Distribución de usuarios del periodo por ciudad.</p>
                @if($hasCityData)
                    <div class="mt-6 flex flex-wrap items-center justify-center gap-8">
                        <div class="h-56 w-56 rounded-full" style="background:{{ $cityDonut }}">
                            <div class="m-12 flex h-32 items-center justify-center rounded-full bg-slate-950 text-center"><span class="text-xs text-white/55">Usuarios<br><strong class="text-xl text-white">{{ number_format($report['totals']['city_users'], 0, ',', '.') }}</strong></span></div>
                        </div>
                        <ul class="space-y-2">
                            @foreach($report['cities'] as $index => $city)
                                <li class="flex items-center gap-2 text-sm text-white/75"><i class="h-3 w-3 rounded-full" style="background:{{ $cityPalette[$index % count($cityPalette)] }}"></i><span>{{ $city['name'] }}</span><span class="ml-2 text-white">{{ number_format($city['percent'], 1, ',', '.') }}%</span></li>
                            @endforeach
                        </ul>
                    </div>
                @else
                    <div class="mt-4 flex h-80 items-center justify-center rounded-xl border border-white/5 text-sm text-white/50">Google Analytics no devolvió usuarios con ciudad identificada para este período.</div>
                @endif
            </article>
        </section>

        <section class="space-y-4">
            <article class="rounded-2xl border border-white/10 bg-zinc-950/25 p-4 backdrop-blur sm:p-5">
                <h2 class="text-xl font-bold text-white">Usuarios nuevos vs. total de usuarios del periodo</h2>
                <p class="mt-1 text-sm text-white/55">Comparativo por canal durante el periodo seleccionado.</p>
                @if($hasComparisonData)
                    <div class="mt-5 space-y-3">
                        @foreach($report['channels'] as $channel)
                            <div class="grid grid-cols-[minmax(90px,1fr)_2fr] items-center gap-3">
                                <span class="truncate text-xs text-white/70" title="{{ $channel['name'] }}">{{ $channel['name'] }}</span>
                                <div class="space-y-1">
                                    <div class="h-3 rounded-r bg-violet-600" style="width:{{ min(100, $channel['users'] / $comparisonMaximum * 100) }}%" title="Total: {{ $channel['users'] }}"></div>
                                    <div class="h-3 rounded-r bg-teal-400" style="width:{{ min(100, $channel['new_users'] / $comparisonMaximum * 100) }}%" title="Nuevos: {{ $channel['new_users'] }}"></div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                    <div class="mt-4 flex gap-5 text-xs text-white/60"><span class="inline-flex items-center gap-2"><i class="h-2.5 w-2.5 bg-violet-600"></i>Total de usuarios</span><span class="inline-flex items-center gap-2"><i class="h-2.5 w-2.5 bg-teal-400"></i>Usuarios nuevos</span></div>
                @else
                    <div class="mt-4 flex h-80 items-center justify-center rounded-xl border border-white/5 text-sm text-white/50">No hay canales con datos para comparar.</div>
                @endif
            </article>

            <article class="rounded-2xl border border-white/10 bg-zinc-950/25 p-4 backdrop-blur sm:p-5">
                <h2 class="text-xl font-bold text-white">Páginas más visitadas del website</h2>
                <p class="mt-1 text-sm text-white/55">Ordenadas por usuarios en el periodo seleccionado.</p>
                <div class="mt-4 max-h-[32rem] overflow-auto rounded-xl border border-white/10">
                    <table data-sortable-table class="min-w-full text-left text-sm">
                        <thead class="sticky top-0 bg-violet-600/90 text-xs text-white"><tr><x-sort-header :index="0" label="Título de la página" /><x-sort-header :index="1" label="URL de la página" /><x-sort-header :index="2" label="Total de usuarios" align="right" /></tr></thead>
                        <tbody class="divide-y divide-white/5 text-white/75">
                            @forelse($report['pages'] as $page)<tr><td class="max-w-64 px-3 py-2">{{ $page['title'] }}</td><td class="max-w-72 break-all px-3 py-2 text-xs">{{ $page['url'] }}</td><td data-sort-value="{{ $page['users'] }}" class="px-3 py-2 text-right">{{ number_format($page['users'], 0, ',', '.') }}</td></tr>
                            @empty<tr data-sort-fixed><td colspan="3" class="px-3 py-8 text-center text-white/50">No hay datos de páginas para este periodo.</td></tr>@endforelse
                        </tbody>
                    </table>
                </div>
            </article>
        </section>
        <p class="text-xs text-white/45">Los usuarios se agregan por propiedad GA4 asignada; si dos propiedades miden al mismo usuario, Analytics no permite deduplicarlo entre propiedades.</p>
    @endif
</div>
