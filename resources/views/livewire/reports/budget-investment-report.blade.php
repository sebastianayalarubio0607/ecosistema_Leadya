<div class="mx-auto max-w-[1800px] space-y-6 p-4 sm:p-6" @if(in_array($reportState, ['queued','processing'], true)) wire:poll.3s="refreshStatus" @endif>
    <header class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-3xl font-bold text-white">Reportes</h1>
            <p class="mt-1 text-sm text-white/60">{{ $type === 'cliente' ? 'PRESUPUESTO E INVERSIÓN por cliente' : 'PRESUPUESTO E INVERSIÓN general' }}</p>
        </div>
        <a href="{{ route('reportes.index') }}" class="rounded-xl border border-white/15 px-4 py-2 text-sm text-white/80 hover:bg-white/10">← Volver a reportes</a>
    </header>

    @if($errorMessage)
        <div class="rounded-xl border border-rose-200/20 bg-rose-500/10 p-4 text-sm text-rose-100">{{ $errorMessage }}</div>
    @endif

    <section class="rounded-2xl border border-white/10 bg-zinc-950/25 p-5">
        <form wire:submit.prevent="search" class="space-y-5">
            <div>
                <h2 class="text-lg font-semibold text-white">Filtros del reporte</h2>
                <p class="mt-1 text-sm text-white/55">El gasto consulta exactamente el periodo; el presupuesto suma los meses completos tocados por el rango. Fecha límite: ayer.</p>
            </div>
            <div class="grid gap-4 md:grid-cols-2">
                <label class="text-sm text-white/70">Fecha desde
                    <input type="date" wire:model="dateFrom" max="{{ now('America/Bogota')->subDay()->toDateString() }}" class="mt-1 block w-full rounded-xl border-white/10 bg-slate-900/60 text-white">
                    @error('dateFrom')<span class="text-rose-200">{{ $message }}</span>@enderror
                </label>
                <label class="text-sm text-white/70">Fecha hasta
                    <input type="date" wire:model="dateTo" max="{{ now('America/Bogota')->subDay()->toDateString() }}" class="mt-1 block w-full rounded-xl border-white/10 bg-slate-900/60 text-white">
                    @error('dateTo')<span class="text-rose-200">{{ $message }}</span>@enderror
                </label>
            </div>
            <fieldset>
                <legend class="mb-2 text-sm text-white/70">Clientes (elige uno o varios)</legend>
                <div class="grid max-h-48 grid-cols-1 gap-2 overflow-y-auto rounded-xl border border-white/10 bg-slate-950/30 p-3 sm:grid-cols-2 xl:grid-cols-3">
                    @forelse($customers as $customer)
                        <label class="flex items-center gap-3 rounded-lg px-2 py-2 text-sm text-white/80 hover:bg-white/5">
                            <input type="checkbox" wire:model="customerIds" value="{{ $customer->id }}" class="rounded border-white/20 bg-slate-900 text-violet-500">
                            <span>{{ $customer->name }}</span>
                        </label>
                    @empty
                        <p class="text-white/50">No hay clientes asociados.</p>
                    @endforelse
                </div>
                @error('customerIds')<p class="mt-1 text-xs text-rose-200">{{ $message }}</p>@enderror
            </fieldset>
            <label class="flex items-start gap-3 text-sm text-white/75">
                <input type="checkbox" wire:model="convert" class="mt-0.5 rounded border-white/20 bg-slate-900 text-violet-500">
                <span>Convertir la inversión a la moneda configurada de cada cliente cuando difiera de la moneda de la plataforma.<small class="block text-white/45">Tasa diaria aproximada de Frankfurter; se mostrará la tasa, fecha y operación aplicada.</small></span>
            </label>
            <div class="flex flex-wrap gap-3">
                <button type="submit" wire:loading.attr="disabled" class="rounded-xl bg-violet-600 px-5 py-3 text-sm font-semibold text-white disabled:opacity-50">
                    <span wire:loading.remove wire:target="search">Consultar</span><span wire:loading wire:target="search">Enviando consulta…</span>
                </button>
                @error('customerIds.*')<span class="text-xs text-rose-200">{{ $message }}</span>@enderror
            </div>
        </form>
    </section>

    @if(in_array($reportState, ['queued','processing'], true))
        <section class="flex items-center gap-3 rounded-xl border border-amber-200/10 bg-amber-500/5 p-4 text-sm text-amber-100">
            <span class="h-3 w-3 animate-pulse rounded-full bg-amber-300"></span>
            {{ $reportState === 'queued' ? 'La consulta de Google Ads y Meta quedó en cola y empezará al procesarla el worker reportes.' : 'Consultando cuentas publicitarias; esta pantalla se actualizará al terminar.' }}
        </section>
    @elseif($reportState === 'expired')
        <section class="rounded-xl border border-amber-200/10 bg-amber-500/5 p-4 text-sm text-amber-100">Los resultados expiraron de la caché. Pulsa Consultar para volver a consultar las plataformas.</section>
    @elseif($reportState === 'stalled')
        <section class="rounded-xl border border-rose-200/10 bg-rose-500/5 p-4 text-sm text-rose-100">{{ $errorMessage ?: 'La cola no ha completado el job.' }}</section>
    @endif

    @if($report)
        <section class="flex flex-wrap items-center justify-between gap-4 rounded-2xl border border-white/10 bg-zinc-950/25 p-5">
            <div>
                <p class="text-xs font-semibold uppercase tracking-[0.2em] text-violet-200">LeadsQuality · Reporte de marketing</p>
                <h2 class="mt-2 text-2xl font-bold text-white">{{ $type === 'cliente' ? 'Presupuesto e inversión por cliente' : 'Presupuesto e inversión general' }}</h2>
                <p class="mt-1 text-sm text-white/60">{{ \Illuminate\Support\Carbon::parse($report['from'])->format('d/m/Y') }} al {{ \Illuminate\Support\Carbon::parse($report['to'])->format('d/m/Y') }} · Presupuestos por mes: {{ collect($report['months'])->map(fn($m)=>\Illuminate\Support\Carbon::parse($m)->format('m/Y'))->join(', ') }}</p>
            </div>
            @if($canDownload)<button wire:click="downloadPdf" wire:loading.attr="disabled" class="rounded-xl bg-violet-600 px-5 py-3 text-sm font-semibold text-white">Descargar PDF</button>@endif
        </section>

        @if($type === 'general')
            <section class="space-y-4 rounded-2xl border border-white/10 bg-zinc-950/25 p-5">
                <div><h3 class="text-xl font-bold text-white">Resumen general</h3><p class="mt-1 text-sm text-white/55">Participación de inversión por plataforma. Los valores y porcentajes se separan por moneda.</p></div>
                <div class="grid gap-4 xl:grid-cols-2">
                    @forelse($report['overview_by_currency'] as $summary)
                        <article class="grid gap-4 rounded-xl border border-white/10 bg-white/[.03] p-4 sm:grid-cols-[1fr_220px] sm:items-center">
                            <div>
                                <p class="text-xs font-semibold uppercase tracking-wider text-violet-200">Moneda {{ $summary['currency'] }}</p>
                                <div class="mt-3 grid grid-cols-2 gap-3">
                                    <div><p class="text-xs text-white/50">Presupuesto</p><p class="mt-1 text-lg font-bold text-white">{{ number_format($summary['budget'], 2, ',', '.') }}</p></div>
                                    <div><p class="text-xs text-white/50">Inversión</p><p class="mt-1 text-lg font-bold text-white">{{ number_format($summary['spend'], 2, ',', '.') }}</p></div>
                                </div>
                                <div class="mt-4 h-2 overflow-hidden rounded-full bg-white/10"><div class="h-full rounded-full bg-gradient-to-r from-violet-500 to-cyan-400" style="width: {{ min(100, max(0, $summary['execution_percent'] ?? 0)) }}%"></div></div>
                                <p class="mt-1 text-xs text-white/55">{{ $summary['execution_percent'] === null ? 'Sin presupuesto configurado' : number_format($summary['execution_percent'], 1, ',', '.') . '% del presupuesto ejecutado' }}</p>
                            </div>
                            @if($summary['spend'] > 0)
                                <div data-budget-overview-chart data-chart="{{ json_encode($summary['platforms'], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) }}" class="h-48 w-full"></div>
                            @else
                                <div class="flex h-40 items-center justify-center rounded-xl bg-white/[.02] text-center text-xs text-white/45">Sin inversión disponible para mostrar porcentajes.</div>
                            @endif
                        </article>
                    @empty
                        <p class="text-sm text-white/50">No hay valores para resumir.</p>
                    @endforelse
                </div>
            </section>

            <section class="space-y-4 rounded-2xl border border-white/10 bg-zinc-950/25 p-5">
                <div><h3 class="text-xl font-bold text-white">Comparación por plataforma</h3><p class="mt-1 text-sm text-white/55">Cada gráfica muestra inversión frente a presupuesto, participación en el total de su moneda y porcentaje ejecutado.</p></div>
                <div class="grid gap-4 xl:grid-cols-2">
                    @foreach($report['platform_currency_rows'] as $row)
                        <article class="rounded-xl border border-white/10 bg-white/[.03] p-4">
                            <div class="flex flex-wrap items-start justify-between gap-2"><div><h4 class="font-semibold text-white">{{ $row['name'] }}</h4><p class="text-xs text-white/50">{{ $row['currency'] }}</p></div><span class="rounded-lg bg-violet-500/15 px-2.5 py-1 text-xs font-semibold text-violet-100">{{ $row['execution_percent'] === null ? 'Sin presupuesto' : number_format($row['execution_percent'], 1, ',', '.') . '% ejecutado' }}</span></div>
                            <div data-budget-platform-chart data-chart="{{ json_encode($row, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) }}" class="mt-3 h-56 w-full"></div>
                            <div class="grid grid-cols-2 gap-3 border-t border-white/10 pt-3 text-sm"><div><p class="text-xs text-white/45">Presupuesto · {{ number_format($row['budget_share_percent'], 1, ',', '.') }}% de la moneda</p><p class="mt-1 font-semibold text-white">{{ number_format($row['budget'], 2, ',', '.') }} {{ $row['currency'] }}</p></div><div><p class="text-xs text-white/45">Inversión · {{ number_format($row['spend_share_percent'], 1, ',', '.') }}% de la moneda</p><p class="mt-1 font-semibold text-white">{{ number_format($row['spend'], 2, ',', '.') }} {{ $row['currency'] }}</p></div></div>
                        </article>
                    @endforeach
                </div>
            </section>

            @foreach(['meta' => 'Meta Ads', 'google' => 'Google Ads'] as $platform => $platformName)
                @php($platformAccounts = collect($report['accounts'])->where('platform', $platform))
                <section class="space-y-4 rounded-2xl border border-white/10 bg-zinc-950/25 p-5">
                    <div><h3 class="text-xl font-bold text-white">Inversión por campaña · {{ $platformName }}</h3><p class="mt-1 text-sm text-white/55">Detalle de las cuentas publicitarias asociadas a los clientes seleccionados.</p></div>
                    <div class="overflow-x-auto"><table data-sortable-table class="w-full min-w-[850px] text-left text-sm text-white/80">
                        <thead class="bg-violet-600 text-white"><tr><x-sort-header :index="0" label="Cuenta" class="p-3" /><x-sort-header :index="1" label="Campaña" class="p-3" /><x-sort-header :index="2" label="Presupuesto Ads" class="p-3" /><x-sort-header :index="3" label="Inversión" class="p-3" /><x-sort-header :index="4" label="Conversiones" class="p-3" /><x-sort-header :index="5" label="Moneda" class="p-3" /></tr></thead>
                        <tbody class="divide-y divide-white/10">
                            @forelse($platformAccounts as $account)
                                @forelse($account['campaigns'] as $campaign)
                                    <tr><td class="p-3">{{ $account['label'] }}</td><td class="p-3">{{ $campaign['name'] }}</td><td data-sort-value="{{ $campaign['budget'] ?? '' }}" class="p-3">{{ isset($campaign['budget']) ? number_format($campaign['budget'], 2, ',', '.') . ' · ' . ($campaign['budget_period'] ?? '') : '—' }}</td><td data-sort-value="{{ $campaign['spend'] }}" class="p-3 font-semibold">{{ number_format($campaign['spend'], 2, ',', '.') }}</td><td data-sort-value="{{ $campaign['conversions'] }}" class="p-3">{{ number_format($campaign['conversions'], 0, ',', '.') }}</td><td class="p-3">{{ $account['currency'] }}</td></tr>
                                @empty
                                    <tr data-sort-fixed><td class="p-3">{{ $account['label'] }}</td><td colspan="5" class="p-3 {{ !empty($account['error']) ? 'text-amber-200' : 'text-white/50' }}">{{ $account['error'] ?? 'Sin campañas con inversión en el periodo.' }}</td></tr>
                                @endforelse
                            @empty
                                <tr data-sort-fixed><td colspan="6" class="p-6 text-center text-white/50">No hay cuentas de {{ $platformName }} asociadas a los clientes seleccionados.</td></tr>
                            @endforelse
                        </tbody>
                    </table></div>
                </section>
            @endforeach
        @else
            @foreach($report['customers'] as $customer)
                <section class="space-y-5 rounded-2xl border border-white/10 bg-zinc-950/25 p-5">
                    <div class="flex flex-wrap items-end justify-between gap-3"><div><p class="text-xs font-semibold uppercase tracking-wider text-violet-200">Resumen del cliente</p><h3 class="mt-1 text-2xl font-bold text-white">{{ $customer['name'] }}</h3><p class="text-sm text-white/50">Moneda base {{ $customer['currency'] }}</p></div></div>
                    <div class="grid gap-4 xl:grid-cols-2">
                        @foreach($customer['overview_by_currency'] as $summary)
                            <article class="grid gap-4 rounded-xl border border-white/10 bg-white/[.03] p-4 sm:grid-cols-[1fr_210px] sm:items-center">
                                <div><p class="text-xs font-semibold uppercase tracking-wider text-violet-200">Vista general · {{ $summary['currency'] }}</p><div class="mt-3 grid grid-cols-2 gap-3"><div><p class="text-xs text-white/50">Presupuesto</p><p class="mt-1 font-bold text-white">{{ number_format($summary['budget'], 2, ',', '.') }}</p></div><div><p class="text-xs text-white/50">Inversión</p><p class="mt-1 font-bold text-white">{{ number_format($summary['spend'], 2, ',', '.') }}</p></div></div></div>
                                @if($summary['spend'] > 0)<div data-budget-overview-chart data-chart="{{ json_encode($summary['platforms'], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) }}" class="h-44 w-full"></div>@else<div class="flex h-36 items-center justify-center rounded-xl bg-white/[.02] text-center text-xs text-white/45">Sin inversión disponible para mostrar porcentajes.</div>@endif
                            </article>
                        @endforeach
                    </div>

                    <div><h4 class="text-lg font-semibold text-white">Presupuesto e inversión por plataforma</h4><p class="mt-1 text-sm text-white/50">Los porcentajes se calculan por moneda y no mezclan monedas distintas.</p></div>
                    <div class="grid gap-4 xl:grid-cols-2">
                        @foreach($customer['budgets'] as $budget)
                            <article class="rounded-xl border border-white/10 bg-white/[.03] p-4">
                                <div class="flex items-start justify-between gap-3"><div><h5 class="font-semibold text-white">{{ $budget['platform'] === 'meta' ? 'Meta Ads' : 'Google Ads' }}</h5><p class="text-xs text-white/50">{{ $budget['currency'] }}</p></div><span class="rounded-lg bg-cyan-500/10 px-2.5 py-1 text-xs text-cyan-100">{{ $budget['execution_percent'] === null ? 'Sin dato comparable' : number_format($budget['execution_percent'], 1, ',', '.') . '% ejecutado' }}</span></div>
                                <div data-budget-platform-chart data-chart="{{ json_encode(['name' => $budget['platform'] === 'meta' ? 'Meta Ads' : 'Google Ads', 'platform' => $budget['platform'], 'currency' => $budget['currency'], 'budget' => (float) $budget['amount'], 'spend' => (float) ($budget['spend'] ?? 0), 'budget_share_percent' => (float) $budget['budget_share_percent'], 'spend_share_percent' => (float) $budget['spend_share_percent'], 'execution_percent' => $budget['execution_percent']], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) }}" class="mt-2 h-52 w-full"></div>
                                <div class="grid grid-cols-2 gap-3 border-t border-white/10 pt-3 text-sm"><div><p class="text-xs text-white/45">Presupuesto · {{ number_format($budget['budget_share_percent'], 1, ',', '.') }}%</p><p class="font-semibold text-white">{{ number_format($budget['amount'], 2, ',', '.') }} {{ $budget['currency'] }}</p></div><div><p class="text-xs text-white/45">Inversión · {{ number_format($budget['spend_share_percent'], 1, ',', '.') }}%</p><p class="font-semibold text-white">{{ $budget['spend'] === null ? 'No comparable' : number_format($budget['spend'], 2, ',', '.') . ' ' . $budget['currency'] }}</p></div></div>
                            </article>
                        @endforeach
                    </div>

                    @foreach(['meta' => 'Meta Ads', 'google' => 'Google Ads'] as $platform => $platformName)
                        @php($platformAccounts = collect($customer['accounts'])->where('platform', $platform))
                        <div class="space-y-3"><h4 class="text-lg font-semibold text-white">Campañas · {{ $platformName }}</h4>
                            @forelse($platformAccounts as $account)
                                <div class="overflow-x-auto rounded-xl border border-white/10"><table data-sortable-table class="w-full min-w-[760px] text-left text-sm text-white/75"><thead class="bg-white/5"><tr><x-sort-header :index="0" :label="'Cuenta · '.$account['label'].' · '.$account['currency']" class="p-3" /><x-sort-header :index="1" label="Campaña" class="p-3" /><x-sort-header :index="2" label="Presupuesto Ads" class="p-3" /><x-sort-header :index="3" label="Inversión" class="p-3" /><x-sort-header :index="4" label="Conversiones" class="p-3" /></tr></thead><tbody>
                                    @forelse($account['campaigns'] as $campaign)<tr class="border-t border-white/10"><td class="p-3">{{ $account['label'] }}</td><td class="p-3">{{ $campaign['name'] }}</td><td data-sort-value="{{ $campaign['budget'] ?? '' }}" class="p-3">{{ isset($campaign['budget']) ? number_format($campaign['budget'], 2, ',', '.') . ' · ' . ($campaign['budget_period'] ?? '') : '—' }}</td><td data-sort-value="{{ $campaign['spend'] }}" class="p-3">{{ number_format($campaign['spend'], 2, ',', '.') }}</td><td data-sort-value="{{ $campaign['conversions'] }}" class="p-3">{{ number_format($campaign['conversions'], 0, ',', '.') }}</td></tr>
                                    @empty<tr data-sort-fixed><td colspan="5" class="p-3 {{ !empty($account['error']) ? 'text-amber-200' : 'text-white/50' }}">{{ $account['error'] ?? 'Sin campañas con inversión.' }}</td></tr>@endforelse
                                </tbody></table></div>
                            @empty<p class="rounded-xl border border-white/10 bg-white/[.02] p-4 text-sm text-white/45">No hay cuentas de {{ $platformName }} asociadas a este cliente.</p>
                            @endforelse
                        </div>
                    @endforeach
                    @if($customer['shared_accounts'])<aside class="rounded-xl border border-amber-300/20 bg-amber-500/10 p-4 text-sm text-amber-100"><strong>Cuentas compartidas</strong><p class="mt-1 text-amber-100/70">Se muestran por separado y no se atribuyen al total individual del cliente.</p>@foreach($customer['shared_accounts'] as $account)<p class="mt-2">{{ strtoupper($account['platform']) }} · {{ $account['label'] }} · {{ $account['currency'] }} {{ number_format($account['spend'], 2, ',', '.') }} @if(!empty($account['error'])) · {{ $account['error'] }} @endif</p>@endforeach</aside>@endif
                </section>
            @endforeach
        @endif

        @if($convert)<p class="rounded-xl border border-cyan-200/10 bg-cyan-500/5 p-4 text-xs text-white/60">Las conversiones de moneda usan tasas de referencia aproximadas de Frankfurter para {{ $report['to'] }}; cada cuenta muestra importe original, tasa, operación, fecha y moneda destino. No son tasas transaccionales.</p>@endif
    @endif
</div>
