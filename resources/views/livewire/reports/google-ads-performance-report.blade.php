<div class="mx-auto max-w-[1800px] space-y-4 p-3 text-white sm:space-y-5 sm:p-5 lg:p-6" @if(in_array($reportState, ['queued', 'processing'], true) || $isRefreshing) wire:poll.4s="refreshStatus" @endif>
    <h1 class="text-3xl font-bold">Reportes</h1>
    @if($errors->has('report'))<div class="rounded-xl border border-rose-300/20 bg-rose-500/10 p-4 text-sm text-rose-100">{{ $errors->first('report') }}</div>@endif
    @if($reportState !== 'ready')
        <section class="rounded-2xl border border-white/10 bg-zinc-950/25 p-6">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div><p class="text-xs font-semibold uppercase tracking-[.18em] text-violet-200">Google Ads · Reporte de marketing</p><h2 class="mt-2 text-2xl font-bold">Reporte Google Ads</h2>
                    <p class="mt-1 text-sm text-white/60">{{ implode(', ', $customers->whereIn('id', $appliedCustomerIds)->pluck('name')->all()) }} · {{ \Illuminate\Support\Carbon::parse($dateFrom)->format('d/m/Y') }} al {{ \Illuminate\Support\Carbon::parse($dateTo)->format('d/m/Y') }}</p>
                </div><a href="{{ route('reportes.index', ['dateFrom'=>$dateFrom,'dateTo'=>$dateTo,'customerIds'=>$appliedCustomerIds]) }}" class="rounded-xl border border-white/10 bg-white/5 px-4 py-2 text-sm font-semibold text-white/80">← Volver a reportes</a>
            </div>
            <div class="mt-6 rounded-xl border border-white/10 bg-black/15 p-5 text-sm text-white/70">
                @if(in_array($reportState, ['queued', 'processing'], true))<span class="mr-2 inline-block h-2 w-2 animate-pulse rounded-full bg-amber-300"></span>Google Ads está {{ $reportState === 'queued' ? 'en la cola reportes' : 'procesando las cuentas' }}. Esta pantalla se actualizará al terminar.
                @elseif($reportState === 'failed')No fue posible consultar este reporte. Vuelve a <a class="text-violet-200 underline" href="{{ route('reportes.index', ['dateFrom'=>$dateFrom,'dateTo'=>$dateTo,'customerIds'=>$appliedCustomerIds]) }}">Reportes</a>, aplica de nuevo los filtros y verifica la credencial y acceso a las cuentas.
                @elseif($reportState === 'stalled')La cola no registró un estado. Verifica que esté activo el worker de la cola <code>reportes</code>.
                @else Los datos ya expiraron de caché. Vuelve a buscar los filtros en <a class="text-violet-200 underline" href="{{ route('reportes.index', ['dateFrom'=>$dateFrom,'dateTo'=>$dateTo,'customerIds'=>$appliedCustomerIds]) }}">Reportes</a> para iniciar una consulta nueva.
                @endif
            </div>
        </section>
    @else
        @php
            $report = $displayReport;
            $customersForReport = $customers->whereIn('id', $appliedCustomerIds)->pluck('name')->all();
            $formatMoney = fn($amount, $currency) => $currency.' '.number_format((float) $amount, 0, ',', '.');
            $change = fn($current, $previous) => $previous > 0 ? (($current - $previous) / $previous) * 100 : null;
        @endphp
        <section class="flex flex-wrap items-end justify-between gap-4 rounded-2xl border border-white/10 bg-zinc-950/25 p-5">
            <div><p class="text-xs font-semibold uppercase tracking-[.18em] text-violet-200">Leadsquality · Reporte de marketing</p><h2 class="mt-2 text-2xl font-bold">Reporte Google Ads</h2>
                <p class="mt-1 text-sm text-white/60">{{ implode(', ', $customersForReport) }} · {{ \Illuminate\Support\Carbon::parse($report['from'])->format('d/m/Y') }} al {{ \Illuminate\Support\Carbon::parse($report['to'])->format('d/m/Y') }}</p>
                <p class="mt-1 text-xs text-white/45">Cuentas consultadas: {{ count($report['accounts']) }} · Moneda según cada cuenta publicitaria</p>
            </div>
            <div class="flex flex-wrap gap-2"><a href="{{ route('reportes.index', ['dateFrom'=>$dateFrom,'dateTo'=>$dateTo,'customerIds'=>$appliedCustomerIds]) }}" class="rounded-xl border border-white/10 bg-white/5 px-4 py-2 text-sm font-semibold text-white/80">← Volver a reportes</a>
                @if($canDownload)<button type="button" wire:click="downloadPdf" wire:loading.attr="disabled" @disabled($isRefreshing) class="rounded-xl bg-violet-600 px-4 py-2 text-sm font-semibold text-white hover:bg-violet-500 disabled:cursor-wait disabled:opacity-50"><span wire:loading.remove wire:target="downloadPdf">Descargar PDF</span><span wire:loading wire:target="downloadPdf">Generando PDF…</span></button>@endif
            </div>
        </section>
        @if($report['warnings'])<div class="rounded-xl border border-amber-200/20 bg-amber-300/10 p-3 text-sm text-amber-100">{{ implode(' ', $report['warnings']) }}</div>@endif
        @if($isRefreshing)<div role="status" class="flex items-center gap-3 rounded-xl border border-amber-200/20 bg-amber-300/10 p-3 text-sm text-amber-100"><span class="inline-block h-2.5 w-2.5 shrink-0 animate-pulse rounded-full bg-amber-300"></span><span>Actualizando desde Google Ads en la cola <code>reportes</code> ({{ $refreshQueueState === 'processing' ? 'consultando las cuentas' : 'en espera' }}). Los filtros y el informe actual se mantienen hasta que lleguen los datos nuevos.</span></div>@endif
        @if($refreshMessage)<div role="status" class="rounded-xl border border-emerald-200/20 bg-emerald-300/10 p-3 text-sm text-emerald-100">{{ $refreshMessage }}</div>@endif
        <section class="rounded-2xl border border-violet-300/15 bg-zinc-950/25 p-4 sm:p-5" aria-label="Filtros visuales del reporte">
            <div class="mb-4 flex items-start gap-3">
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-violet-400/15 text-violet-200" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-5 w-5"><path stroke-linecap="round" stroke-linejoin="round" d="M4 5h16M7 12h10m-7 7h4"/><circle cx="8" cy="5" r="1.5" fill="currentColor"/><circle cx="14" cy="12" r="1.5" fill="currentColor"/><circle cx="12" cy="19" r="1.5" fill="currentColor"/></svg></span>
                <div><h2 class="text-lg font-bold">Filtrar el informe</h2><p class="mt-1 text-sm text-white/55">Los filtros se aplican al informe al instante. Elegir tipos de conversión limita las métricas y oculta filas sin conversiones de esos tipos; para ver inversión y clics usa moneda o campaña.</p></div>
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <label class="block text-sm font-medium text-white/80">Moneda
                    <select wire:model.live="currencyFilter" class="mt-1.5 min-h-11 w-full rounded-xl border border-teal-300/20 bg-slate-950/60 px-3 text-white focus:border-teal-300 focus:outline-none focus:ring-2 focus:ring-teal-400/30">
                        <option value="all">Todas las monedas</option>
                        @foreach($availableCurrencies as $currency)<option value="{{ $currency }}">{{ $currency }}</option>@endforeach
                    </select>
                </label>
                <label class="block text-sm font-medium text-white/80">Campaña <span class="font-normal text-white/45">(todo el informe)</span>
                    <select wire:model.live="campaignFilter" class="mt-1.5 min-h-11 w-full rounded-xl border border-violet-300/20 bg-slate-950/60 px-3 text-white focus:border-violet-300 focus:outline-none focus:ring-2 focus:ring-violet-400/30">
                        <option value="all">Todas las campañas</option>
                        @foreach($availableCampaigns as $campaign)<option value="{{ $campaign['filter_id'] }}">{{ $campaign['name'] }}</option>@endforeach
                    </select>
                </label>
            </div>
            <fieldset class="mt-4 rounded-xl border border-white/10 bg-black/10 p-3 sm:p-4">
                <legend class="text-sm font-semibold text-white/85">Tipo de conversión <span class="font-normal text-white/45">(elige uno o varios)</span></legend>
                <div class="mb-3 mt-2 flex justify-end"><button type="button" wire:click="selectAllConversionTypes" class="rounded-lg px-3 py-1.5 text-xs font-semibold {{ empty($conversionTypeFilter) ? 'bg-violet-500/20 text-violet-100' : 'border border-white/10 text-white/65 hover:bg-white/5' }}">{{ empty($conversionTypeFilter) ? 'Todos (sin filtro)' : 'Mostrar todos' }}</button></div>
                <div class="grid max-h-48 grid-cols-1 gap-2 overflow-y-auto sm:grid-cols-2 xl:grid-cols-3">
                    @forelse($availableConversionTypes as $type)
                        <label class="flex min-w-0 items-start gap-2.5 rounded-lg border border-white/5 px-3 py-2 text-sm text-white/75 hover:border-violet-300/20 hover:bg-white/[.03]">
                            <input type="checkbox" wire:model.live="conversionTypeFilter" value="{{ $type }}" class="mt-0.5 rounded border-white/20 bg-slate-900 text-violet-500 focus:ring-violet-400">
                            <span class="break-words">{{ $type }}</span>
                        </label>
                    @empty
                        <p class="text-sm text-white/50">No se encontraron tipos de conversión para los filtros actuales.</p>
                    @endforelse
                </div>
            </fieldset>
            <p class="mt-3 text-xs leading-relaxed text-white/45">Moneda y campaña filtran todo el informe. El tipo de conversión filtra las métricas y las filas sin conversiones del tipo elegido. La inversión y los clics no cambian al filtrar tipos de conversión. Los filtros se aplican sobre los datos cargados; actualiza desde Google Ads solo cuando necesites datos nuevos.</p>
            <div class="mt-4 flex flex-wrap items-center justify-between gap-3 border-t border-white/10 pt-4"><span class="text-xs text-white/45">Los filtros no vuelven a consultar Google Ads.</span><button type="button" wire:click="refreshFromGoogleAds" wire:loading.attr="disabled" @disabled($isRefreshing) class="inline-flex min-h-11 items-center gap-2 rounded-xl bg-violet-600 px-4 py-2.5 text-sm font-semibold text-white shadow-lg shadow-violet-950/20 transition hover:bg-violet-500 disabled:cursor-wait disabled:opacity-60"><span aria-hidden="true">↻</span>{{ $isRefreshing ? 'Consultando Google Ads…' : 'Actualizar datos desde Google Ads' }}</button></div>
        </section>
        <section class="grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
            @php
                $conversionDelta = $report['totals']['conversion_change'];
                $conversionRateDelta = $report['totals']['conversion_rate_change'];
                $ctrDelta = $report['totals']['ctr_change'];
            $trend = function ($value): array {
                if ($value === null) return ['arrow' => '—', 'class' => 'bg-white/5 text-white/50', 'label' => 'Sin comparación'];
                $value = (float) $value;
                $arrow = $value > 0 ? '↑' : ($value < 0 ? '↓' : '→');
                $class = $value > 0 ? 'bg-emerald-400/10 text-emerald-200' : ($value < 0 ? 'bg-rose-400/10 text-rose-200' : 'bg-white/5 text-white/65');
                return ['arrow' => $arrow, 'class' => $class, 'label' => number_format(abs($value), 1, ',', '.').' % vs. periodo anterior'];
            };
            $conversionTrend = $trend($conversionDelta);
            $conversionRateTrend = $trend($conversionRateDelta);
            $ctrTrend = $trend($ctrDelta);
            @endphp
            <article class="rounded-2xl border border-emerald-300/15 bg-zinc-950/25 p-4"><div class="flex items-center justify-between gap-2"><p class="text-sm text-white/60">Conversiones</p><span class="flex h-9 w-9 items-center justify-center rounded-xl bg-emerald-400/15 text-emerald-200"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="h-5 w-5"><path stroke-linecap="round" stroke-linejoin="round" d="m5 12 4 4L19 6"/></svg></span></div><p class="mt-2 text-3xl font-bold">{{ number_format($report['totals']['conversions'], 0, ',', '.') }}</p><p class="mt-2 inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold {{ $conversionTrend['class'] }}"><span class="text-sm" aria-hidden="true">{{ $conversionTrend['arrow'] }}</span>{{ $conversionTrend['label'] }}</p></article>
            <article class="rounded-2xl border border-white/10 bg-zinc-950/25 p-4"><div class="mb-2 flex items-center justify-between gap-2"><p class="text-sm text-white/60">Coste por conversión</p><span class="flex h-9 w-9 items-center justify-center rounded-xl bg-amber-400/15 text-amber-200"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-5 w-5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3v18m4-14.5a4 4 0 0 0-4-1.5c-2.2 0-4 1.3-4 3s1.8 3 4 3 4 1.3 4 3-1.8 3-4 3a4 4 0 0 1-4-1.5"/></svg></span></div>
                @foreach($report['totals']['cost_per_conversion_by_currency'] as $currency => $amount)
                    @php
                        $delta = $report['totals']['cost_per_conversion_change_by_currency'][$currency] ?? null;
                        $trendState = $trend($delta);
                    @endphp
                    <p class="mt-2 text-xl font-bold">{{ $formatMoney($amount, $currency) }}</p><p class="mt-2 inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold {{ $trendState['class'] }}"><span class="text-sm" aria-hidden="true">{{ $trendState['arrow'] }}</span>{{ $trendState['label'] }}</p>
                @endforeach
            </article>
            <article class="rounded-2xl border border-white/10 bg-zinc-950/25 p-4"><div class="mb-2 flex items-center justify-between gap-2"><p class="text-sm text-white/60">Inversión</p><span class="flex h-9 w-9 items-center justify-center rounded-xl bg-teal-400/15 text-teal-200"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-5 w-5"><path stroke-linecap="round" stroke-linejoin="round" d="M4 19V5m0 14h17M8 15l3-4 3 2 5-7"/></svg></span></div>
                @foreach($report['totals']['cost_by_currency'] as $currency => $amount)
                    @php
                        $delta = $report['totals']['cost_change_by_currency'][$currency] ?? null;
                        $trendState = $trend($delta);
                    @endphp
                    <p class="mt-2 text-xl font-bold">{{ $formatMoney($amount, $currency) }}</p><p class="mt-2 inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold {{ $trendState['class'] }}"><span class="text-sm" aria-hidden="true">{{ $trendState['arrow'] }}</span>{{ $trendState['label'] }}</p>
                @endforeach
            </article>
            <article class="rounded-2xl border border-sky-300/15 bg-zinc-950/25 p-4"><div class="flex items-center justify-between gap-2"><p class="text-sm text-white/60">Tasa de conversión</p><span class="flex h-9 w-9 items-center justify-center rounded-xl bg-sky-400/15 text-sky-200"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-5 w-5"><path stroke-linecap="round" stroke-linejoin="round" d="M13 2 4 14h7l-1 8 10-13h-7l1-7Z"/></svg></span></div><p class="mt-2 text-3xl font-bold">{{ number_format($report['totals']['conversion_rate'], 2, ',', '.') }}%</p><p class="mt-2 inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold {{ $conversionRateTrend['class'] }}"><span class="text-sm" aria-hidden="true">{{ $conversionRateTrend['arrow'] }}</span>{{ $conversionRateTrend['label'] }}</p></article>
            <article class="rounded-2xl border border-violet-300/15 bg-zinc-950/25 p-4"><div class="flex items-center justify-between gap-2"><p class="text-sm text-white/60">CTR</p><span class="flex h-9 w-9 items-center justify-center rounded-xl bg-violet-400/15 text-violet-200"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-5 w-5"><path stroke-linecap="round" stroke-linejoin="round" d="m5 3 14 9-7 1-4 7L5 3Z"/></svg></span></div><p class="mt-2 text-3xl font-bold">{{ number_format($report['totals']['ctr'], 2, ',', '.') }}%</p><p class="mt-2 inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold {{ $ctrTrend['class'] }}"><span class="text-sm" aria-hidden="true">{{ $ctrTrend['arrow'] }}</span>{{ $ctrTrend['label'] }}</p><p class="mt-1 text-xs text-white/50">{{ number_format($report['totals']['clicks'], 0, ',', '.') }} clics</p></article>
        </section>
        <p class="-mt-2 rounded-xl border border-white/5 bg-black/10 px-3 py-2 text-xs leading-relaxed text-white/55">Comparación frente al periodo anterior de igual duración. Verde indica una variación positiva (aumento); rojo indica una variación negativa (disminución). La flecha muestra la dirección del cambio.</p>

        <section class="rounded-2xl border border-white/10 bg-zinc-950/25 p-5">
            <h2 class="text-xl font-bold">Gasto por cliente</h2>
            <p class="mt-1 text-sm text-white/55">Suma de las cuentas Google Ads asociadas a cada cliente. Una cuenta compartida aparece en cada cliente asociado, pero se consulta una sola vez y no duplica el total general.</p>
            <div class="mt-4 overflow-x-auto"><table data-sortable-table class="min-w-[700px] text-left text-sm">
                <thead class="bg-violet-600/80 text-xs text-white"><tr><x-sort-header :index="0" label="Cliente"/><x-sort-header :index="1" label="Moneda"/><x-sort-header :index="2" label="Inversión" align="right"/><x-sort-header :index="3" label="Conversiones" align="right"/><x-sort-header :index="4" label="Cuentas" align="right"/><x-sort-header :index="5" label="Cuentas compartidas" align="right"/></tr></thead>
                <tbody class="divide-y divide-white/5 text-white/75">
                    @foreach($report['customer_totals'] as $row)<tr><td class="px-3 py-2">{{ $row['customer'] }}</td><td class="px-3 py-2">{{ $row['currency'] }}</td><td data-sort-value="{{ $row['cost'] }}" class="px-3 py-2 text-right">{{ $formatMoney($row['cost'], $row['currency']) }}</td><td data-sort-value="{{ $row['conversions'] }}" class="px-3 py-2 text-right">{{ number_format($row['conversions'],0,',','.') }}</td><td data-sort-value="{{ $row['accounts'] }}" class="px-3 py-2 text-right">{{ $row['accounts'] }}</td><td data-sort-value="{{ $row['shared_accounts'] }}" class="px-3 py-2 text-right">{{ $row['shared_accounts'] ? 'Compartidas: '.$row['shared_accounts'] : '—' }}</td></tr>@endforeach
                </tbody>
            </table></div>
        </section>

        <section class="rounded-2xl border border-white/10 bg-zinc-950/25 p-4 sm:p-5">
            <div class="flex items-start gap-3"><span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-teal-400/15 text-teal-200"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-5 w-5"><path stroke-linecap="round" stroke-linejoin="round" d="M3 3v18h18M7 14l4-4 4 4 6-7"/></svg></span><div><h2 class="text-xl font-bold">Conversiones y coste por conversión por día</h2><p class="mt-1 text-sm text-white/55">@if(!empty($report['view_filters']['daily_conversion_type_breakdown_unavailable']))Google Ads no entregó el desglose diario por tipo de conversión en esta consulta. Actualiza los datos desde Google Ads para volver a solicitarlo.@else Las columnas se apilan por tipo de conversión; activa o desactiva cada serie desde la leyenda. Las etiquetas muestran el total diario y el cursor, el detalle de cada tipo. Se separa por moneda.@endif</p></div></div>
            @forelse($report['days'] as $currency=>$days)
                <div class="mt-4"><div class="mb-1 text-xs font-semibold text-white/70">{{ $currency }}</div><div wire:ignore wire:key="google-ads-conversion-chart-{{ $currency }}" data-google-ads-chart="conversions-cost" data-chart-key="{{ $currency }}" data-chart="{{ json_encode(['currency' => $currency, 'days' => $days, 'conversionSeries' => $report['conversion_series'][$currency] ?? [], 'conversionLabel' => !empty($report['view_filters']['daily_conversion_type_breakdown_unavailable']) ? 'Conversiones totales · sin desglose diario' : (empty($report['view_filters']['conversion_types']) ? 'Conversiones' : 'Conversiones seleccionadas')], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) }}" class="h-[340px] min-w-0 rounded-xl bg-black/10 sm:h-[390px]" role="img" aria-label="Conversiones y coste por conversión por día en {{ $currency }}"></div></div>
            @empty<div class="mt-5 text-sm text-white/50">No hay actividad diaria para el periodo.</div>@endforelse
        </section>

        <section class="rounded-2xl border border-white/10 bg-zinc-950/25 p-4 sm:p-5"><div class="flex items-start gap-3"><span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-violet-400/15 text-violet-200"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-5 w-5"><path stroke-linecap="round" stroke-linejoin="round" d="M4 19V5m0 14h17M8 15l3-4 3 2 5-7"/></svg></span><div><h2 class="text-xl font-bold">Inversión por día</h2><p class="mt-1 text-sm text-white/55">Línea diaria por moneda. Pasa el cursor por cada punto para consultar el valor exacto.</p></div></div>
            @foreach($report['days'] as $currency => $days)
                <div class="mt-4"><div class="mb-1 text-xs font-semibold text-white/70">{{ $currency }}</div><div wire:ignore wire:key="google-ads-spend-chart-{{ $currency }}" data-google-ads-chart="spend-line" data-chart-key="{{ $currency }}" data-chart="{{ json_encode(['currency' => $currency, 'days' => $days], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) }}" class="h-[300px] min-w-0 rounded-xl bg-black/10 sm:h-[340px]" role="img" aria-label="Inversión diaria en {{ $currency }}"></div></div>
            @endforeach
        </section>

        <section class="rounded-2xl border border-white/10 bg-zinc-950/25 p-4 sm:p-5"><div class="flex items-center gap-3"><span class="flex h-10 w-10 items-center justify-center rounded-xl bg-violet-400/15 text-violet-200"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-5 w-5"><path stroke-linecap="round" stroke-linejoin="round" d="M4 19V5m0 14h17M8 15l3-4 3 2 5-7"/></svg></span><h2 class="text-xl font-bold">Resumen total de campañas</h2></div><div class="mt-4 overflow-x-auto"><table data-sortable-table class="min-w-[900px] text-left text-sm"><thead class="bg-violet-600/80 text-xs text-white"><tr><x-sort-header :index="0" label="Campaña"/><x-sort-header :index="1" label="Conversiones" align="right"/><x-sort-header :index="2" label="Coste/conv." align="right"/><x-sort-header :index="3" label="Inversión" align="right"/><x-sort-header :index="4" label="Impresiones" align="right"/><x-sort-header :index="5" label="Clics" align="right"/><x-sort-header :index="6" label="CTR" align="right"/></tr></thead><tbody class="divide-y divide-white/5 text-white/75">
            @forelse($report['campaigns'] as $row)<tr><td class="px-3 py-2">{{ $row['name'] }}</td><td data-sort-value="{{ $row['conversions'] }}" class="px-3 py-2 text-right">{{ number_format($row['conversions'], 0, ',', '.') }}</td><td data-sort-value="{{ $row['cost_per_conversion'] }}" class="px-3 py-2 text-right">{{ $formatMoney($row['cost_per_conversion'], $row['currency']) }}</td><td data-sort-value="{{ $row['cost'] }}" class="px-3 py-2 text-right">{{ $formatMoney($row['cost'], $row['currency']) }}</td><td data-sort-value="{{ $row['impressions'] }}" class="px-3 py-2 text-right">{{ number_format($row['impressions'],0,',','.') }}</td><td data-sort-value="{{ $row['clicks'] }}" class="px-3 py-2 text-right">{{ number_format($row['clicks'],0,',','.') }}</td><td data-sort-value="{{ $row['ctr'] }}" class="px-3 py-2 text-right">{{ number_format($row['ctr'],2,',','.') }}%</td></tr>@empty<tr><td colspan="7" class="px-3 py-6 text-center text-white/50">Sin campañas para el periodo.</td></tr>@endforelse
            </tbody></table></div></section>

        <section class="rounded-2xl border border-white/10 bg-zinc-950/25 p-4 sm:p-5"><div class="flex items-center gap-3"><span class="flex h-10 w-10 items-center justify-center rounded-xl bg-amber-400/15 text-amber-200"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-5 w-5"><path stroke-linecap="round" stroke-linejoin="round" d="M4 7h16M4 12h16M4 17h16M8 4v16m8-16v16"/></svg></span><h2 class="text-xl font-bold">Resumen total de palabras clave</h2></div>@if(!empty($report['view_filters']['keyword_filter_unavailable']))<p class="mt-2 text-sm text-amber-100/80">Google Ads no permitió consultar las conversiones por tipo para alguna cuenta; el resto del informe sigue disponible.</p>@endif<div class="mt-4 overflow-x-auto"><table data-sortable-table class="min-w-[1050px] text-left text-sm"><thead class="bg-violet-600/80 text-xs text-white"><tr><x-sort-header :index="0" label="Campaña"/><x-sort-header :index="1" label="Palabra clave"/><x-sort-header :index="2" label="Conversiones" align="right"/><x-sort-header :index="3" label="Coste/conv." align="right"/><x-sort-header :index="4" label="Inversión" align="right"/><x-sort-header :index="5" label="Impresiones" align="right"/><x-sort-header :index="6" label="Clics" align="right"/><x-sort-header :index="7" label="CTR" align="right"/></tr></thead><tbody class="divide-y divide-white/5 text-white/75">
            @forelse($report['keywords'] as $row)<tr><td class="px-3 py-2">{{ $row['campaign'] }}</td><td class="max-w-64 truncate px-3 py-2" title="{{ $row['keyword'] }}">{{ $row['keyword'] }}</td><td data-sort-value="{{ $row['conversions'] }}" class="px-3 py-2 text-right">{{ number_format($row['conversions'],0,',','.') }}</td><td data-sort-value="{{ $row['cost_per_conversion'] }}" class="px-3 py-2 text-right">{{ $formatMoney($row['cost_per_conversion'],$row['currency']) }}</td><td data-sort-value="{{ $row['cost'] }}" class="px-3 py-2 text-right">{{ $formatMoney($row['cost'],$row['currency']) }}</td><td data-sort-value="{{ $row['impressions'] }}" class="px-3 py-2 text-right">{{ number_format($row['impressions'],0,',','.') }}</td><td data-sort-value="{{ $row['clicks'] }}" class="px-3 py-2 text-right">{{ number_format($row['clicks'],0,',','.') }}</td><td data-sort-value="{{ $row['ctr'] }}" class="px-3 py-2 text-right">{{ number_format($row['ctr'],2,',','.') }}%</td></tr>@empty<tr><td colspan="8" class="px-3 py-6 text-center text-white/50">Sin palabras clave reportadas en el periodo.</td></tr>@endforelse
            </tbody></table></div></section>

        <section class="grid gap-5 xl:grid-cols-2">
            <article class="rounded-2xl border border-white/10 bg-zinc-950/25 p-4 sm:p-5"><div class="flex items-center justify-between gap-3"><div><h2 class="text-xl font-bold">Ubicaciones</h2><p class="mt-1 text-sm text-white/55">Participación de conversiones por ubicación.</p></div><span class="rounded-full bg-fuchsia-300/10 px-3 py-1.5 text-xs text-fuchsia-100">Torta · porcentaje y volumen</span></div>
                @if($report['locations'])<div wire:ignore wire:key="google-ads-locations-chart" data-google-ads-chart="locations-pie" data-chart-key="locations" data-chart="{{ json_encode(['rows' => $report['locations']], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) }}" class="h-[340px] min-w-0 sm:h-[390px]" role="img" aria-label="Distribución de conversiones por ubicación"></div>@else<p class="mt-4 text-sm text-white/50">{{ !empty($report['view_filters']['location_filter_unavailable']) ? 'Google Ads no entregó el desglose por campaña o tipo de conversión para estas ubicaciones.' : 'No hay ubicaciones con datos en este periodo.' }}</p>@endif
            </article>
            <article class="rounded-2xl border border-white/10 bg-zinc-950/25 p-4 sm:p-5"><div class="flex items-center justify-between gap-3"><div><h2 class="text-xl font-bold">Tipo de conversión</h2><p class="mt-1 text-sm text-white/55">Desglose según los filtros seleccionados.</p></div><span class="rounded-full bg-violet-300/10 px-3 py-1.5 text-xs text-violet-100">Porcentaje y volumen</span></div><div class="mt-4 space-y-3">@forelse($report['conversion_types'] as $row)<div><div class="flex flex-wrap items-center justify-between gap-2 text-sm"><span class="min-w-0 break-words">{{ $row['name'] }}</span><span class="shrink-0 font-medium text-white/80">{{ number_format($row['percent'],1,',','.') }}% · {{ number_format($row['value'],0,',','.') }} <small class="text-white/50">{{ $row['currency'] }}</small></span></div><div class="mt-1 h-2 overflow-hidden rounded bg-white/10"><div class="h-full rounded bg-violet-400" style="width:{{ min(100,$row['percent']) }}%"></div></div></div>@empty<p class="text-sm text-white/50">No hay datos para el tipo seleccionado.</p>@endforelse</div></article>
        </section>
    @endif
</div>

