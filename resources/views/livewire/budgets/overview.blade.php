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
            <span wire:loading wire:target="setClientTab,refreshCampaigns" class="self-center text-xs text-amber-100">Consultando plataformas…</span>
        </nav>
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
                        <article class="rounded-xl border border-white/10 bg-white/[.03] p-4"><h3 class="font-semibold text-white">{{ $chart['title'] }}</h3><div data-budget-history-chart data-chart="{{ json_encode($chart, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) }}" class="mt-2 h-80 w-full"></div></article>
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
                        <article class="rounded-xl border border-white/10 bg-white/[.03] p-4"><h3 class="font-semibold text-white">{{ $chart['title'] }}</h3><div data-budget-history-chart data-chart="{{ json_encode($chart, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) }}" class="mt-2 h-80 w-full"></div></article>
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
                            <td class="p-3">{{ $row['budget'] === null ? '—' : $row['budget_currency'].' '.number_format($row['budget'], 2, ',', '.') }}</td>
                            <td class="p-3">
                                @if(in_array($reportState, ['failed', 'stalled', 'expired'], true))<span class="text-rose-200">No disponible</span>
                                @else
                                    @forelse($row['spend'] as $currency => $amount)<div class="font-medium text-white">{{ $currency }} {{ number_format($amount, 2, ',', '.') }}</div>@empty<span class="text-white/45">{{ in_array($reportState, ['queued', 'processing'], true) ? 'Consultando…' : '—' }}</span>@endforelse
                                    @foreach($row['shared'] as $currency => $amount)<div class="mt-1 text-xs text-amber-200">Compartida · {{ $currency }} {{ number_format($amount, 2, ',', '.') }} · no atribuida</div>@endforeach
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
                                    <td class="p-3">{{ $campaign['budget'] === null ? '—' : $campaign['currency'].' '.number_format($campaign['budget'], 2, ',', '.').($campaign['budget_period'] ? ' · '.$campaign['budget_period'] : '') }}</td>
                                    @if($canEditCampaignBudgetMonth)
                                <td class="p-3"><div x-data="{ display: '', formatCanonical(value) { const [integer, decimals] = String(value ?? '').split('.'); const grouped = (integer || '').replace(/\B(?=(\d{3})+(?!\d))/g, '.'); return decimals && decimals !== '00' ? `${grouped},${decimals.slice(0, 2)}` : grouped; }, formatDisplay(value) { const parts = String(value ?? '').replace(/[^\d,]/g, '').split(','); const integer = (parts.shift() || '').replace(/\B(?=(\d{3})+(?!\d))/g, '.'); const hasDecimal = String(value ?? '').includes(','); const decimals = parts.join('').slice(0, 2); return integer + (hasDecimal ? `,${decimals}` : ''); }, normalize(value) { return String(value ?? '').replace(/\./g, '').replace(',', '.'); } }" x-init="display = formatCanonical($wire.get('leadsQualityBudgetInputs.{{ $campaign['key'] }}'))"><label class="flex max-w-56 items-center overflow-hidden rounded-lg border border-white/10 bg-slate-900/70"><span class="border-r border-white/10 px-2.5 py-2 text-xs text-violet-200">{{ $campaign['leadsquality_currency'] ?? $campaign['currency'] }}</span><input type="text" inputmode="decimal" autocomplete="off" x-model="display" @input="display = formatDisplay($event.target.value); $wire.set('leadsQualityBudgetInputs.{{ $campaign['key'] }}', normalize(display), false)" placeholder="Ej. 1.250.000" class="w-full border-0 bg-transparent px-2 py-2 text-white placeholder:text-white/30 focus:ring-0" aria-label="Presupuesto diario de LeadsQuality para {{ $campaign['name'] }}"></label><p class="mt-1 text-[11px] text-white/40">Puntos para miles y millones; coma para decimales.</p></div>@error('leadsQualityBudgetInputs.' . $campaign['key'])<span class="mt-1 block text-xs text-rose-200">{{ $message }}</span>@enderror</td>
                                        <td class="p-3"><div class="flex flex-wrap gap-2"><button wire:click="saveCampaignLeadsQualityBudget('{{ $campaign['key'] }}')" wire:loading.attr="disabled" class="rounded-lg bg-violet-600 px-3 py-2 text-xs font-semibold text-white hover:bg-violet-500 disabled:opacity-50">Guardar LeadsQuality</button>@if($campaign['has_leadsquality_history'])<button wire:click="showCampaignBudgetHistory({{ $campaign['campaign_history_budget_id'] }})" class="rounded-lg border border-white/10 px-3 py-2 text-xs text-white/75 hover:bg-white/10">Historial</button>@endif</div></td>
                                    @else
                                        <td class="p-3">{{ $campaign['leadsquality_budget'] === null ? '—' : ($campaign['leadsquality_currency'] ?? $campaign['currency']).' '.number_format($campaign['leadsquality_budget'], 2, ',', '.') }}</td>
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

    @if($showAddCampaignModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 p-4">
            <section class="w-full max-w-2xl space-y-4 rounded-2xl border border-white/10 bg-slate-900 p-6 text-white">
                <div class="flex items-center justify-between"><div><h2 class="text-xl font-bold">Agregar nueva campaña</h2><p class="mt-1 text-sm text-white/55">Selecciona una campaña y define el presupuesto diario informativo de LeadsQuality para {{ $campaignBudgetMonthLabel }}.</p></div><button wire:click="closeAddCampaignModal" class="text-white/60 hover:text-white" aria-label="Cerrar">✕</button></div>
                <label class="block text-sm text-white/70">Buscar en todas las campañas<input type="search" wire:model.live.debounce.300ms="campaignPickerSearch" placeholder="Nombre, cuenta, plataforma o ID" class="mt-1 block w-full rounded-xl border-white/10 bg-slate-800 text-white"></label>
                <label class="block text-sm text-white/70">Campaña<select wire:model.live="selectedCampaignKey" size="8" class="mt-1 block w-full rounded-xl border-white/10 bg-slate-800 text-white"><option value="">Selecciona una campaña…</option>@forelse($allCampaignPickerRows as $campaign)<option value="{{ $campaign['key'] }}">{{ $campaign['platform_name'] }} · {{ $campaign['name'] }} · {{ $campaign['is_active'] ? 'Activa' : 'No activa' }} · {{ $campaign['account'] }}</option>@empty<option disabled>No hay campañas que coincidan con la búsqueda</option>@endforelse</select>@error('selectedCampaignKey')<span class="mt-1 block text-sm text-rose-200">{{ $message }}</span>@enderror</label>
                @if($selectedCampaign)
                    <div class="rounded-xl border border-white/10 bg-white/[.03] p-3 text-sm text-white/70">Seleccionada: <strong class="text-white">{{ $selectedCampaign['name'] }}</strong> · {{ $selectedCampaign['platform_name'] }} · Estado: {{ $selectedCampaign['status'] }}</div>
                    <div wire:key="new-campaign-budget-{{ $selectedCampaignKey }}" x-data="{ display: '', formatCanonical(value) { const [integer, decimals] = String(value ?? '').split('.'); const grouped = (integer || '').replace(/\B(?=(\d{3})+(?!\d))/g, '.'); return decimals && decimals !== '00' ? `${grouped},${decimals.slice(0, 2)}` : grouped; }, formatDisplay(value) { const parts = String(value ?? '').replace(/[^\d,]/g, '').split(','); const integer = (parts.shift() || '').replace(/\B(?=(\d{3})+(?!\d))/g, '.'); const hasDecimal = String(value ?? '').includes(','); const decimals = parts.join('').slice(0, 2); return integer + (hasDecimal ? `,${decimals}` : ''); }, normalize(value) { return String(value ?? '').replace(/\./g, '').replace(',', '.'); } }" x-init="display = formatCanonical($wire.newLeadsQualityBudget)"><label class="block text-sm text-white/70">Presupuesto diario LeadsQuality (informativo)<div class="mt-1 flex overflow-hidden rounded-xl border border-white/10 bg-slate-800"><span class="flex items-center border-r border-white/10 px-3 font-semibold text-violet-200">{{ $selectedCampaign['currency'] }}</span><input type="text" inputmode="decimal" autocomplete="off" x-model="display" @input="display = formatDisplay($event.target.value); $wire.set('newLeadsQualityBudget', normalize(display), false)" placeholder="Ej. 1.250.000" class="w-full border-0 bg-transparent px-3 py-2 text-white placeholder:text-white/35 focus:ring-0"></div><p class="mt-1 text-xs text-white/50">Puntos para miles y millones; coma para decimales.</p>@error('newLeadsQualityBudget')<span class="mt-1 block text-sm text-rose-200">{{ $message }}</span>@enderror</label></div>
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
                            <div class="flex flex-wrap items-center justify-between gap-2"><h3 class="font-semibold">{{ $monthBudget->budget_month->format('m/Y') }} · {{ $monthBudget->currency_code }} {{ number_format((float) $monthBudget->amount, 2, ',', '.') }}</h3><span class="text-xs text-white/50">Último cambio por {{ $monthBudget->updater?->name ?? 'Usuario eliminado' }}</span></div>
                            <div class="mt-3 overflow-x-auto"><table class="w-full min-w-[600px] text-left text-xs"><thead class="text-white/45"><tr><th class="py-2 pr-3">Fecha</th><th class="py-2 pr-3">Usuario</th><th class="py-2 pr-3">Valor anterior</th><th class="py-2 pr-3">Valor nuevo</th></tr></thead><tbody class="divide-y divide-white/5">
                                @foreach($monthBudget->histories as $history)
                                    <tr><td class="py-2 pr-3">{{ $history->created_at->format('d/m/Y H:i') }}</td><td class="py-2 pr-3">{{ $history->user?->name ?? 'Usuario eliminado' }}</td><td class="py-2 pr-3">{{ $history->old_amount === null ? '—' : $monthBudget->currency_code.' '.number_format((float) $history->old_amount, 2, ',', '.') }}</td><td class="py-2 pr-3 font-medium text-white">{{ $monthBudget->currency_code }} {{ number_format((float) $history->new_amount, 2, ',', '.') }}</td></tr>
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
