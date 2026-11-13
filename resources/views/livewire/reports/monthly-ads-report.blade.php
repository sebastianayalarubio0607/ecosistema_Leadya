<div class="mx-auto max-w-[1800px] space-y-5 p-3 text-white sm:p-5 lg:p-6" @if(in_array($reportState, ['queued','processing'], true)) wire:poll.4s="refreshStatus" @endif>
    <div class="flex flex-wrap items-center justify-between gap-3"><div><p class="text-xs font-semibold uppercase tracking-[.18em] text-violet-200">LeadsYa · Reporte de marketing</p><h1 class="mt-1 text-3xl font-bold">{{ $title }}</h1><p class="mt-1 text-sm text-white/55">{{ implode(', ', $customers) }} · {{ $year }}</p></div><a href="{{ route('reportes.index') }}" class="rounded-xl border border-white/10 bg-white/5 px-4 py-2 text-sm">← Volver a reportes</a></div>

    <form wire:submit="applyFilters" class="grid gap-4 rounded-2xl border border-white/10 bg-zinc-950/25 p-4 md:grid-cols-[180px_1fr_auto] md:items-end">
        <label class="text-sm text-white/75">Año
            <select wire:model="year" class="mt-1 block min-h-11 w-full rounded-xl border-white/10 bg-slate-900/70 text-white">
                @for($optionYear = now('America/Bogota')->year; $optionYear >= 2020; $optionYear--)<option value="{{ $optionYear }}">{{ $optionYear }}</option>@endfor
            </select>
        </label>
        <fieldset><legend class="mb-2 text-sm text-white/75">Clientes</legend><div class="flex max-h-24 flex-wrap gap-x-4 gap-y-2 overflow-auto">
            @foreach($customerOptions as $customer)<label class="inline-flex items-center gap-2 text-sm text-white/75"><input type="checkbox" wire:model="customerIds" value="{{ $customer['id'] }}" class="rounded border-white/20 bg-slate-900 text-violet-500">{{ $customer['name'] }}</label>@endforeach
        </div>@error('customerIds')<span class="text-xs text-rose-200">{{ $message }}</span>@enderror</fieldset>
        <button class="min-h-11 rounded-xl bg-violet-600 px-5 text-sm font-semibold hover:bg-violet-500" wire:loading.attr="disabled"><span wire:loading.remove wire:target="applyFilters">Consultar</span><span wire:loading wire:target="applyFilters">Consultando…</span></button>
    </form>

    @if($errors->has('report'))<div class="rounded-xl border border-rose-300/20 bg-rose-500/10 p-4 text-sm text-rose-100">{{ $errors->first('report') }}</div>@endif
    @if($reportState !== 'ready')
        <section class="rounded-2xl border border-white/10 bg-zinc-950/25 p-8 text-center text-white/70">
            @if(in_array($reportState, ['queued','processing'], true))<span class="inline-block h-2.5 w-2.5 animate-pulse rounded-full bg-amber-300"></span><p class="mt-3">Preparando el reporte anual desde {{ $platform === 'meta' ? 'Meta' : 'Google' }} Ads. Esta página se actualizará al finalizar.</p>
            @elseif($reportState === 'failed')<p>No fue posible preparar el reporte. Verifica credenciales, permisos y la cola <code>reportes</code>.</p>
            @elseif($reportState === 'stalled')<p>La cola no registró el proceso. Verifica que el worker de <code>reportes</code> esté activo.</p>
            @else<p>Los datos expiraron. Vuelve a consultar para generar un reporte actualizado.</p>@endif
        </section>
    @else
        @php
            $monthTotalConversions = collect($chartRows)->sum('conversions');
            $monthTotalSpend = collect($chartRows)->sum('spend');
            $rowsForKpis = collect($campaigns);
            $clicks = $rowsForKpis->sum('clicks'); $impressions = $rowsForKpis->sum('impressions');
            $ctr = $impressions > 0 ? $clicks / $impressions * 100 : 0;
            $maxConversions = max(1, (float) collect($chartRows)->max('conversions'));
            $maxSpend = max(1, (float) collect($chartRows)->max('spend'));
            $palette = ['#22c7bd','#8b5cf6','#f59e0b','#ec4899','#38bdf8','#a3e635','#f97316','#c084fc'];
            $money = fn($value, $currency) => $currency.' '.number_format((float)$value, 0, ',', '.');
        @endphp

        <section class="grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
            <article class="rounded-2xl border border-white/10 bg-zinc-950/25 p-4"><p class="text-xs uppercase text-white/50">{{ $platform === 'meta' ? 'Leads / conversiones' : 'Conversiones' }}</p><p class="mt-2 text-2xl font-bold">{{ number_format($monthTotalConversions, 0, ',', '.') }}</p></article>
            @if($platform === 'meta')<article class="rounded-2xl border border-white/10 bg-zinc-950/25 p-4"><p class="text-xs uppercase text-white/50">WhatsApp</p><p class="mt-2 text-2xl font-bold">{{ number_format(collect($chartRows)->sum(fn($row) => collect($row['types'])->filter(fn($v,$name) => str_contains(strtolower($name), 'whatsapp'))->sum()), 0, ',', '.') }}</p></article>@endif
            @foreach($currencies as $currency)@if($currencyFilter === 'all' || $currencyFilter === $currency)<article class="rounded-2xl border border-white/10 bg-zinc-950/25 p-4"><p class="text-xs uppercase text-white/50">Inversión · {{ $currency }}</p><p class="mt-2 text-2xl font-bold">{{ $money(collect($chartRows)->where('currency',$currency)->sum('spend'), $currency) }}</p></article>@endif @endforeach
            @foreach($currencies as $currency)@if($currencyFilter === 'all' || $currencyFilter === $currency)
                @php $currencyRows = collect($chartRows)->where('currency',$currency); $currencyConversions = $currencyRows->sum('conversions'); $currencySpend = $currencyRows->sum('spend'); @endphp
                <article class="rounded-2xl border border-white/10 bg-zinc-950/25 p-4"><p class="text-xs uppercase text-white/50">CPA promedio · {{ $currency }}</p><p class="mt-2 text-2xl font-bold">{{ $money($currencyConversions > 0 ? $currencySpend / $currencyConversions : 0, $currency) }}</p></article>
            @endif @endforeach
            @if($platform === 'google')<article class="rounded-2xl border border-white/10 bg-zinc-950/25 p-4"><p class="text-xs uppercase text-white/50">Tasa conversión</p><p class="mt-2 text-2xl font-bold">{{ number_format($clicks > 0 ? $monthTotalConversions / $clicks * 100 : 0, 2, ',', '.') }}%</p></article>@endif
            <article class="rounded-2xl border border-white/10 bg-zinc-950/25 p-4"><p class="text-xs uppercase text-white/50">CTR</p><p class="mt-2 text-2xl font-bold">{{ number_format($ctr, 2, ',', '.') }}%</p></article>
        </section>

        <section class="rounded-2xl border border-violet-300/15 bg-zinc-950/25 p-4 sm:p-5">
            <h2 class="text-xl font-bold">Filtros del informe</h2><p class="mt-1 text-sm text-white/50">Moneda, campaña y tipo de conversión afectan las gráficas y todas las tablas.</p>
            <div class="mt-4 grid gap-4 lg:grid-cols-3">
                <label class="text-sm text-white/75">Moneda<select wire:model.live="currencyFilter" class="mt-1 block min-h-11 w-full rounded-xl border-white/10 bg-slate-900/70 text-white"><option value="all">Todas</option>@foreach($currencies as $currency)<option value="{{ $currency }}">{{ $currency }}</option>@endforeach</select></label>
                <label class="text-sm text-white/75">Campaña<select wire:model.live="campaignFilter" class="mt-1 block min-h-11 w-full rounded-xl border-white/10 bg-slate-900/70 text-white"><option value="all">Todas las campañas</option>@foreach($campaignOptions as $campaign)<option value="{{ $campaign['id'] }}">{{ $campaign['name'] }} · {{ $campaign['currency'] }}</option>@endforeach</select></label>
                <fieldset><legend class="text-sm text-white/75">Tipo de conversión <button type="button" wire:click="$set('conversionTypeFilter', [])" class="ml-2 text-violet-200 underline">Todos</button></legend><div class="mt-2 flex max-h-24 flex-wrap gap-2 overflow-auto">@forelse($conversionOptions as $type)<label class="inline-flex items-center gap-2 rounded-lg bg-white/5 px-2 py-1 text-xs text-white/75"><input type="checkbox" wire:model.live="conversionTypeFilter" value="{{ $type }}" class="rounded border-white/20 bg-slate-900 text-violet-500">{{ $type }}</label>@empty<span class="text-xs text-white/40">Sin tipos disponibles</span>@endforelse</div></fieldset>
            </div>
        </section>

        <section class="grid gap-5 xl:grid-cols-2">
            <article class="rounded-2xl border border-white/10 bg-zinc-950/25 p-4 sm:p-5"><h2 class="text-xl font-bold">{{ $platform === 'meta' ? 'Leads por mes' : 'Conversiones por mes' }}</h2><div class="mt-5 space-y-4">
                @foreach($currencies as $currency)@if($currencyFilter === 'all' || $currencyFilter === $currency)
                    @php $groupRows = collect($chartRows)->where('currency',$currency); $maxByCurrency = max(1, (float)$groupRows->max(fn($row) => max($row['conversions'], $row['previous_conversions']))); @endphp
                    <div><p class="mb-2 text-xs font-semibold text-white/50">{{ $currency }}</p><div class="grid grid-cols-12 items-end gap-1 border-b border-white/20 pb-1" style="height:190px">
                        @foreach($groupRows as $row)<div class="flex h-full flex-col justify-end"><div class="flex h-[160px] items-end justify-center gap-0.5">
                            @if($platform === 'google')<div class="w-[35%] rounded-t bg-slate-500/70" style="height:{{ min(100, $row['previous_conversions'] / $maxByCurrency * 100) }}%" title="{{ $year-1 }}: {{ number_format($row['previous_conversions'],1,',','.') }}"></div>@endif
                            @php $typeTotal = array_sum($row['types']); @endphp
                            @if($platform === 'meta' && $typeTotal > 0)
                                <div class="flex w-[65%] flex-col justify-end overflow-hidden rounded-t" style="height:{{ min(100, $row['conversions'] / $maxByCurrency * 100) }}%" title="{{ number_format($row['conversions'],1,',','.') }}">
                                    @foreach($row['types'] as $typeIndex => $value)<div style="height:{{ $typeTotal > 0 ? min(100, $value / $typeTotal * 100) : 0 }}%;background:{{ $palette[array_search($typeIndex, array_keys($row['types'])) % count($palette)] }}" title="{{ $typeIndex }}: {{ number_format($value,1,',','.') }}"></div>@endforeach
                                </div>
                            @else<div class="w-[65%] rounded-t bg-teal-400" style="height:{{ min(100, $row['conversions'] / $maxByCurrency * 100) }}%" title="{{ $year }}: {{ number_format($row['conversions'],1,',','.') }}"></div>@endif
                        </div><span class="mt-1 text-center text-[10px] text-white/50">{{ $row['label'] }}</span></div>@endforeach
                    </div></div>
                @endif @endforeach
                @if(!$chartRows)<p class="text-sm text-white/50">No hay datos mensuales para esta selección.</p>@endif
                <div class="flex flex-wrap gap-4 text-xs text-white/60"><span><i class="mr-1 inline-block h-2.5 w-2.5 rounded-sm bg-teal-400"></i>{{ $year }}</span>@if($platform === 'google')<span><i class="mr-1 inline-block h-2.5 w-2.5 rounded-sm bg-slate-500/70"></i>{{ $year-1 }}</span>@else @foreach($conversionOptions as $index => $type)<span><i class="mr-1 inline-block h-2.5 w-2.5 rounded-sm" style="background:{{ $palette[$index % count($palette)] }}"></i>{{ $type }}</span>@endforeach @endif</div>
            </div></article>
            <article class="rounded-2xl border border-white/10 bg-zinc-950/25 p-4 sm:p-5"><h2 class="text-xl font-bold">Inversión por mes</h2><div class="mt-5 space-y-4">
                @foreach($currencies as $currency)@if($currencyFilter === 'all' || $currencyFilter === $currency)
                    @php $groupRows = collect($chartRows)->where('currency',$currency); $maxSpendCurrency = max(1, (float)$groupRows->max(fn($row) => max($row['spend'], $row['previous_spend']))); @endphp
                    <div><p class="mb-2 text-xs font-semibold text-white/50">{{ $currency }}</p><div class="grid grid-cols-12 items-end gap-1 border-b border-white/20 pb-1" style="height:190px">
                        @foreach($groupRows as $row)<div class="flex h-full flex-col justify-end"><div class="flex h-[160px] items-end justify-center gap-0.5">@if($platform === 'google')<div class="w-[35%] rounded-t bg-slate-500/70" style="height:{{ min(100, $row['previous_spend'] / $maxSpendCurrency * 100) }}%" title="{{ $year-1 }}: {{ $money($row['previous_spend'],$currency) }}"></div>@endif<div class="w-[65%] rounded-t bg-violet-400" style="height:{{ min(100, $row['spend'] / $maxSpendCurrency * 100) }}%" title="{{ $year }}: {{ $money($row['spend'],$currency) }}"></div></div><span class="mt-1 text-center text-[10px] text-white/50">{{ $row['label'] }}</span></div>@endforeach
                    </div></div>
                @endif @endforeach
                @if($platform === 'google')<div class="mt-3 flex gap-4 text-xs text-white/60"><span><i class="mr-1 inline-block h-2.5 w-2.5 rounded-sm bg-violet-400"></i>{{ $year }}</span><span><i class="mr-1 inline-block h-2.5 w-2.5 rounded-sm bg-slate-500/70"></i>{{ $year-1 }}</span></div>@endif
            </div></article>
        </section>

            <section class="rounded-2xl border border-white/10 bg-zinc-950/25 p-4 sm:p-5"><h2 class="text-xl font-bold">Campañas</h2><div class="mt-4 overflow-auto"><table class="min-w-[850px] text-left text-sm"><thead class="bg-violet-600/80 text-xs"><tr><th class="p-2">Campaña</th><th class="p-2 text-right">Conversiones</th>@if($platform === 'meta')<th class="p-2 text-right">WhatsApp</th>@endif<th class="p-2 text-right">Costo/conv.</th><th class="p-2 text-right">Inversión</th><th class="p-2 text-right">Impresiones</th><th class="p-2 text-right">Clics</th><th class="p-2 text-right">CTR</th></tr></thead><tbody class="divide-y divide-white/5 text-white/75">
            @forelse($campaigns as $row)@php $campaignWhatsapp = collect($row['action_totals'] ?? [])->filter(fn($v,$name) => str_contains(strtolower($name),'whatsapp'))->sum(); @endphp<tr><td class="p-2">{{ $row['name'] }}</td><td class="p-2 text-right">{{ number_format($row['conversions'],0,',','.') }}</td>@if($platform === 'meta')<td class="p-2 text-right">{{ number_format($campaignWhatsapp,0,',','.') }}</td>@endif<td class="p-2 text-right">{{ $money($row['cost_per_conversion'] ?? 0,$row['currency']) }}</td><td class="p-2 text-right">{{ $money($row['spend'] ?? $row['cost'] ?? 0,$row['currency']) }}</td><td class="p-2 text-right">{{ number_format($row['impressions'] ?? 0,0,',','.') }}</td><td class="p-2 text-right">{{ number_format($row['clicks'] ?? 0,0,',','.') }}</td><td class="p-2 text-right">{{ number_format($row['ctr'] ?? 0,2,',','.') }}%</td></tr>@empty<tr><td colspan="{{ $platform === 'meta' ? 8 : 7 }}" class="p-6 text-center text-white/45">No hay campañas que coincidan con los filtros.</td></tr>@endforelse
        </tbody></table></div></section>

        @if($platform === 'meta')
            @foreach([['rows'=>$adSets,'label'=>'Conjuntos de anuncios'],['rows'=>$ads,'label'=>'Anuncios']] as $table)
            <section class="rounded-2xl border border-white/10 bg-zinc-950/25 p-4 sm:p-5"><h2 class="text-xl font-bold">{{ $table['label'] }}</h2><div class="mt-4 overflow-auto"><table class="min-w-[800px] text-left text-sm"><thead class="bg-violet-600/80 text-xs"><tr><th class="p-2">Nombre</th><th class="p-2">Campaña</th><th class="p-2 text-right">Conversiones</th><th class="p-2 text-right">WhatsApp</th><th class="p-2 text-right">CPA</th><th class="p-2 text-right">Impresiones</th><th class="p-2 text-right">Clics</th><th class="p-2 text-right">Inversión</th></tr></thead><tbody class="divide-y divide-white/5 text-white/75">
                @forelse($table['rows'] as $row)@php $whatsapp = collect($row['action_totals'] ?? [])->filter(fn($v,$name) => str_contains(strtolower($name),'whatsapp'))->sum(); @endphp<tr><td class="p-2">{{ $row['name'] }}</td><td class="p-2">{{ $row['campaign'] }}</td><td class="p-2 text-right">{{ number_format($row['conversions'],0,',','.') }}</td><td class="p-2 text-right">{{ number_format($whatsapp,0,',','.') }}</td><td class="p-2 text-right">{{ $money($row['cost_per_conversion'] ?? 0,$row['currency']) }}</td><td class="p-2 text-right">{{ number_format($row['impressions'] ?? 0,0,',','.') }}</td><td class="p-2 text-right">{{ number_format($row['clicks'] ?? 0,0,',','.') }}</td><td class="p-2 text-right">{{ $money($row['spend'] ?? 0,$row['currency']) }}</td></tr>@empty<tr><td colspan="8" class="p-6 text-center text-white/45">No hay filas para esta selección.</td></tr>@endforelse
            </tbody></table></div></section>@endforeach
        @else
            <section class="rounded-2xl border border-white/10 bg-zinc-950/25 p-4 sm:p-5"><h2 class="text-xl font-bold">Palabras clave</h2><div class="mt-4 overflow-auto"><table class="min-w-[850px] text-left text-sm"><thead class="bg-violet-600/80 text-xs"><tr><th class="p-2">Campaña</th><th class="p-2">Palabra clave</th><th class="p-2 text-right">Conversiones</th><th class="p-2 text-right">Costo/conv.</th><th class="p-2 text-right">Inversión</th><th class="p-2 text-right">Impresiones</th><th class="p-2 text-right">Clics</th><th class="p-2 text-right">CTR</th></tr></thead><tbody class="divide-y divide-white/5 text-white/75">
                @forelse($keywords as $row)<tr><td class="p-2">{{ $row['campaign'] }}</td><td class="p-2">{{ $row['keyword'] }}</td><td class="p-2 text-right">{{ number_format($row['conversions'],0,',','.') }}</td><td class="p-2 text-right">{{ $money($row['cost_per_conversion'] ?? 0,$row['currency']) }}</td><td class="p-2 text-right">{{ $money($row['cost'] ?? 0,$row['currency']) }}</td><td class="p-2 text-right">{{ number_format($row['impressions'] ?? 0,0,',','.') }}</td><td class="p-2 text-right">{{ number_format($row['clicks'] ?? 0,0,',','.') }}</td><td class="p-2 text-right">{{ number_format($row['ctr'] ?? 0,2,',','.') }}%</td></tr>@empty<tr><td colspan="8" class="p-6 text-center text-white/45">No hay palabras clave para estos filtros.</td></tr>@endforelse
            </tbody></table></div></section>
        @endif
    @endif
</div>
