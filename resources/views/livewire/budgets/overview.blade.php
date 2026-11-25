<div class="mx-auto max-w-[1800px] space-y-6 p-4 sm:p-6">
    <header class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="text-xs font-semibold uppercase tracking-[0.2em] text-violet-200">{{ $clientMode ? 'Vista del cliente' : 'Información global' }}</p>
            <h1 class="mt-1 text-3xl font-bold text-white">{{ $clientMode ? $selectedCustomer->name : 'Presupuestos' }}</h1>
            <p class="mt-1 text-sm text-white/60">{{ $clientMode ? 'Presupuestos, inversión y campañas de este cliente.' : 'Historial de presupuestos e inversión por mes y plataforma.' }}</p>
        </div>
        <a href="{{ route('presupuestos.index') }}" class="rounded-xl border border-white/15 px-4 py-2 text-sm text-white/80 hover:bg-white/10">← Volver a presupuestos</a>
    </header>

    @if($clientMode)
        <nav class="flex flex-wrap gap-2 border-b border-white/10 pb-3">
            <button wire:click="setClientTab('info')" class="rounded-xl px-4 py-2 text-sm font-semibold {{ $activeTab === 'info' ? 'bg-violet-600 text-white' : 'text-white/60 hover:bg-white/5 hover:text-white' }}">Información</button>
            <button wire:click="setClientTab('campaigns')" wire:loading.attr="disabled" class="rounded-xl px-4 py-2 text-sm font-semibold {{ $activeTab === 'campaigns' ? 'bg-violet-600 text-white' : 'text-white/60 hover:bg-white/5 hover:text-white' }}">Campañas activas</button>
            <button type="button" wire:click="setClientTab('distribution')" wire:loading.attr="disabled" aria-pressed="{{ $activeTab === 'distribution' ? 'true' : 'false' }}" class="rounded-xl px-4 py-2 text-sm font-semibold {{ $activeTab === 'distribution' ? 'bg-violet-600 text-white' : 'text-white/60 hover:bg-white/5 hover:text-white' }}">Control de presupuestos</button>
            <span wire:loading wire:target="setClientTab,refreshCampaigns" class="self-center text-xs text-amber-100">Cargando…</span>
        </nav>
    @endif

    @if($clientMode && $activeTab === 'distribution')
        <livewire:budgets.budget-distribution :customer-id="$selectedCustomer->id" />
    @endif

    @if($clientMode && $activeTab === 'plan')
        @include('livewire.budgets.monthly-plan')
    @endif

    @if(!$clientMode || $activeTab === 'info')
    <section class="rounded-2xl border border-white/10 bg-zinc-950/25 p-5">
        <form wire:submit.prevent="search" class="space-y-4">
            <div><h2 class="text-lg font-semibold text-white">Filtros</h2><p class="mt-1 text-sm text-white/50">La inversión se consulta hasta ayer. Los importes se comparan dentro de la misma moneda.</p></div>
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <label class="text-sm text-white/70">Desde el mes<input type="month" wire:model="dateFrom" max="{{ now()->format('Y-m') }}" class="mt-1 block w-full rounded-xl border-white/10 bg-slate-900/60 text-white">@error('dateFrom')<span class="text-rose-200">{{ $message }}</span>@enderror</label>
                <label class="text-sm text-white/70">Hasta el mes<input type="month" wire:model="dateTo" max="{{ now()->format('Y-m') }}" class="mt-1 block w-full rounded-xl border-white/10 bg-slate-900/60 text-white">@error('dateTo')<span class="text-rose-200">{{ $message }}</span>@enderror</label>
                @if(!$clientMode)<label class="text-sm text-white/70">Cliente<select wire:model="customerId" class="mt-1 block w-full rounded-xl border-white/10 bg-slate-900/60 text-white"><option value="">Todos mis clientes</option>@foreach($customers as $customer)<option value="{{ $customer->id }}">{{ $customer->name }}</option>@endforeach</select>@error('customerId')<span class="text-rose-200">{{ $message }}</span>@enderror</label>@endif
                <label class="text-sm text-white/70">Plataforma<select wire:model="platform" class="mt-1 block w-full rounded-xl border-white/10 bg-slate-900/60 text-white"><option value="">Todas las plataformas</option>@foreach($sources as $source)<option value="{{ $source->code }}">{{ $source->name }}</option>@endforeach</select>@error('platform')<span class="text-rose-200">{{ $message }}</span>@enderror</label>
            </div>
            <button type="submit" wire:loading.attr="disabled" class="rounded-xl bg-violet-600 px-5 py-2.5 text-sm font-semibold text-white disabled:opacity-50"><span wire:loading.remove wire:target="search">Aplicar filtros</span><span wire:loading wire:target="search">Consultando…</span></button>
        </form>
    </section>

    @endif

    @if(!$clientMode || $activeTab === 'info')
    @if(in_array($reportState, ['queued', 'processing'], true))
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-200/10 bg-amber-500/5 p-4 text-sm text-amber-100"><span>Consultando la inversión de las cuentas publicitarias para {{ $rangeLabel }}.</span><button wire:click="refreshStatus" wire:loading.attr="disabled" class="rounded-lg border border-amber-100/20 px-3 py-1.5 hover:bg-amber-100/10 disabled:opacity-50">Actualizar estado</button></div>
    @elseif($reportState === 'failed' || $reportState === 'stalled' || $reportState === 'expired')
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-rose-200/10 bg-rose-500/5 p-4 text-sm text-rose-100"><span>{{ $errorMessage ?? 'No se pudo completar la consulta de inversión. Verifica las credenciales y que el worker de reportes esté activo.' }}</span><button wire:click="retry" class="rounded-lg border border-rose-100/20 px-3 py-1.5 hover:bg-rose-100/10">Volver a consultar</button></div>
    @endif

    @if(in_array($reportState, ['ready', 'queued', 'processing', 'failed', 'stalled', 'expired'], true))
        @if($hasAccountErrors)<div class="rounded-xl border border-amber-200/10 bg-amber-500/5 p-4 text-sm text-amber-100">Algunas cuentas publicitarias no respondieron. Sus inversiones pueden faltar en la tabla y en las gráficas; revisa sus credenciales y permisos.</div>@endif
        @if($reportState === 'ready')
        <section class="space-y-4 rounded-2xl border border-white/10 bg-zinc-950/25 p-5">
            <div><h2 class="text-xl font-bold text-white">Comparación general por mes</h2><p class="mt-1 text-sm text-white/55">Suma presupuestos e inversión de todas las plataformas por moneda. Cada moneda tiene su propia gráfica.</p></div>
            @if($generalCharts !== [])
                <div class="grid gap-4 xl:grid-cols-2">
                    @foreach($generalCharts as $chart)
                        <article class="rounded-xl border border-white/10 bg-white/[.03] p-4"><h3 class="font-semibold text-white">{{ $chart['title'] }}</h3><div data-budget-history-chart @if($clientMode) data-whole-amounts @endif data-chart="{{ json_encode($chart, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) }}" class="mt-2 h-80 w-full"></div></article>
                    @endforeach
                </div>
            @else
                <p class="rounded-xl border border-dashed border-white/10 p-8 text-center text-sm text-white/50">No hay presupuestos ni inversión en el periodo seleccionado.</p>
            @endif
        </section>

        <section class="space-y-4 rounded-2xl border border-white/10 bg-zinc-950/25 p-5">
            <div><h2 class="text-xl font-bold text-white">Comparación mensual por plataforma</h2><p class="mt-1 text-sm text-white/55">Cada línea usa puntos mensuales y compara presupuesto con gasto en la misma moneda.</p></div>
            @if($platformCharts !== [])
                <div class="grid gap-4 xl:grid-cols-2">
                    @foreach($platformCharts as $chart)
                        <article class="rounded-xl border border-white/10 bg-white/[.03] p-4"><h3 class="font-semibold text-white">{{ $chart['title'] }}</h3><div data-budget-history-chart @if($clientMode) data-whole-amounts @endif data-chart="{{ json_encode($chart, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) }}" class="mt-2 h-80 w-full"></div></article>
                    @endforeach
                </div>
            @else
                <p class="rounded-xl border border-dashed border-white/10 p-8 text-center text-sm text-white/50">No hay datos por plataforma para mostrar en el periodo seleccionado.</p>
            @endif
        </section>
        @endif

        <section class="space-y-4 rounded-2xl border border-white/10 bg-zinc-950/25 p-5">
            <div><h2 class="text-xl font-bold text-white">Presupuestos e inversión por mes y plataforma</h2><p class="mt-1 text-sm text-white/55">Periodo {{ $rangeLabel }} · Las cuentas compartidas aparecen aparte y no se atribuyen a un solo cliente.@if(in_array($reportState, ['queued', 'processing'], true)) La inversión se agregará cuando termine la consulta.@elseif(in_array($reportState, ['failed', 'stalled', 'expired'], true)) La inversión no está disponible para esta consulta.@endif</p></div>
            <div class="overflow-x-auto rounded-xl border border-white/10"><table class="w-full min-w-[1040px] text-left text-sm text-white/80">
                <thead class="bg-violet-600 text-xs uppercase text-white/90"><tr><th class="p-3">Mes</th><th class="p-3">Cliente</th><th class="p-3">Plataforma</th><th class="p-3">Presupuesto</th><th class="p-3">Inversión gastada</th><th class="p-3">Vista individual</th></tr></thead>
                <tbody class="divide-y divide-white/10">
                    @forelse($tableRows as $row)
                        <tr>
                            <td class="p-3">{{ \Illuminate\Support\Carbon::createFromFormat('Y-m', $row['month'])->format('m/Y') }}</td>
                            <td class="p-3 font-medium text-white">{{ $row['customer'] }}</td>
                            <td class="p-3">{{ $sourceNames[$row['platform']] ?? ucfirst($row['platform']) }}</td>
                            <td class="p-3">{{ $row['budget'] === null ? '—' : $row['budget_currency'].' '.number_format($row['budget'], $clientMode ? 0 : 2, ',', '.') }}</td>
                            <td class="p-3">
                                @if(in_array($reportState, ['failed', 'stalled', 'expired'], true))<span class="text-rose-200">No disponible</span>
                                @else
                                    @forelse($row['spend'] as $currency => $amount)<div class="font-medium text-white">{{ $currency }} {{ number_format($amount, $clientMode ? 0 : 2, ',', '.') }}</div>@empty<span class="text-white/45">{{ in_array($reportState, ['queued', 'processing'], true) ? 'Consultando…' : '—' }}</span>@endforelse
                                    @foreach($row['shared'] as $currency => $amount)<div class="mt-1 text-xs text-amber-200">Compartida · {{ $currency }} {{ number_format($amount, $clientMode ? 0 : 2, ',', '.') }} · no atribuida</div>@endforeach
                                    @if($row['error'])<div class="mt-1 text-xs text-rose-200">No se pudo consultar esta cuenta</div>@endif
                                @endif
                            </td>
                            <td class="p-3"><a href="{{ route('presupuestos.cliente', ['customerId' => $row['customer_id']]) }}" class="inline-flex whitespace-nowrap rounded-lg border border-violet-300/20 bg-violet-500/10 px-3 py-1.5 text-violet-100 hover:bg-violet-500/20">Ver cliente</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="p-8 text-center text-white/50">No hay presupuestos ni cuentas con inversión para estos filtros.</td></tr>
                    @endforelse
                </tbody>
            </table></div>
            <div>{{ $tableRows->links() }}</div>
        </section>
    @endif
    @endif

    @if($clientMode && $activeTab === 'campaigns')
        <section class="space-y-5 rounded-2xl border border-white/10 bg-zinc-950/25 p-5">
            <div class="flex flex-wrap items-end justify-between gap-3"><div><h2 class="text-xl font-bold text-white">Campañas del cliente</h2><p class="mt-1 text-sm text-white/55">Las campañas activas aparecen automáticamente. También se muestran las inactivas que agregues a LeadsQuality.@if($campaignQueriedAt) Actualizado {{ \Illuminate\Support\Carbon::parse($campaignQueriedAt)->format('d/m/Y H:i') }}.@endif</p></div><div class="flex flex-wrap gap-2">@if($canEditCampaignBudgetMonth)<button wire:click="openAddCampaignModal" wire:loading.attr="disabled" class="rounded-xl bg-violet-600 px-4 py-2 text-sm font-semibold text-white hover:bg-violet-500 disabled:opacity-50">Agregar nueva campaña</button>@endif<button wire:click="refreshCampaigns" wire:loading.attr="disabled" class="rounded-xl border border-violet-300/20 bg-violet-500/10 px-4 py-2 text-sm font-semibold text-violet-100 hover:bg-violet-500/20 disabled:opacity-50"><span wire:loading.remove wire:target="refreshCampaigns">Actualizar campañas</span><span wire:loading wire:target="refreshCampaigns">Actualizando…</span></button></div></div>
            @foreach($campaignErrors as $campaignError)<div class="rounded-xl border border-amber-200/10 bg-amber-500/5 p-3 text-sm text-amber-100">{{ $campaignError }}</div>@endforeach
            @if($campaignActionMessage)<div class="rounded-xl border p-3 text-sm {{ $campaignActionError ? 'border-rose-200/10 bg-rose-500/5 text-rose-100' : 'border-emerald-200/10 bg-emerald-500/5 text-emerald-100' }}">{{ $campaignActionMessage }}</div>@endif
            <p class="rounded-xl border border-white/10 bg-white/[.03] p-3 text-xs text-white/60">El presupuesto de la plataforma es de solo lectura. El presupuesto diario de LeadsQuality es informativo, se guarda por mes y no modifica las plataformas.</p>
            <label class="block max-w-xs text-sm text-white/70">Mes del presupuesto de LeadsQuality<input type="month" wire:model.live="campaignBudgetMonth" class="mt-1 block w-full rounded-xl border-white/10 bg-slate-900/60 text-white">@error('campaignBudgetMonth')<span class="mt-1 block text-xs text-rose-200">{{ $message }}</span>@enderror</label>
            <div class="flex flex-wrap items-end gap-4"><label class="min-w-64 flex-1 text-sm text-white/70">Buscar campaña, cuenta o tipo<input type="search" wire:model.live.debounce.300ms="campaignSearch" placeholder="Escribe para filtrar…" class="mt-1 block w-full rounded-xl border-white/10 bg-slate-900/60 text-white"></label><label class="w-full text-sm text-white/70 sm:w-56">Estado<select wire:model.live="campaignStatus" class="mt-1 block w-full rounded-xl border-white/10 bg-slate-900/60 text-white"><option value="">Activas y agregadas</option><option value="active">Solo activas</option><option value="inactive">Solo agregadas inactivas</option></select></label></div>
            @forelse($campaignRowsByPlatform as $platformCode => $platformCampaigns)
                <section class="space-y-3 rounded-xl border border-white/10 bg-white/[.02] p-4">
                    <h3 class="text-lg font-semibold text-white">{{ $sourceNames[$platformCode] ?? $platformCampaigns->first()['platform_name'] }}</h3>
                    <div class="overflow-x-auto rounded-xl border border-white/10"><table class="w-full min-w-[1050px] text-left text-sm text-white/80">
                        <thead class="bg-violet-600 text-xs uppercase text-white/90"><tr><th class="p-3">Campaña</th><th class="p-3">Cuenta</th><th class="p-3">Estado</th><th class="p-3">Presupuesto configurado en plataforma</th><th class="p-3">LeadsQuality · {{ $campaignBudgetMonthLabel }}</th><th class="p-3">Acción</th></tr></thead>
                        <tbody class="divide-y divide-white/10">
                            @foreach($platformCampaigns as $campaign)
                                <tr wire:key="campaign-row-{{ $campaign['key'] }}-{{ $campaignBudgetMonth }}">
                                    <td class="p-3"><div class="font-medium text-white">{{ $campaign['name'] }}</div><div class="mt-1 text-xs text-white/45">{{ $campaign['type'] }}</div></td>
                                    <td class="p-3">{{ $campaign['account'] }}</td>
                                    <td class="p-3"><span class="rounded-full px-2.5 py-1 text-xs {{ $campaign['is_active'] ? 'bg-emerald-500/10 text-emerald-200' : 'bg-slate-500/20 text-slate-200' }}">{{ $campaign['is_active'] ? 'Activa' : (str_contains($campaign['status'], 'PAUSED') ? 'Pausada' : ucfirst(strtolower(str_replace('_', ' ', $campaign['status'])))) }}</span></td>
                                    <td class="p-3">{{ $campaign['budget'] === null ? '—' : $campaign['currency'].' '.number_format($campaign['budget'], 0, ',', '.').($campaign['budget_period'] ? ' · '.$campaign['budget_period'] : '') }}</td>
                                    @if($canEditCampaignBudgetMonth)
                                <td class="p-3"><div><label class="flex max-w-56 items-center overflow-hidden rounded-lg border border-white/10 bg-slate-900/70"><span class="border-r border-white/10 px-2.5 py-2 text-xs text-violet-200">{{ $campaign['leadsquality_currency'] ?? $campaign['currency'] }}</span><x-budgets.whole-number-input :model="'leadsQualityBudgetInputs.'.$campaign['key']" placeholder="Ej. 1.250.000" class="w-full border-0 bg-transparent px-2 py-2 text-white placeholder:text-white/30 focus:ring-0" aria-label="Presupuesto diario de LeadsQuality para {{ $campaign['name'] }}" /></label></div>@error('leadsQualityBudgetInputs.' . $campaign['key'])<span class="mt-1 block text-xs text-rose-200">{{ $message }}</span>@enderror</td>
                                        <td class="p-3"><div class="flex flex-wrap gap-2"><button wire:click="saveCampaignLeadsQualityBudget('{{ $campaign['key'] }}')" wire:loading.attr="disabled" class="rounded-lg bg-violet-600 px-3 py-2 text-xs font-semibold text-white hover:bg-violet-500 disabled:opacity-50">Guardar LeadsQuality</button>@if($campaign['has_leadsquality_history'])<button wire:click="showCampaignBudgetHistory({{ $campaign['campaign_history_budget_id'] }})" class="rounded-lg border border-white/10 px-3 py-2 text-xs text-white/75 hover:bg-white/10">Historial</button>@endif</div></td>
                                    @else
                                        <td class="p-3">{{ $campaign['leadsquality_budget'] === null ? '—' : ($campaign['leadsquality_currency'] ?? $campaign['currency']).' '.number_format($campaign['leadsquality_budget'], 0, ',', '.') }}</td>
                                        <td class="p-3">@if($campaign['has_leadsquality_history'])<button wire:click="showCampaignBudgetHistory({{ $campaign['campaign_history_budget_id'] }})" class="rounded-lg border border-white/10 px-3 py-2 text-xs text-white/75 hover:bg-white/10">Ver historial</button>@else<span class="text-xs text-white/45">Solo lectura</span>@endif</td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table></div>
                </section>
            @empty
                <p class="rounded-xl border border-dashed border-white/10 p-8 text-center text-sm text-white/50">No hay campañas activas ni campañas agregadas para estos filtros.</p>
            @endforelse
            <div>{{ $campaignRows->links() }}</div>
        </section>
    @endif

    @if($clientMode && $activeTab === 'control')
        <section class="space-y-5 rounded-2xl border border-white/10 bg-zinc-950/25 p-5">
            <div class="flex flex-wrap items-end justify-between gap-4">
                <div><h2 class="text-xl font-bold text-white">Control de presupuestos</h2><p class="mt-1 max-w-3xl text-sm text-white/55">Despliega cada campaña para ver sus grupos y anuncios, con inversión, impresiones, clics y conversiones.</p></div>
                <div class="flex flex-wrap items-end gap-2"><label class="w-full text-sm text-white/70 sm:w-56">Mes de consulta<input type="month" wire:model.live="controlMonth" max="{{ now()->format('Y-m') }}" class="mt-1 block w-full rounded-xl border-white/10 bg-slate-900/60 text-white">@error('controlMonth')<span class="mt-1 block text-xs text-rose-200">{{ $message }}</span>@enderror</label><button wire:click="refreshCampaigns" wire:loading.attr="disabled" class="rounded-xl border border-violet-300/20 bg-violet-500/10 px-4 py-2.5 text-sm font-semibold text-violet-100 hover:bg-violet-500/20 disabled:opacity-50"><span wire:loading.remove wire:target="refreshCampaigns">Actualizar campañas</span><span wire:loading wire:target="refreshCampaigns">Actualizando…</span></button></div>
            </div>
            <div class="rounded-xl border border-sky-200/10 bg-sky-500/5 p-3 text-xs leading-relaxed text-sky-100/80">Asigna un porcentaje del presupuesto mensual de esta plataforma a cada campaña y configura su rango de fechas y días activos. La proyección usa el ritmo de gasto sincronizado; el presupuesto diario recomendado divide el saldo entre los días programados que faltan.</div>
            <div class="grid gap-3 md:grid-cols-3">
                <article class="rounded-xl border border-white/10 bg-white/[.03] p-4"><p class="text-xs text-white/45">Presupuesto mensual · {{ $controlMonthLabel }}</p><p class="mt-2 text-xl font-bold text-white">{{ $controlMonthlyBudget ? $controlMonthlyBudget->currency_code.' '.number_format((float) $controlMonthlyBudget->amount, 0, ',', '.') : 'Sin configurar' }}</p><p class="mt-1 text-xs text-white/40">{{ $controlPlatform === 'google' ? 'Google Ads' : 'Meta Ads' }} · presupuesto del cliente</p></article>
                <article class="rounded-xl border border-white/10 bg-white/[.03] p-4"><p class="text-xs text-white/45">Inversión gastada hasta ayer</p>
                    @if($controlSummary['spend_percent'] !== null)
                        <div class="mt-2 flex flex-wrap items-baseline justify-between gap-2"><p class="text-xl font-bold text-white">{{ $controlMonthlyBudget->currency_code }} {{ number_format($controlSummary['spend'], 0, ',', '.') }}</p><p class="text-sm font-semibold {{ $controlSummary['spend_percent'] > 100 ? 'text-rose-200' : 'text-emerald-200' }}">{{ number_format($controlSummary['spend_percent'], 0, ',', '.') }}%</p></div><p class="mt-1 text-[11px] text-white/40">del presupuesto mensual</p>
                    @elseif($controlSummary['spend_by_currency'] !== [])
                        @foreach($controlSummary['spend_by_currency'] as $currency => $amount)<p class="mt-2 text-lg font-bold text-white">{{ $currency }} {{ number_format($amount, 0, ',', '.') }}{{ $controlSummary['incomplete_campaigns'] ? ' · parcial' : '' }}</p>@endforeach
                        <p class="mt-1 text-xs text-amber-100/70">Porcentaje no disponible: falta presupuesto comparable o datos completos en la misma moneda.</p>
                    @else
                        <p class="mt-2 text-xl font-bold text-white">Sin datos</p><p class="mt-1 text-xs text-white/40">Aún no hay gasto diario sincronizado para esta plataforma.</p>
                    @endif
                </article>
                <article class="rounded-xl border border-white/10 bg-white/[.03] p-4"><p class="text-xs text-white/45">Proyección al cierre del mes</p>
                    @if($controlSummary['projected_percent'] !== null)
                        <div class="mt-2 flex flex-wrap items-baseline justify-between gap-2"><p class="text-xl font-bold text-white">{{ $controlMonthlyBudget->currency_code }} {{ number_format($controlSummary['projected_spend'], 0, ',', '.') }}</p><p class="text-sm font-semibold {{ $controlSummary['projected_percent'] > 100 ? 'text-rose-200' : 'text-violet-200' }}">{{ number_format($controlSummary['projected_percent'], 0, ',', '.') }}%</p></div><p class="mt-1 text-[11px] text-white/40">del presupuesto mensual</p>
                    @elseif($controlSummary['projected_by_currency'] !== [])
                        @foreach($controlSummary['projected_by_currency'] as $currency => $amount)<p class="mt-2 text-lg font-bold text-white">{{ $currency }} {{ number_format($amount, 0, ',', '.') }}</p>@endforeach
                        <p class="mt-1 text-xs text-amber-100/70">Porcentaje no disponible: configura el presupuesto mensual en la moneda de la cuenta.</p>
                    @else
                        <p class="mt-2 text-xl font-bold text-white">Sin proyección</p><p class="mt-1 text-xs text-white/40">Se necesitan días con gasto o un presupuesto diario de plataforma.</p>
                    @endif
                </article>
            </div>
            @if($controlCampaignData === [])
                <p class="rounded-xl border border-dashed border-white/10 p-8 text-center text-sm text-white/50">No hay campañas o datos sincronizados para {{ $controlMonthLabel }}.</p>
            @else
                <nav class="flex flex-wrap gap-2 border-b border-white/10 pb-3" aria-label="Plataforma publicitaria">
                    <button wire:click="setControlPlatform('google')" class="rounded-xl px-4 py-2 text-sm font-semibold {{ $controlPlatform === 'google' ? 'bg-violet-600 text-white' : 'text-white/60 hover:bg-white/5 hover:text-white' }}">Google Ads <span class="ml-1 text-xs opacity-70">{{ $controlCampaignCounts['google'] ?? 0 }}</span></button>
                    <button wire:click="setControlPlatform('meta')" class="rounded-xl px-4 py-2 text-sm font-semibold {{ $controlPlatform === 'meta' ? 'bg-violet-600 text-white' : 'text-white/60 hover:bg-white/5 hover:text-white' }}">Meta Ads <span class="ml-1 text-xs opacity-70">{{ $controlCampaignCounts['meta'] ?? 0 }}</span></button>
                </nav>
                @if($visibleControlCampaigns->isEmpty())
                    <p class="rounded-xl border border-dashed border-white/10 p-8 text-center text-sm text-white/50">Este cliente no tiene campañas de {{ $controlPlatform === 'google' ? 'Google Ads' : 'Meta Ads' }} disponibles para mostrar.</p>
                @else
                <div class="space-y-3">
                    @foreach($visibleControlCampaigns as $campaign)
                        <details wire:key="budget-control-{{ $campaign['platform'] }}-{{ $campaign['account_id'] }}-{{ $campaign['id'] }}" class="group overflow-hidden rounded-xl border {{ $campaign['is_active'] ? 'border-emerald-200/70 border-l-4 bg-emerald-500/30' : ($campaign['is_paused'] ? 'border-rose-200/70 border-l-4 bg-rose-500/30' : ($campaign['is_inactive'] ? 'border-amber-200/80 border-l-4 bg-amber-400/30' : 'border-white/10 bg-white/[.025]')) }}">
                            <summary class="flex cursor-pointer list-none flex-wrap items-center justify-between gap-4 p-4 hover:bg-white/[.035] [&::-webkit-details-marker]:hidden">
                                <div class="flex min-w-64 flex-1 items-start gap-3">
                                    <span class="mt-0.5 text-white/45 transition-transform group-open:rotate-90">›</span>
                                    <div class="min-w-0"><div class="flex flex-wrap items-center gap-2"><h3 class="font-semibold text-white">{{ $campaign['name'] }}</h3><span class="rounded-full bg-white/10 px-2 py-0.5 text-[10px] uppercase tracking-wide text-white/75">{{ $campaign['platform_name'] }}</span><span class="rounded-full px-2.5 py-1 text-[10px] font-bold {{ $campaign['is_active'] ? 'bg-emerald-300 text-emerald-950 ring-1 ring-inset ring-emerald-100' : ($campaign['is_paused'] ? 'bg-rose-300 text-rose-950 ring-1 ring-inset ring-rose-100' : ($campaign['is_inactive'] ? 'bg-amber-200 text-amber-950 ring-1 ring-inset ring-amber-100' : 'bg-slate-500/30 text-slate-100')) }}">{{ ucfirst(strtolower(str_replace('_', ' ', $campaign['status']))) }}</span></div><p class="mt-1 truncate text-xs text-white/60">Cuenta {{ $campaign['account_name'] ?: $campaign['account_id'] }} · ID {{ $campaign['id'] }}</p></div>
                                </div>
                                <div class="grid w-full grid-cols-2 gap-3 text-xs sm:w-auto sm:grid-cols-4">
                                    <div><p class="text-white/40">Inversión · {{ $controlMonthLabel }}</p><p class="mt-1 font-semibold text-white">{{ $campaign['currency'] }} {{ number_format($campaign['spend'], 0, ',', '.') }}</p></div>
                                    <div><p class="text-white/40">Impresiones</p><p class="mt-1 font-semibold text-white">{{ number_format($campaign['impressions'], 0, ',', '.') }}</p></div>
                                    <div><p class="text-white/40">Clics</p><p class="mt-1 font-semibold text-white">{{ number_format($campaign['clicks'], 0, ',', '.') }}</p></div>
                                    <div><p class="text-white/40">Conversiones</p><p class="mt-1 font-semibold text-white">{{ number_format($campaign['conversions'], 0, ',', '.') }}</p></div>
                                </div>
                            </summary>
                            <div class="border-t border-white/10 p-4">
                                <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                                    <div class="rounded-lg border border-white/5 bg-black/10 p-3"><p class="text-xs text-white/45">Presupuesto diario en plataforma</p><p class="mt-1 font-semibold text-white">{{ $campaign['platform_budget'] === null ? 'Sin dato' : $campaign['currency'].' '.number_format($campaign['platform_budget'], 0, ',', '.').' · '.($campaign['budget_period'] ?? 'periodo no indicado') }}</p></div>
                                    <div class="rounded-lg border border-violet-200/10 bg-violet-500/[.07] p-3"><p class="text-xs text-white/55">Asignado · {{ number_format($campaign['allocation_percent'], 0, ',', '.') }}% del presupuesto mensual</p><p class="mt-1 font-semibold text-white">{{ $campaign['allocated_budget'] === null ? 'Configura presupuesto mensual de plataforma' : ($campaign['allocated_budget_currency'] ?? $campaign['currency']).' '.number_format($campaign['allocated_budget'], 0, ',', '.') }}</p><p class="mt-1 text-[11px] text-white/45">Gastado: {{ $campaign['allocated_budget'] === null ? '—' : number_format($campaign['spend'], 0, ',', '.') }}{{ $campaign['allocated_spend_percent'] === null ? '' : ' · '.number_format($campaign['allocated_spend_percent'], 0, ',', '.').'%' }} · saldo {{ $campaign['allocated_remaining'] === null ? '—' : number_format($campaign['allocated_remaining'], 0, ',', '.') }}</p></div>
                                    <div class="rounded-lg border border-white/5 bg-black/10 p-3"><p class="text-xs text-white/45">LeadsQuality · campaña · {{ $controlMonthLabel }}</p>
                                        @if($canEditControlSchedule)
                                            <div class="mt-2 flex flex-wrap gap-2"><x-budgets.whole-number-input :model="'leadsQualityBudgetInputs.'.$campaign['leadsquality_input_key']" class="min-w-0 flex-1 rounded-lg border-white/10 bg-slate-900/70 text-sm text-white" placeholder="0" /> <button wire:click="saveControlCampaignDailyBudget('{{ $campaign['key'] }}')" class="rounded-lg bg-violet-600 px-3 py-2 text-xs font-semibold text-white hover:bg-violet-500">Guardar</button></div>
                                            @error('leadsQualityBudgetInputs.' . $campaign['leadsquality_input_key'])<span class="mt-1 block text-xs text-rose-200">{{ $message }}</span>@enderror
                                        @else<p class="mt-1 font-semibold text-white">{{ $campaign['leadsquality_budget'] === null ? 'Sin configurar' : ($campaign['leadsquality_currency'] ?? $campaign['currency']).' '.number_format($campaign['leadsquality_budget'], 0, ',', '.') }}</p>@endif
                                        <p class="mt-1 text-[11px] text-white/45">Plan del mes: {{ $campaign['leadsquality_month_plan'] === null ? '—' : ($campaign['leadsquality_currency'] ?? $campaign['currency']).' '.number_format($campaign['leadsquality_month_plan'], 0, ',', '.').' · '.$campaign['scheduled_days_month'].' días' }}</p><p class="mt-1 text-[11px] text-white/45">Gasto diario real promedio: {{ $campaign['daily_spend_average'] === null ? 'Sin datos' : $campaign['currency'].' '.number_format($campaign['daily_spend_average'], 0, ',', '.') }}</p></div>
                                    <div class="rounded-lg border border-white/5 bg-black/10 p-3">
                                        <p class="text-xs text-white/45">Proyección de gasto de campaña</p>
                                        <p class="mt-1 font-semibold text-white">{{ $campaign['projected_spend'] === null ? 'Sin datos suficientes' : $campaign['currency'].' '.number_format($campaign['projected_spend'], 0, ',', '.') }}{{ $campaign['projected_percent_of_allocation'] === null ? '' : ' · '.number_format($campaign['projected_percent_of_allocation'], 0, ',', '.').'%' }}</p>
                                        <p class="mt-1 text-[11px] text-white/40">Gasto diario recomendado: {{ $campaign['recommended_daily_budget'] === null ? '—' : ($campaign['allocated_budget_currency'] ?? $campaign['currency']).' '.number_format($campaign['recommended_daily_budget'], 0, ',', '.') }}</p>
                                        <p class="mt-1 text-[11px] text-white/40">
                                            @if($campaign['projection_method'] === 'pace')
                                                {{ $campaign['scheduled_days_remaining'] }} días restantes · ritmo promedio en días programados
                                            @elseif($campaign['projection_method'] === 'daily_budget')
                                                {{ $campaign['scheduled_days_month'] }} días programados × presupuesto diario de plataforma
                                            @elseif($campaign['projection_method'] === 'actual')
                                                Mes cerrado · inversión real
                                            @endif
                                        </p>
                                    </div>
                                </div>
                                <details class="mb-4 rounded-lg border border-white/10 bg-black/10 p-3">
                                    <summary class="cursor-pointer text-sm font-medium text-white/80">Configurar presupuesto, fechas y días de operación · {{ $controlMonthLabel }}</summary>
                                    @include('livewire.budgets.campaign-plan-fields')
                                    <div class="mt-3 flex flex-wrap items-center justify-between gap-3"><p class="text-[11px] text-white/40">Se usan solo los días seleccionados dentro del rango; fechas vacías cubren el mes completo.</p>@if($canEditControlSchedule)<button wire:click="saveCampaignOperatingDays('{{ $campaign['key'] }}')" wire:loading.attr="disabled" class="rounded-lg bg-violet-600 px-3 py-2 text-xs font-semibold text-white hover:bg-violet-500 disabled:opacity-50">Guardar configuración</button>@else<p class="text-[11px] text-amber-100/70">No tienes permiso para modificar el calendario de este mes.</p>@endif</div>
                                    @error('operatingDaysInputs.' . $campaign['key'])<span class="mt-2 block text-xs text-rose-200">{{ $message }}</span>@enderror
                                </details>
                                <details class="mb-4 overflow-hidden rounded-lg border border-white/10 bg-black/10">
                                    <summary class="cursor-pointer px-3 py-3 text-sm font-medium text-white/80">Ver gasto diario de plataforma y presupuesto LeadsQuality</summary>
                                    <div class="max-h-80 overflow-auto"><table class="w-full min-w-[620px] text-left text-xs"><thead class="sticky top-0 bg-slate-900 text-white/50"><tr><th class="p-2">Día</th><th class="p-2">Operación</th><th class="p-2">Gasto plataforma</th><th class="p-2">Presupuesto diario LeadsQuality</th></tr></thead><tbody class="divide-y divide-white/5">
                                        @foreach($campaign['daily_rows'] as $dailyRow)
                                            <tr><td class="p-2 text-white/70">{{ \Illuminate\Support\Carbon::parse($dailyRow['date'])->locale('es')->isoFormat('ddd DD/MM') }}</td><td class="p-2">{{ $dailyRow['scheduled'] ? 'Programada' : 'No programada' }}</td><td class="p-2 text-white/80">{{ $dailyRow['platform_spend'] === null ? '—' : $campaign['currency'].' '.number_format($dailyRow['platform_spend'], 0, ',', '.') }}</td><td class="p-2 text-white/60">{{ $dailyRow['leadsquality_plan'] === null ? '—' : ($campaign['leadsquality_currency'] ?? $campaign['currency']).' '.number_format($dailyRow['leadsquality_plan'], 0, ',', '.') }}</td></tr>
                                        @endforeach
                                    </tbody></table></div>
                                </details>
                                @forelse($campaign['groups'] as $group)
                                    <details class="mb-2 overflow-hidden rounded-lg border border-white/10 bg-white/[.02]">
                                        <summary class="flex cursor-pointer list-none flex-wrap items-center justify-between gap-3 px-3 py-3 hover:bg-white/[.03] [&::-webkit-details-marker]:hidden">
                                            <div class="flex min-w-56 items-center gap-2"><span class="text-violet-200">›</span><div><p class="text-sm font-medium text-white">{{ $group['name'] }}</p><p class="text-[11px] text-white/40">{{ $campaign['group_label'] }} · {{ $group['status'] }}</p></div></div>
                                            <div class="grid w-full grid-cols-2 gap-2 text-xs sm:w-auto sm:grid-cols-4"><span class="text-white/65">{{ $campaign['currency'] }} {{ number_format($group['spend'], 0, ',', '.') }}</span><span class="text-white/50">{{ number_format($group['impressions'], 0, ',', '.') }} imp.</span><span class="text-white/50">{{ number_format($group['clicks'], 0, ',', '.') }} clics</span><span class="text-white/50">{{ number_format($group['conversions'], 0, ',', '.') }} conv.</span></div>
                                        </summary>
                                        <div class="border-t border-white/5 px-3 py-2">
                                            <div class="mb-3 grid gap-3 rounded-lg border border-violet-200/10 bg-violet-500/[.05] p-3 sm:grid-cols-[minmax(180px,1fr)_repeat(3,minmax(120px,auto))] sm:items-center">
                                                <div><p class="text-[11px] uppercase tracking-wide text-violet-100/60">Presupuesto diario LeadsQuality · grupo</p><p class="mt-1 text-xs text-white/65">Real diario promedio: {{ $group['daily_spend_average'] === null ? 'Sin datos' : $campaign['currency'].' '.number_format($group['daily_spend_average'], 0, ',', '.') }}</p></div>
                                                @if($canEditControlSchedule)
                                                    <label class="text-xs text-white/60">Monto diario<x-budgets.whole-number-input :model="'entityLeadsQualityBudgetInputs.'.$group['budget_input_key']" class="mt-1 block w-full rounded-lg border-white/10 bg-slate-900/70 text-white" placeholder="0" />@error('entityLeadsQualityBudgetInputs.' . $group['budget_input_key'])<span class="text-rose-200">{{ $message }}</span>@enderror</label>
                                                    <button wire:click="saveEntityLeadsQualityDailyBudget('{{ $campaign['key'] }}', 'group', '{{ $group['id'] }}')" class="rounded-lg bg-violet-600 px-3 py-2 text-xs font-semibold text-white hover:bg-violet-500">Guardar</button>
                                                @else
                                                    <p class="text-xs text-white/70">{{ $group['leadsquality_budget'] === null ? 'Sin configurar' : ($group['leadsquality_currency'] ?? $campaign['currency']).' '.number_format($group['leadsquality_budget'], 0, ',', '.') }}</p>
                                                @endif
                                                <p class="text-xs text-white/65">Plan mes: {{ $group['leadsquality_month_plan'] === null ? '—' : number_format($group['leadsquality_month_plan'], 0, ',', '.') }} · gastado {{ number_format($group['spend'], 0, ',', '.') }}{{ $group['leadsquality_spend_percent'] === null ? '' : ' · '.number_format($group['leadsquality_spend_percent'], 0, ',', '.').'%' }}</p>
                                            </div>
                                            @forelse($group['ads'] as $ad)
                                                <div class="grid gap-1 border-b border-white/5 py-2 last:border-0 sm:grid-cols-[minmax(0,1.5fr)_repeat(4,minmax(80px,1fr))] sm:items-center sm:gap-3">
                                                    <div class="pl-5"><p class="text-sm text-white/80">{{ $ad['name'] }}</p><p class="text-[10px] text-white/35">Anuncio · {{ $ad['status'] }} · {{ $ad['id'] }}</p></div>
                                                    <span class="text-xs text-white/60">{{ $campaign['currency'] }} {{ number_format($ad['spend'], 0, ',', '.') }}</span><span class="text-xs text-white/45">{{ number_format($ad['impressions'], 0, ',', '.') }} impresiones</span><span class="text-xs text-white/45">{{ number_format($ad['clicks'], 0, ',', '.') }} clics</span><span class="text-xs text-white/45">{{ number_format($ad['conversions'], 0, ',', '.') }} conv.</span>
                                                </div>
                                                <div class="mb-2 ml-5 grid gap-2 rounded-lg border border-white/5 bg-black/10 p-2 sm:grid-cols-[minmax(150px,1fr)_minmax(150px,auto)_minmax(140px,auto)_auto] sm:items-center">
                                                    <p class="text-[11px] text-white/55">LeadsQuality diario · real promedio {{ $ad['daily_spend_average'] === null ? '—' : $campaign['currency'].' '.number_format($ad['daily_spend_average'], 0, ',', '.') }}</p>
                                                    @if($canEditControlSchedule)
                                                        <label class="text-[11px] text-white/55">Presupuesto diario<x-budgets.whole-number-input :model="'entityLeadsQualityBudgetInputs.'.$ad['budget_input_key']" class="mt-1 block w-full rounded-lg border-white/10 bg-slate-900/70 text-white" placeholder="0" />@error('entityLeadsQualityBudgetInputs.' . $ad['budget_input_key'])<span class="text-rose-200">{{ $message }}</span>@enderror</label>
                                                        <button wire:click="saveEntityLeadsQualityDailyBudget('{{ $campaign['key'] }}', 'ad', '{{ $ad['id'] }}')" class="rounded-lg bg-violet-600 px-3 py-2 text-[11px] font-semibold text-white hover:bg-violet-500">Guardar</button>
                                                    @else
                                                        <p class="text-xs text-white/70">{{ $ad['leadsquality_budget'] === null ? 'Sin presupuesto diario' : ($ad['leadsquality_currency'] ?? $campaign['currency']).' '.number_format($ad['leadsquality_budget'], 0, ',', '.') }}</p>
                                                    @endif
                                                    <p class="text-[11px] text-white/55">Plan mes {{ $ad['leadsquality_month_plan'] === null ? '—' : number_format($ad['leadsquality_month_plan'], 0, ',', '.') }} · gastado {{ number_format($ad['spend'], 0, ',', '.') }}{{ $ad['leadsquality_spend_percent'] === null ? '' : ' · '.number_format($ad['leadsquality_spend_percent'], 0, ',', '.').'%' }}</p>
                                                </div>
                                            @empty
                                                <p class="py-3 pl-5 text-xs text-white/40">No hay anuncios sincronizados para este grupo.</p>
                                            @endforelse
                                        </div>
                                    </details>
                                @empty
                                    <p class="rounded-lg border border-dashed border-white/10 p-4 text-center text-xs text-white/40">No hay grupos sincronizados para esta campaña.</p>
                                @endforelse
                            </div>
                        </details>
                    @endforeach
                </div>
                @endif
            @endif
        </section>
    @endif

    @if($showAddCampaignModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 p-4">
            <section class="w-full max-w-2xl space-y-4 rounded-2xl border border-white/10 bg-slate-900 p-6 text-white">
                <div class="flex items-center justify-between"><div><h2 class="text-xl font-bold">Agregar nueva campaña</h2><p class="mt-1 text-sm text-white/55">Selecciona una campaña y define el presupuesto diario informativo de LeadsQuality para {{ $campaignBudgetMonthLabel }}.</p></div><button wire:click="closeAddCampaignModal" class="text-white/60 hover:text-white" aria-label="Cerrar">✕</button></div>
                <label class="block text-sm text-white/70">Buscar en todas las campañas<input type="search" wire:model.live.debounce.300ms="campaignPickerSearch" placeholder="Nombre, cuenta, plataforma o ID" class="mt-1 block w-full rounded-xl border-white/10 bg-slate-800 text-white"></label>
                <label class="block text-sm text-white/70">Campaña<select wire:model.live="selectedCampaignKey" size="8" class="mt-1 block w-full rounded-xl border-white/10 bg-slate-800 text-white"><option value="">Selecciona una campaña…</option>@forelse($allCampaignPickerRows as $campaign)<option value="{{ $campaign['key'] }}">{{ $campaign['platform_name'] }} · {{ $campaign['name'] }} · {{ $campaign['is_active'] ? 'Activa' : 'No activa' }} · {{ $campaign['account'] }}</option>@empty<option disabled>No hay campañas que coincidan con la búsqueda</option>@endforelse</select>@error('selectedCampaignKey')<span class="mt-1 block text-sm text-rose-200">{{ $message }}</span>@enderror</label>
                @if($selectedCampaign)
                    <div class="rounded-xl border border-white/10 bg-white/[.03] p-3 text-sm text-white/70">Seleccionada: <strong class="text-white">{{ $selectedCampaign['name'] }}</strong> · {{ $selectedCampaign['platform_name'] }} · Estado: {{ $selectedCampaign['status'] }}</div>
                    <div wire:key="new-campaign-budget-{{ $selectedCampaignKey }}"><label class="block text-sm text-white/70">Presupuesto diario LeadsQuality (informativo)<div class="mt-1 flex overflow-hidden rounded-xl border border-white/10 bg-slate-800"><span class="flex items-center border-r border-white/10 px-3 font-semibold text-violet-200">{{ $selectedCampaign['currency'] }}</span><x-budgets.whole-number-input model="newLeadsQualityBudget" placeholder="Ej. 1.250.000" class="w-full border-0 bg-transparent px-3 py-2 text-white placeholder:text-white/35 focus:ring-0" /></div>@error('newLeadsQualityBudget')<span class="mt-1 block text-sm text-rose-200">{{ $message }}</span>@enderror</label></div>
                @endif
                <div class="flex justify-end gap-3"><button wire:click="closeAddCampaignModal" class="rounded-xl border border-white/10 px-4 py-2">Cancelar</button><button wire:click="addCampaignToBudgetList" @disabled(!$selectedCampaign) class="rounded-xl bg-violet-600 px-5 py-2 font-semibold disabled:opacity-50">Agregar campaña</button></div>
            </section>
        </div>
    @endif

    @if($campaignHistoryBudgetId && $campaignHistoryCampaign)
        <div class="fixed inset-0 z-[60] flex items-center justify-center bg-black/70 p-4">
            <section class="w-full max-w-3xl space-y-4 rounded-2xl border border-white/10 bg-slate-900 p-6 text-white">
                <div class="flex items-center justify-between"><div><h2 class="text-xl font-bold">Historial del presupuesto LeadsQuality</h2><p class="mt-1 text-sm text-white/55">{{ $campaignHistoryCampaign['platform_name'] }} · {{ $campaignHistoryCampaign['name'] }}</p></div><button wire:click="closeCampaignBudgetHistory" class="text-white/60 hover:text-white" aria-label="Cerrar historial">✕</button></div>
                <div class="max-h-[65vh] space-y-3 overflow-y-auto">
                    @forelse($campaignHistoryRows as $monthBudget)
                        <article class="rounded-xl border border-white/10 bg-white/[.03] p-4">
                            <div class="flex flex-wrap items-center justify-between gap-2"><h3 class="font-semibold">{{ $monthBudget->budget_month->format('m/Y') }} · {{ $monthBudget->currency_code }} {{ number_format((float) $monthBudget->amount, 0, ',', '.') }}</h3><span class="text-xs text-white/50">Último cambio por {{ $monthBudget->updater?->name ?? 'Usuario eliminado' }}</span></div>
                            <div class="mt-3 overflow-x-auto"><table class="w-full min-w-[600px] text-left text-xs"><thead class="text-white/45"><tr><th class="py-2 pr-3">Fecha</th><th class="py-2 pr-3">Usuario</th><th class="py-2 pr-3">Valor anterior</th><th class="py-2 pr-3">Valor nuevo</th></tr></thead><tbody class="divide-y divide-white/5">
                                @foreach($monthBudget->histories as $history)
                                    <tr><td class="py-2 pr-3">{{ $history->created_at->format('d/m/Y H:i') }}</td><td class="py-2 pr-3">{{ $history->user?->name ?? 'Usuario eliminado' }}</td><td class="py-2 pr-3">{{ $history->old_amount === null ? '—' : $monthBudget->currency_code.' '.number_format((float) $history->old_amount, 0, ',', '.') }}</td><td class="py-2 pr-3 font-medium text-white">{{ $monthBudget->currency_code }} {{ number_format((float) $history->new_amount, 0, ',', '.') }}</td></tr>
                                @endforeach
                            </tbody></table></div>
                        </article>
                    @empty
                        <p class="rounded-xl border border-dashed border-white/10 p-6 text-center text-sm text-white/50">Todavía no hay presupuestos guardados para esta campaña.</p>
                    @endforelse
                </div>
                <div class="flex justify-end"><button wire:click="closeCampaignBudgetHistory" class="rounded-xl border border-white/10 px-4 py-2">Cerrar</button></div>
            </section>
        </div>
    @endif
</div>
