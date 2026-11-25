@php
    $planCurrencies = $planBudgets->pluck('currency_code')->unique();
    $planCurrency = $planCurrencies->count() === 1 ? $planCurrencies->first() : $selectedCustomer->defaultCurrency?->code;
    $inputClass = 'mt-1 block w-full rounded-lg border-white/10 bg-slate-900/70 text-sm text-white disabled:opacity-70';
    $saveClass = 'rounded-lg bg-violet-600 px-4 py-2 text-sm font-semibold text-white hover:bg-violet-500 disabled:opacity-50';
    $savedTotal = (float) $planBudgets->sum('amount');
    $platformName = $controlPlatform === 'google' ? 'Google Ads' : 'Meta Ads';
    $platformShare = $visibleControlCampaigns->sum('allocation_percent');
@endphp

<section class="space-y-5 rounded-2xl border border-white/10 bg-zinc-950/25 p-5">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h2 class="text-xl font-bold text-white">Configurar presupuestos</h2>
            <p class="mt-1 text-sm text-white/60">Plan mensual de {{ $selectedCustomer->name }}</p>
        </div>
        <label class="text-sm text-white/75">Mes del presupuesto
            <input type="month" wire:model.live="controlMonth" max="{{ now()->format('Y-m') }}" class="{{ $inputClass }}">
            @error('controlMonth')<span class="text-xs text-rose-200">{{ $message }}</span>@enderror
        </label>
    </div>

    @if($closedControlMonth)
        <p class="rounded-lg border border-amber-300/25 bg-amber-400/10 p-3 text-sm text-amber-100">
            Mes cerrado · {{ $canEditControlPeriod ? 'Tu permiso especial permite editar este periodo.' : 'Solo lectura. Se requiere el permiso de modificar meses anteriores para guardar cambios.' }}
        </p>
    @endif

    <div wire:key="monthly-plan-{{ $controlMonth }}" class="space-y-4 rounded-xl border border-white/10 bg-black/15 p-4">
        <h3 class="font-semibold text-white">Presupuesto mensual y distribución</h3>
        @if($planCurrencies->count() > 1)
            <p class="text-sm text-amber-100">Los presupuestos existentes usan monedas distintas. Revisa los montos por plataforma para poder repartir un total común.</p>
        @elseif($canEditMonthlyPlan)
            <form wire:submit="saveMonthlyPlan" class="grid items-end gap-3 sm:grid-cols-3 lg:grid-cols-4" x-data>
                <label class="text-sm text-white/75">Presupuesto total {{ $planCurrency ? '· '.$planCurrency : '' }}
                    <x-budgets.whole-number-input model="planTotal" required class="{{ $inputClass }}" />
                </label>
                <label class="text-sm text-white/75">% para Meta Ads
                    <x-budgets.whole-number-input model="planMetaPercent" required class="{{ $inputClass }}" />
                </label>
                <div class="text-sm text-white/75">
                    <span>% para Google Ads</span>
                    <p class="mt-1 rounded-lg border border-white/10 px-3 py-2 text-white" x-text="$wire.planMetaPercent !== '' && Number($wire.planMetaPercent) <= 100 ? Math.round(100 - Number($wire.planMetaPercent)) + '%' : '—'"></p>
                </div>
                <button type="submit" wire:loading.attr="disabled" class="{{ $saveClass }}">Guardar distribución</button>
                @error('planTotal')<p class="text-xs text-rose-200 sm:col-span-3">{{ $message }}</p>@enderror
                @error('planMetaPercent')<p class="text-xs text-rose-200 sm:col-span-3">{{ $message }}</p>@enderror
            </form>
        @endif
        <dl class="grid gap-3 sm:grid-cols-3">
            <div class="rounded-lg bg-white/5 p-3">
                <dt class="text-xs text-white/65">Total guardado</dt>
                <dd class="mt-1 font-semibold text-white">{{ $savedTotal > 0 && $planCurrencies->count() === 1 ? $planCurrency.' '.number_format($savedTotal, 0, ',', '.') : '—' }}</dd>
            </div>
            @foreach(['google' => 'Google Ads', 'meta' => 'Meta Ads'] as $code => $label)
                @php($budget = $planBudgets->get($code))
                <div class="rounded-lg bg-white/5 p-3">
                    <dt class="text-xs text-white/65">{{ $label }}</dt>
                    <dd class="mt-1 font-semibold text-white">{{ $budget ? $budget->currency_code.' '.number_format((float) $budget->amount, 0, ',', '.') : 'Sin presupuesto' }}</dd>
                    @if($budget && $savedTotal > 0 && $planCurrencies->count() === 1)
                        <dd class="text-xs text-white/55">{{ number_format($budget->amount / $savedTotal * 100, 0, ',', '.') }}% del total</dd>
                    @endif
                </div>
            @endforeach
        </dl>
    </div>

    <nav aria-label="Plataforma del plan" class="flex flex-wrap gap-2 border-b border-white/10 pb-3">
        @foreach(['google' => 'Google Ads', 'meta' => 'Meta Ads'] as $code => $label)
            <button type="button" wire:click="setControlPlatform('{{ $code }}')" wire:loading.attr="disabled" aria-pressed="{{ $controlPlatform === $code ? 'true' : 'false' }}" class="rounded-lg px-4 py-2 text-sm font-semibold {{ $controlPlatform === $code ? 'bg-violet-600 text-white' : 'text-white/70 hover:bg-white/10' }}">{{ $label }}</button>
        @endforeach
        <button type="button" wire:click="refreshCampaigns" wire:loading.attr="disabled" class="ml-auto rounded-lg border border-white/15 px-3 py-2 text-sm text-white/75">Actualizar campañas</button>
    </nav>

    <dl class="grid gap-3 sm:grid-cols-3">
        <div class="rounded-lg border border-white/10 p-3">
            <dt class="text-xs text-white/65">Gasto acumulado de {{ $platformName }}</dt>
            @forelse($controlSummary['spend_by_currency'] as $currency => $amount)
                <dd class="mt-1 text-sm font-semibold text-white">{{ $currency }} {{ number_format($amount, 0, ',', '.') }}{{ $controlSummary['incomplete_campaigns'] > 0 ? ' · parcial' : '' }}</dd>
            @empty
                <dd class="mt-1 text-sm text-white/65">Sin gasto sincronizado</dd>
            @endforelse
            @if($controlSummary['spend_percent'] !== null)
                <dd class="text-xs text-white/60">{{ number_format($controlSummary['spend_percent'], 0, ',', '.') }}% del presupuesto de la plataforma</dd>
            @endif
        </div>
        <div class="rounded-lg border border-white/10 p-3">
            <dt class="text-xs text-white/65">Saldo de la plataforma</dt>
            <dd class="mt-1 text-sm font-semibold text-white">{{ $controlSummary['spend'] === null ? '—' : $controlMonthlyBudget->currency_code.' '.number_format($controlMonthlyBudget->amount - $controlSummary['spend'], 0, ',', '.') }}</dd>
        </div>
        <div class="rounded-lg border border-white/10 p-3">
            <dt class="text-xs text-white/65">Proyección al cierre</dt>
            @forelse($controlSummary['projected_by_currency'] as $currency => $amount)
                <dd class="mt-1 text-sm font-semibold text-white">{{ $currency }} {{ number_format($amount, 0, ',', '.') }}{{ $controlSummary['incomplete_projections'] > 0 ? ' · parcial' : '' }}</dd>
            @empty
                <dd class="mt-1 text-sm text-white/65">Sin datos suficientes</dd>
            @endforelse
            @if($controlSummary['projected_percent'] !== null)
                <dd class="text-xs text-white/60">{{ number_format($controlSummary['projected_percent'], 0, ',', '.') }}% del presupuesto de la plataforma</dd>
            @endif
        </div>
    </dl>

    <div class="flex flex-wrap items-center justify-between gap-2">
        <h3 class="font-semibold text-white">Campañas de {{ $platformName }}</h3>
        <p class="text-sm text-white/65">{{ number_format($platformShare, 0, ',', '.') }}% distribuido · {{ number_format(100 - $platformShare, 0, ',', '.') }}% por asignar</p>
    </div>

    @forelse($visibleControlCampaigns as $campaign)
        <details wire:key="plan-{{ $controlMonth }}-{{ $campaign['key'] }}" class="rounded-xl border border-white/10 bg-black/15">
            <summary class="cursor-pointer rounded-t-xl p-4 text-sm font-semibold text-white hover:bg-white/5">
                {{ $campaign['name'] }} <span class="ml-2 font-normal text-white/60">· {{ number_format($campaign['allocation_percent'], 0, ',', '.') }}% de {{ $platformName }}</span>
                <span class="mt-1 block text-xs font-normal text-white/45">Cuenta {{ $campaign['account_id'] }} · {{ $campaign['scheduled_days_month'] }} días de operación · {{ $campaign['scheduled_days_remaining'] }} pendientes</span>
            </summary>
            <div class="space-y-4 border-t border-white/10 p-4">
                @include('livewire.budgets.plan-figures', ['row' => $campaign])
                <form wire:submit="saveCampaignOperatingDays('{{ $campaign['key'] }}')" class="space-y-3">
                    @include('livewire.budgets.campaign-plan-fields')
                    @error('operatingDaysInputs.' . $campaign['key'])<p class="text-xs text-rose-200">{{ $message }}</p>@enderror
                    <p class="text-xs text-white/55">Las fechas vacías usan los límites del mes. Los switches eligen los días que cuentan dentro del rango.</p>
                    @if($campaign['groups'] !== [])
                        <div class="space-y-2 rounded-lg border border-white/10 p-3">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <h4 class="text-sm font-semibold text-white">{{ $campaign['group_label'] }}</h4>
                                <p class="text-xs text-white/65">{{ number_format($campaign['group_allocation_percent'], 0, ',', '.') }}% del presupuesto de la campaña distribuido</p>
                            </div>
                            @error('groupAllocationInputs.' . $campaign['key'])<p class="text-xs text-rose-200">{{ $message }}</p>@enderror
                            @foreach($campaign['groups'] as $group)
                                <div wire:key="plan-share-{{ $group['budget_input_key'] }}" class="grid gap-2 rounded-lg bg-white/5 p-3 sm:grid-cols-[1fr_10rem] sm:items-center">
                                    <p class="text-sm text-white">{{ $group['name'] }}</p>
                                    <label class="text-xs text-white/70">% de la campaña
                                        <x-budgets.whole-number-input :model="'groupAllocationInputs.'.$group['budget_input_key']" :disabled="!$canEditControlSchedule" class="{{ $inputClass }}" />
                                        @error('groupAllocationInputs.' . $group['budget_input_key'])<span class="text-rose-200">{{ $message }}</span>@enderror
                                    </label>
                                </div>
                            @endforeach
                        </div>
                    @endif
                    @if($canEditControlSchedule)
                        <button type="submit" wire:loading.attr="disabled" class="{{ $saveClass }}">Guardar plan de campaña</button>
                    @endif
                </form>
                @include('livewire.budgets.plan-daily-budget', ['row' => $campaign, 'type' => 'campaign'])
                @foreach($campaign['groups'] as $group)
                    <details wire:key="plan-group-{{ $group['budget_input_key'] }}" class="rounded-lg border border-white/10">
                        <summary class="cursor-pointer p-3 text-sm text-white">{{ $group['name'] }} · presupuesto y anuncios</summary>
                        <div class="space-y-3 border-t border-white/10 p-3">
                            @include('livewire.budgets.plan-figures', ['row' => $group])
                            @include('livewire.budgets.plan-daily-budget', ['row' => $group, 'type' => 'group'])
                            @foreach($group['ads'] as $ad)
                                <div wire:key="plan-ad-{{ $ad['budget_input_key'] }}" class="space-y-2 rounded-lg bg-white/5 p-3">
                                    <h4 class="text-sm font-semibold text-white">{{ $ad['name'] }}</h4>
                                    @include('livewire.budgets.plan-daily-budget', ['row' => $ad, 'type' => 'ad'])
                                </div>
                            @endforeach
                        </div>
                    </details>
                @endforeach
            </div>
        </details>
    @empty
        <p class="rounded-lg border border-dashed border-white/15 p-4 text-sm text-white/60">No hay campañas disponibles para esta plataforma y mes.</p>
    @endforelse
</section>
