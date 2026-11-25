<div wire:init="loadRows" class="space-y-4">
    @php
        $money = static fn ($amount, ?string $currency) => $amount === null
            ? '—' : trim(($currency ?? '').' '.number_format((float) $amount, 0, ',', '.'));
        $percent = static fn ($value) => $value === null
            ? '—' : rtrim(rtrim(number_format($value, 3, ',', '.'), '0'), ',').' %';
        $date = static fn ($value) => $value ? implode('/', array_reverse(explode('-', $value))) : '—';
        $formatLabel = static fn ($value) => filled($value) ? str_replace('_', ' ', $value) : '—';
    @endphp
    <nav aria-label="Elementos de la plataforma" class="flex flex-wrap gap-2 border-b border-white/10 pb-3">
        @foreach($tabs as $tab => $tabLabel)
            <button type="button" wire:click="selectTab('{{ $tab }}')" wire:loading.attr="disabled" wire:target="selectTab"
                aria-pressed="{{ $activeTab === $tab ? 'true' : 'false' }}"
                class="rounded-lg px-4 py-2 text-sm font-semibold disabled:opacity-60 {{ $activeTab === $tab ? 'bg-violet-600 text-white' : 'text-white/70 hover:bg-white/10' }}">
                {{ $tabLabel }}
            </button>
        @endforeach
    </nav>

    @if(! $ready)
        <p class="text-sm text-white/60" role="status">Cargando detalle de la plataforma…</p>
    @elseif($rows === null)
        <p class="text-sm text-white/60">Esta plataforma no tiene un catálogo sincronizado.</p>
    @elseif($rows->isEmpty())
        <p class="text-sm text-white/60">No hay {{ mb_strtolower($tabs[$activeTab]) }} en esta página.</p>
    @else
        <p class="text-xs text-white/60">El gasto corresponde al mes seleccionado hasta ayer. El presupuesto estimado usa el importe diario de la plataforma y los días de pauta. El gasto diario sugerido divide el remanente entre los días restantes.</p>
        <div class="overflow-x-auto rounded-xl border border-white/10" tabindex="0" aria-label="Tabla de {{ mb_strtolower($tabs[$activeTab]) }}">
            <table class="w-full text-left text-sm text-white/80">
                <caption class="sr-only">{{ $tabs[$activeTab] }} de la plataforma</caption>
                <thead class="bg-white/10 text-white">
                    <tr>
                        <th scope="col" class="sticky left-0 z-10 min-w-40 bg-slate-900 p-3">Nombre</th>
                        <th scope="col" class="p-3">Cuenta</th>
                        @if($activeTab !== 'campaigns')<th scope="col" class="p-3">Campaña</th>@endif
                        @if($activeTab === 'ads')<th scope="col" class="p-3">Grupo de anuncios</th>@endif
                        <th scope="col" class="p-3">Estado</th>
                        <th scope="col" class="min-w-32 p-3">Objetivo</th>
                        <th scope="col" class="min-w-32 p-3">Optimizado a</th>
                        <th scope="col" class="whitespace-nowrap p-3">Fecha inicio</th>
                        <th scope="col" class="whitespace-nowrap p-3">Fecha fin</th>
                        <th scope="col" class="min-w-24 p-3 text-right">Días de pauta restantes</th>
                        <th scope="col" class="min-w-24 p-3 text-right">Días de pauta totales</th>
                        <th scope="col" class="min-w-24 p-3 text-right">% del presupuesto</th>
                        <th scope="col" class="min-w-48 p-3 text-right">Presupuesto</th>
                        <th scope="col" class="min-w-24 p-3 text-right">Gasto en dinero</th>
                        <th scope="col" class="min-w-24 p-3 text-right">Gasto en %</th>
                        <th scope="col" class="p-3 text-right">Remanente</th>
                        <th scope="col" class="min-w-32 p-3 text-right">Diario configurado en plataforma</th>
                        <th scope="col" class="min-w-32 p-3 text-right">Diario configurado en LeadsQuality</th>
                        <th scope="col" class="min-w-28 p-3 text-right">Gasto diario sugerido</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-white/10">
                    @foreach($rows as $row)
                        <tr wire:key="budget-entity-{{ $activeTab }}-{{ $row['account_id'] }}-{{ $row['id'] }}">
                            <th scope="row" class="sticky left-0 z-10 bg-slate-900 p-3 font-semibold text-white">
                                {{ $row['name'] }}
                                <span class="block text-xs font-normal text-white/55">ID {{ $row['id'] }}</span>
                            </th>
                            <td class="p-3">{{ $row['account'] ?: '—' }}</td>
                            @if($activeTab !== 'campaigns')<td class="p-3">{{ $row['campaign'] ?: '—' }}</td>@endif
                            @if($activeTab === 'ads')<td class="p-3">{{ $row['group'] ?: '—' }}</td>@endif
                            <td class="p-3">{{ $formatLabel($row['status']) }}</td>
                            <td class="p-3">{{ $formatLabel($row['objective']) }}</td>
                            <td class="p-3">{{ $formatLabel($row['optimization']) }}</td>
                            <td class="whitespace-nowrap p-3">{{ $date($row['start_date']) }}</td>
                            <td class="whitespace-nowrap p-3">{{ $date($row['end_date']) }}</td>
                            <td class="p-3 text-right tabular-nums">{{ $row['remaining_days'] }}</td>
                            <td class="p-3 text-right tabular-nums">{{ $row['pacing_days'] }}</td>
                            <td class="whitespace-nowrap p-3 text-right tabular-nums">{{ $percent($row['allocation_percent']) }}</td>
                            <td class="p-3 text-right tabular-nums">
                                @if($canEdit)
                                    <form x-data x-on:submit.prevent="$wire.saveEntityBudget(@js($row['account_id']), @js($row['id']), $refs.amount.value)" class="flex justify-end gap-2">
                                        <input x-ref="amount" type="text" inputmode="numeric" autocomplete="off"
                                            value="{{ $row['assigned_budget'] !== null ? number_format($row['assigned_budget'], 0, ',', '.') : '' }}"
                                            x-on:input="$event.target.value = $event.target.value.split(',')[0].replace(/\D/g, '').replace(/^0+(?=\d)/, '').replace(/\B(?=(\d{3})+(?!\d))/g, '.')"
                                            aria-label="Presupuesto de {{ $row['name'] }}" placeholder="Asignar importe"
                                            wire:loading.attr="disabled" wire:target="saveEntityBudget"
                                            class="w-28 rounded-lg border-white/10 bg-slate-900/60 px-2 py-1 text-right text-sm text-white">
                                        <button type="submit" wire:loading.attr="disabled" wire:target="saveEntityBudget"
                                            class="rounded-lg bg-violet-600 px-2 text-xs font-semibold text-white hover:bg-violet-500 disabled:opacity-50">Guardar</button>
                                    </form>
                                    @error('entityBudget.'.$row['account_id'].'.'.$row['id'])
                                        <p class="mt-1 text-xs text-rose-200" role="alert">{{ $message }}</p>
                                    @enderror
                                @endif
                                @if(! $canEdit || ($row['assigned_budget'] === null && $row['budget'] !== null))
                                    <span class="block whitespace-nowrap {{ $canEdit ? 'mt-1 text-xs text-white/65' : '' }}">
                                        {{ $money($row['budget'], $row['budget_currency']) }}{{ $row['budget_estimated'] ? ' · Estimado' : '' }}
                                    </span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap p-3 text-right tabular-nums">{{ $money($row['spend'], $row['currency']) }}</td>
                            <td class="whitespace-nowrap p-3 text-right tabular-nums">{{ $percent($row['spend_percent']) }}</td>
                            <td class="whitespace-nowrap p-3 text-right tabular-nums {{ $row['balance'] < 0 ? 'text-amber-200' : '' }}">{{ $money($row['balance'], $row['budget_currency']) }}</td>
                            <td class="whitespace-nowrap p-3 text-right tabular-nums">
                                {{ $money($row['platform_daily'], $row['currency']) }}
                                @if($row['platform_daily_from_groups'] ?? false)
                                    <span class="block text-xs text-white/55">Suma de conjuntos</span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap p-3 text-right tabular-nums">
                                {{ $row['leadsquality_daily'] === null ? 'Sin configurar' : $money($row['leadsquality_daily'], $row['leadsquality_currency']) }}
                            </td>
                            <td class="whitespace-nowrap p-3 text-right tabular-nums">{{ $money($row['suggested_daily'], $row['budget_currency']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @if($rows?->hasPages())
        {{ $rows->links(data: ['scrollTo' => false]) }}
    @endif
</div>
