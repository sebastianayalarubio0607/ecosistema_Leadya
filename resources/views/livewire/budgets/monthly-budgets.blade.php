<div class="mx-auto max-w-[1800px] space-y-6 p-4 sm:p-6">
    <header class="flex flex-wrap items-end justify-between gap-4"><div><h1 class="text-3xl font-bold text-white">Presupuestos</h1><p class="mt-1 text-sm text-white/60">Configuración mensual por cliente y plataforma, con moneda del cliente e historial de cambios.</p></div>
        <div class="flex flex-wrap gap-3"><a href="{{ route('presupuestos.resumen') }}" class="rounded-xl border border-violet-300/25 bg-violet-500/10 px-5 py-3 text-sm font-semibold text-violet-100 hover:bg-violet-500/20">Información global</a>@if(auth()->user()?->hasPermission('leadsya.presupuestos.crear'))<button wire:click="newBudget" class="rounded-xl bg-violet-600 px-5 py-3 text-sm font-semibold text-white hover:bg-violet-500">Nuevo presupuesto</button>@endif</div></header>
    <section class="rounded-2xl border border-white/10 bg-zinc-950/25 p-5"><div class="grid gap-4 md:grid-cols-3">
        <label class="text-sm text-white/70">Mes<input type="month" wire:model.live="filterMonth" class="mt-1 block w-full rounded-xl border-white/10 bg-slate-900/60 text-white"></label>
        <label class="text-sm text-white/70">Plataforma<select wire:model.live="filterPlatform" class="mt-1 block w-full rounded-xl border-white/10 bg-slate-900/60 text-white"><option value="">Todas</option>@foreach($sources as $source)<option value="{{ $source->code }}">{{ $source->name }}</option>@endforeach</select></label>
        <label class="text-sm text-white/70">Cliente<select wire:model.live="filterCustomer" class="mt-1 block w-full rounded-xl border-white/10 bg-slate-900/60 text-white"><option value="">Todos mis clientes</option>@foreach($customers as $customer)<option value="{{ $customer->id }}">{{ $customer->name }}</option>@endforeach</select></label>
    </div></section>
    @if(in_array($investmentState, ['queued', 'processing'], true))
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-200/10 bg-amber-500/5 p-4 text-sm text-amber-100"><span>Consultando inversión de Meta Ads y Google Ads para {{ $investmentPeriodLabel }}.</span><button wire:click="refreshInvestmentStatus" wire:loading.attr="disabled" class="rounded-lg border border-amber-100/20 px-3 py-1.5 hover:bg-amber-100/10 disabled:opacity-50">Actualizar estado</button></div>
    @elseif($investmentState === 'ready')
        <div class="rounded-xl border border-white/10 bg-white/[.03] p-4 text-sm text-white/65">Inversión consultada para {{ $investmentPeriodLabel }}, en la moneda original de cada cuenta publicitaria. Las cuentas compartidas se muestran aparte y no se atribuyen a un cliente.</div>
    @elseif($investmentState === 'failed')
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-rose-200/10 bg-rose-500/5 p-4 text-sm text-rose-100"><span>No fue posible consultar la inversión de Ads. Revisa las credenciales y el worker de reportes.</span><button wire:click="retryInvestmentQuery" class="rounded-lg border border-rose-100/20 px-3 py-1.5 hover:bg-rose-100/10">Volver a consultar</button></div>
    @elseif($investmentState === 'stalled')
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-rose-200/10 bg-rose-500/5 p-4 text-sm text-rose-100"><span>La consulta de inversión lleva demasiado tiempo. Verifica el worker de reportes.</span><button wire:click="retryInvestmentQuery" class="rounded-lg border border-rose-100/20 px-3 py-1.5 hover:bg-rose-100/10">Reintentar</button></div>
    @elseif($investmentState === 'expired')
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-200/10 bg-amber-500/5 p-4 text-sm text-amber-100"><span>La consulta expiró antes de mostrar sus resultados.</span><button wire:click="retryInvestmentQuery" class="rounded-lg border border-amber-100/20 px-3 py-1.5 hover:bg-amber-100/10">Consultar de nuevo</button></div>
    @elseif($investmentState === 'no_spend_yet')
        <div class="rounded-xl border border-white/10 bg-white/[.03] p-4 text-sm text-white/60">El mes {{ $investmentPeriodLabel }} todavía no tiene días disponibles para consultar inversión.</div>
    @elseif($investmentState === 'month_required')
        <div class="rounded-xl border border-white/10 bg-white/[.03] p-4 text-sm text-white/60">Selecciona un mes para consultar su inversión.</div>
    @endif
    <section class="overflow-hidden rounded-2xl border border-white/10 bg-zinc-950/25">
        <div class="overflow-x-auto"><table class="w-full min-w-[1220px] text-left text-sm text-white/80"><thead class="bg-violet-600 text-xs uppercase text-white/90"><tr><th class="w-12 p-3"></th><th class="p-3">Cliente</th><th class="p-3">Plataformas con presupuesto</th><th class="p-3">Presupuesto total</th><th class="p-3">Inversión gastada total</th><th class="p-3">Plataformas e inversión</th><th class="p-3">Vista individual</th></tr></thead><tbody class="divide-y divide-white/10">
        @forelse($budgetCustomers as $customer)
            @php
                $customerBudgets = $budgetsByCustomer->get($customer->id, collect());
                $totalsByCurrency = $customerBudgets->groupBy('currency_code')->map(fn ($items) => (float) $items->sum('amount'));
                $customerInvestments = $investmentsByCustomer[$customer->id] ?? [];
                $customerInvestmentTotals = $investmentTotalsByCustomer[$customer->id] ?? [];
                $customerSharedInvestmentTotals = $sharedInvestmentTotalsByCustomer[$customer->id] ?? [];
                $spendOnlyPlatforms = array_values(array_diff(array_keys($customerInvestments), $customerBudgets->pluck('platform')->all()));
                $expanded = in_array($customer->id, $expandedCustomerIds, true);
            @endphp
            <tr class="hover:bg-white/[0.03]">
                <td class="p-3"><button wire:click="toggleCustomer({{ $customer->id }})" aria-expanded="{{ $expanded ? 'true' : 'false' }}" aria-label="{{ $expanded ? 'Contraer' : 'Desplegar' }} plataformas de {{ $customer->name }}" class="flex h-8 w-8 items-center justify-center rounded-lg border border-white/10 hover:bg-white/10"><span class="transition-transform {{ $expanded ? 'rotate-90' : '' }}">›</span></button></td>
                <td class="p-3 font-semibold text-white">{{ $customer->name }}</td>
                <td class="p-3">{{ $customerBudgets->unique('platform')->count() }} {{ $customerBudgets->unique('platform')->count() === 1 ? 'plataforma' : 'plataformas' }}</td>
                <td class="p-3 font-semibold text-white">@forelse($totalsByCurrency as $currency => $total)<div>{{ $currency }} {{ number_format($total, 2, ',', '.') }}</div>@empty<span class="text-white/45">{{ $customer->defaultCurrency?->code ?? '—' }} 0,00</span>@endforelse</td>
                <td class="p-3 font-semibold text-white">
                    @if($investmentState === 'ready')
                        @forelse($customerInvestmentTotals as $currency => $total)<div>{{ $currency }} {{ number_format($total, 2, ',', '.') }}</div>@empty
                            @if(collect($customerInvestments)->contains(fn ($item) => $item['error']))<span class="text-rose-200">No disponible</span>@elseif($customerInvestments !== [] && $customerSharedInvestmentTotals !== [])<span class="text-white/50">Sin gasto atribuible</span>@else<span class="text-white/45">Sin cuenta asociada</span>@endif
                        @endforelse
                        @foreach($customerSharedInvestmentTotals as $currency => $total)<div class="mt-1 text-xs font-normal text-amber-200">Compartida · {{ $currency }} {{ number_format($total, 2, ',', '.') }}</div>@endforeach
                    @elseif(in_array($investmentState, ['queued', 'processing'], true))<span class="text-amber-100/80">Consultando…</span>
                    @elseif(in_array($investmentState, ['failed', 'stalled', 'expired'], true))<span class="text-rose-200">No disponible</span>
                    @else<span class="text-white/45">—</span>@endif
                </td>
                <td class="p-3"><button wire:click="toggleCustomer({{ $customer->id }})" class="text-violet-200 hover:text-white">{{ $expanded ? 'Ocultar detalle' : 'Ver plataformas e inversión' }}</button></td>
                <td class="p-3"><a href="{{ route('presupuestos.cliente', ['customerId' => $customer->id]) }}" class="inline-flex whitespace-nowrap rounded-lg border border-violet-300/20 bg-violet-500/10 px-3 py-1.5 text-violet-100 hover:bg-violet-500/20">Ver cliente</a></td>
            </tr>
            @if($expanded)
                <tr class="bg-slate-950/40"><td colspan="7" class="p-4 sm:px-12">
                    @if($customerBudgets->isNotEmpty() || $customerInvestments !== [])
                        <div class="overflow-x-auto rounded-xl border border-white/10"><table class="w-full min-w-[760px] text-left text-sm"><thead class="bg-white/5 text-xs uppercase text-white/55"><tr><th class="p-3">Mes</th><th class="p-3">Plataforma</th><th class="p-3">Presupuesto</th><th class="p-3">Inversión gastada</th><th class="p-3">Modificado por</th><th class="p-3">Acciones</th></tr></thead><tbody class="divide-y divide-white/5">
                            @foreach($customerBudgets as $budget)
                                @php($platformInvestment = $investmentsByCustomer[$customer->id][$budget->platform] ?? null)
                                <tr>
                                    <td class="p-3">{{ $budget->budget_month->format('m/Y') }}</td>
                                    <td class="p-3">{{ $sources->firstWhere('code', $budget->platform)?->name ?? ucfirst($budget->platform) }}</td>
                                    <td class="p-3 font-medium text-white">{{ $budget->currency_code }} {{ number_format((float) $budget->amount, 2, ',', '.') }}</td>
                                    <td class="p-3">
                                        @if($investmentState === 'ready')
                                            @if($platformInvestment)
                                                @if($platformInvestment['error'])<span class="text-rose-200">No se pudo consultar</span>@endif
                                                @foreach($platformInvestment['spend_by_currency'] as $currency => $spend)<div class="font-medium text-white">{{ $currency }} {{ number_format($spend, 2, ',', '.') }}</div>@endforeach
                                                @foreach($platformInvestment['shared_by_currency'] as $currency => $spend)<div class="font-medium text-amber-200">{{ $currency }} {{ number_format($spend, 2, ',', '.') }} <span class="block text-xs font-normal text-white/50">Cuenta compartida · no atribuida</span></div>@endforeach
                                                @if(! $platformInvestment['error'] && $platformInvestment['spend_by_currency'] === [] && $platformInvestment['shared_by_currency'] === [])<span class="text-white/45">Sin inversión registrada</span>@endif
                                            @else<span class="text-white/45">Sin cuenta asociada</span>@endif
                                        @elseif(in_array($investmentState, ['queued', 'processing'], true))<span class="text-amber-100/80">Consultando…</span>
                                        @elseif(in_array($investmentState, ['failed', 'stalled', 'expired'], true))<span class="text-rose-200">No disponible</span>
                                        @else<span class="text-white/45">—</span>@endif
                                    </td>
                                    <td class="p-3">{{ $budget->updater?->name ?? '—' }}</td>
                                    <td class="flex gap-2 p-3"><button wire:click="showHistory({{ $budget->id }})" class="rounded-lg border border-white/10 px-3 py-1.5 hover:bg-white/10">Historial</button>@if(auth()->user()?->hasPermission('leadsya.presupuestos.editar'))<button wire:click="editBudget({{ $budget->id }})" class="rounded-lg bg-white/10 px-3 py-1.5 hover:bg-white/15">Editar</button>@endif</td>
                                </tr>
                            @endforeach
                            @foreach($spendOnlyPlatforms as $spendOnlyPlatform)
                                @php($platformInvestment = $customerInvestments[$spendOnlyPlatform])
                                <tr>
                                    <td class="p-3">{{ \Illuminate\Support\Carbon::createFromFormat('Y-m', $filterMonth)->format('m/Y') }}</td>
                                    <td class="p-3">{{ $sources->firstWhere('code', $spendOnlyPlatform)?->name ?? ucfirst($spendOnlyPlatform) }}</td>
                                    <td class="p-3 text-white/45">Sin presupuesto configurado</td>
                                    <td class="p-3">
                                        @if($platformInvestment['error'])<span class="text-rose-200">No se pudo consultar</span>@endif
                                        @foreach($platformInvestment['spend_by_currency'] as $currency => $spend)<div class="font-medium text-white">{{ $currency }} {{ number_format($spend, 2, ',', '.') }}</div>@endforeach
                                        @foreach($platformInvestment['shared_by_currency'] as $currency => $spend)<div class="font-medium text-amber-200">{{ $currency }} {{ number_format($spend, 2, ',', '.') }} <span class="block text-xs font-normal text-white/50">Cuenta compartida · no atribuida</span></div>@endforeach
                                        @if(! $platformInvestment['error'] && $platformInvestment['spend_by_currency'] === [] && $platformInvestment['shared_by_currency'] === [])<span class="text-white/45">Sin inversión registrada</span>@endif
                                    </td>
                                    <td class="p-3">—</td><td class="p-3">—</td>
                                </tr>
                            @endforeach
                        </tbody></table></div>
                    @else
                        <p class="rounded-xl border border-dashed border-white/10 p-5 text-center text-white/50">Este cliente no tiene presupuestos para los filtros seleccionados.</p>
                    @endif
                </td></tr>
            @endif
        @empty<tr><td colspan="7" class="p-8 text-center text-white/50">No hay clientes disponibles.</td></tr>@endforelse
        </tbody></table></div><div class="p-4">{{ $budgetCustomers->links() }}</div>
    </section>
    @if($showForm)<div class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 p-4"><section class="w-full max-w-xl rounded-2xl border border-white/10 bg-slate-900 p-6 text-white"><div class="mb-5 flex items-center justify-between"><h2 class="text-xl font-bold">{{ $editingId ? 'Editar presupuesto' : 'Nuevo presupuesto' }}</h2><button wire:click="$set('showForm', false)" class="text-white/60">✕</button></div><form wire:submit.prevent="save" class="space-y-4">
        <label class="block text-sm text-white/70">Cliente<select wire:model.live="customerId" @disabled($editingId) class="mt-1 block w-full rounded-xl border-white/10 bg-slate-800 text-white"><option value="">Selecciona</option>@foreach($customers as $customer)<option value="{{ $customer->id }}">{{ $customer->name }} — {{ $customer->defaultCurrency?->code ?? 'sin moneda' }}</option>@endforeach</select>@error('customerId')<span class="text-rose-200">{{ $message }}</span>@enderror</label>
        <div class="grid gap-4 sm:grid-cols-2"><label class="text-sm text-white/70">Plataforma<select wire:model="platform" @disabled($editingId) class="mt-1 block w-full rounded-xl border-white/10 bg-slate-800 text-white">@foreach($sources as $source)<option value="{{ $source->code }}">{{ $source->name }}</option>@endforeach</select>@error('platform')<span class="text-rose-200">{{ $message }}</span>@enderror</label><label class="text-sm text-white/70">Mes<input type="month" wire:model="month" @disabled($editingId) class="mt-1 block w-full rounded-xl border-white/10 bg-slate-800 text-white">@error('month')<span class="text-rose-200">{{ $message }}</span>@enderror</label></div>
        @php($selectedCurrency = $customers->firstWhere('id', (int) $customerId)?->defaultCurrency?->code)
        <div x-data="{
            display: '',
            formatCanonical(value) {
                const [integer, decimals] = String(value ?? '').split('.');
                const grouped = (integer || '').replace(/\B(?=(\d{3})+(?!\d))/g, '.');
                return decimals && decimals !== '00' ? `${grouped},${decimals.slice(0, 2)}` : grouped;
            },
            formatDisplay(value) {
                const parts = String(value ?? '').replace(/[^\d,]/g, '').split(',');
                const integer = (parts.shift() || '').replace(/\B(?=(\d{3})+(?!\d))/g, '.');
                const hasDecimal = String(value ?? '').includes(',');
                const decimals = parts.join('').slice(0, 2);
                return integer + (hasDecimal ? `,${decimals}` : '');
            },
            normalize(value) {
                return String(value ?? '').replace(/\./g, '').replace(',', '.');
            }
        }" x-init="display = formatCanonical($wire.amount)">
            <label for="budget-amount" class="block text-sm font-medium text-white/80">Monto del presupuesto (dinero)</label>
            <div class="mt-1 flex overflow-hidden rounded-xl border border-white/10 bg-slate-800 focus-within:border-violet-400">
                <span class="flex min-w-16 items-center justify-center border-r border-white/10 bg-white/5 px-3 font-semibold text-violet-200">{{ $selectedCurrency ?? '—' }}</span>
                <input id="budget-amount" type="text" inputmode="decimal" autocomplete="off" x-model="display" @input="display = formatDisplay(display); $wire.set('amount', normalize(display))" placeholder="Ej. 1.250.000" class="w-full border-0 bg-transparent text-white placeholder:text-white/35 focus:ring-0">
            </div>
            <p class="mt-1.5 text-xs text-white/55">Moneda: {{ $selectedCurrency ?? 'selecciona un cliente con moneda configurada' }}. Es dinero. Usa puntos para miles y millones (1.250.000) y coma para decimales (1.250.000,50).</p>
            @error('amount')<span class="mt-1 block text-sm text-rose-200">{{ $message }}</span>@enderror
        </div>
        <div class="flex justify-end gap-3"><button type="button" wire:click="$set('showForm', false)" class="rounded-xl border border-white/10 px-4 py-2">Cancelar</button><button class="rounded-xl bg-violet-600 px-5 py-2 font-semibold">Guardar</button></div></form></section></div>@endif
    @if($historyBudgetId)<div class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 p-4"><section class="w-full max-w-2xl rounded-2xl border border-white/10 bg-slate-900 p-6 text-white"><div class="flex justify-between"><h2 class="text-xl font-bold">Historial del presupuesto</h2><button wire:click="closeHistory">✕</button></div><div class="mt-4 max-h-[65vh] space-y-3 overflow-y-auto">@forelse($history as $entry)<article class="rounded-xl bg-white/5 p-4"><div class="flex justify-between text-sm"><strong>{{ $entry->action === 'created' ? 'Creado' : 'Modificado' }}</strong><span class="text-white/60">{{ $entry->created_at->format('d/m/Y H:i') }}</span></div><p class="mt-1 text-white/70">{{ $entry->user?->name ?? 'Usuario eliminado' }}</p>@if($entry->old_values)<p class="mt-2 text-xs text-white/55">Antes: {{ $entry->old_values['currency_code'] ?? '' }} {{ $entry->old_values['amount'] ?? '' }}</p>@endif<p class="text-xs text-white/75">Después: {{ $entry->new_values['currency_code'] ?? '' }} {{ $entry->new_values['amount'] ?? '' }}</p></article>@empty<p class="text-white/50">Sin cambios registrados.</p>@endforelse</div><button wire:click="closeHistory" class="mt-4 rounded-xl border border-white/10 px-4 py-2">Cerrar</button></section></div>@endif
</div>
