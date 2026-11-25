<div class="space-y-6">
    @php
        $inputClass = 'block w-full rounded-lg border-white/10 bg-slate-900/70 text-sm text-white disabled:opacity-50';
        $canEdit = $editablePlatforms !== [];
        $weekdays = [1 => 'Lunes', 2 => 'Martes', 3 => 'Miércoles', 4 => 'Jueves', 5 => 'Viernes', 6 => 'Sábado', 7 => 'Domingo'];
        $weekdayAbbreviations = ['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'];
        $selectedDayClass = 'border-violet-400 bg-violet-600 text-white';
        $unselectedDayClass = 'border-white/10 bg-white/[.03] text-white/70 enabled:hover:bg-white/10';
    @endphp

    <section aria-labelledby="budget-period-title" class="space-y-4 rounded-2xl border border-white/10 bg-zinc-950/25 p-5">
        <h2 id="budget-period-title" class="text-xl font-bold text-white">Período y días de pauta</h2>
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <label for="budget-distribution-month" class="text-sm text-white/70">
                Mes del presupuesto
                <input id="budget-distribution-month" type="month" wire:model.change="selectedMonth" wire:loading.attr="disabled" class="mt-1 {{ $inputClass }}">
                @error('selectedMonth')<span class="mt-1 block text-rose-200">{{ $message }}</span>@enderror
            </label>
            <dl class="rounded-xl border border-white/10 bg-white/[.03] p-3">
                <dt class="text-sm text-white/60">Fecha de inicio</dt>
                <dd class="mt-1 font-semibold text-white"><time datetime="{{ $start->toDateString() }}">{{ $start->format('d/m/Y') }}</time></dd>
            </dl>
            <dl class="rounded-xl border border-white/10 bg-white/[.03] p-3">
                <dt class="text-sm text-white/60">Fecha de finalización</dt>
                <dd class="mt-1 font-semibold text-white"><time datetime="{{ $end->toDateString() }}">{{ $end->format('d/m/Y') }}</time></dd>
            </dl>
            <dl class="rounded-xl border border-white/10 bg-white/[.03] p-3" aria-live="polite" aria-atomic="true">
                <dt class="text-sm text-white/60">Días totales de pauta</dt>
                <dd class="mt-1 font-semibold text-white">{{ $pacingDays }}</dd>
            </dl>
        </div>

        <div class="max-w-2xl space-y-3 rounded-xl border border-white/10 bg-white/[.03] p-4">
            <div role="group" aria-label="Modo de selección de días de pauta" class="flex flex-wrap gap-2">
                @foreach(['weekly' => 'Semanal', 'monthly' => 'Mensual'] as $mode => $label)
                    <button type="button"
                        @if($canEdit) wire:click="setScheduleMode('{{ $mode }}')" wire:loading.attr="disabled" @endif
                        @disabled(!$canEdit)
                        aria-pressed="{{ $draftSchedule['mode'] === $mode ? 'true' : 'false' }}"
                        class="rounded-lg border px-4 py-2 text-sm font-semibold {{ $draftSchedule['mode'] === $mode ? $selectedDayClass : $unselectedDayClass }}">
                        {{ $label }}
                    </button>
                @endforeach
            </div>

            @if($draftSchedule['mode'] === 'weekly')
                <p class="text-sm text-white/65">Los días seleccionados se repiten cada semana del mes.</p>
                <div wire:key="weekly-schedule-{{ $month }}" role="group" aria-label="Días de la semana" class="grid grid-cols-4 gap-2 sm:grid-cols-7">
                    @foreach($weekdays as $day => $label)
                        @php($selected = in_array($day, $draftSchedule['weekdays'], true))
                        <button type="button"
                            @if($canEdit) wire:click="toggleScheduleDay({{ $day }})" wire:loading.attr="disabled" @endif
                            @disabled(!$canEdit)
                            aria-label="{{ $label }}" aria-pressed="{{ $selected ? 'true' : 'false' }}"
                            class="rounded-lg border px-2 py-2 text-center text-sm {{ $selected ? $selectedDayClass : $unselectedDayClass }}">
                            {{ $weekdayAbbreviations[$day - 1] }}
                        </button>
                    @endforeach
                </div>
            @else
                <p class="text-sm text-white/65">Selecciona las fechas exactas del mes en las que quieres pautar.</p>
                <div wire:key="monthly-schedule-{{ $month }}" role="group" aria-label="Calendario de días de pauta" class="grid max-w-md grid-cols-7 gap-1 sm:gap-2">
                    @foreach($weekdayAbbreviations as $label)
                        <span aria-hidden="true" class="pb-1 text-center text-xs text-white/55">{{ $label }}</span>
                    @endforeach
                    @for($offset = 1; $offset < $start->isoWeekday(); $offset++)
                        <span aria-hidden="true"></span>
                    @endfor
                    @foreach($calendarDays as $day => $date)
                        <button type="button"
                            @if($canEdit) wire:click="toggleScheduleDay({{ $day }})" wire:loading.attr="disabled" @endif
                            @disabled(!$canEdit)
                            aria-label="{{ $date['label'] }}" aria-pressed="{{ $date['selected'] ? 'true' : 'false' }}"
                            class="rounded-lg border py-2 text-center text-sm {{ $date['selected'] ? $selectedDayClass : $unselectedDayClass }}">
                            {{ $day }}
                        </button>
                    @endforeach
                </div>
            @endif

            @if($canEdit && $hasScheduleChanges)
                <button type="submit" form="budget-distribution-form" wire:loading.attr="disabled" @disabled($errors->any()) class="rounded-lg bg-violet-600 px-4 py-2 text-sm font-semibold text-white hover:bg-violet-500 disabled:opacity-50">
                    Guardar presupuesto y días de pauta
                </button>
            @endif
        </div>
    </section>

    <section aria-labelledby="budget-distribution-title" class="space-y-4 rounded-2xl border border-white/10 bg-zinc-950/25 p-5">
        <h2 id="budget-distribution-title" class="text-xl font-bold text-white">Distribución de presupuestos por plataforma</h2>
        @if(! $currency && $savedBudgets !== [])
            <p class="text-sm text-amber-100">Los presupuestos de este mes están en distintas monedas. Puedes consultar sus importes o editarlos en <a href="{{ route('presupuestos.index') }}" class="underline">Presupuestos</a>.</p>
        @elseif(! $defaultCurrency)
            <p class="text-sm text-amber-100">Configura la moneda predeterminada del cliente para editar sus presupuestos.</p>
        @elseif(! $canEdit && $platforms !== [])
            <p class="text-sm text-white/60">Los presupuestos de este período están en modo de solo lectura para tu usuario.</p>
        @endif

        <form id="budget-distribution-form" wire:submit="saveDistribution" class="space-y-4">
            <div class="max-w-xs">
                @if($currency && $canEdit)
                    <label for="budget-distribution-total" class="text-sm text-white/75">Presupuesto total · {{ $currency }}</label>
                    <x-budgets.whole-number-input id="budget-distribution-total" model="budgetTotal" :live="true" wire:loading.attr="disabled" class="mt-1 {{ $inputClass }}" />
                    @error('budgetTotal')<p class="mt-1 text-sm text-rose-200">{{ $message }}</p>@enderror
                @else
                    <p class="text-sm text-white/75">Presupuesto total</p>
                    <p class="mt-1 font-semibold text-white">{{ $currency ? $currency.' '.number_format((float) $budgetTotal, 0, ',', '.') : '—' }}</p>
                @endif
            </div>

            @if($availablePlatforms !== [])
                <div class="flex flex-wrap items-end gap-3">
                    <label class="w-full text-sm text-white/75 sm:max-w-xs">Plataforma disponible
                        <select wire:model="pendingPlatform" class="mt-1 {{ $inputClass }}">
                            <option value="">Selecciona una plataforma</option>
                            @foreach($availablePlatforms as $platform => $name)
                                <option value="{{ $platform }}">{{ $name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <button type="button" wire:click="addPlatform" wire:loading.attr="disabled" class="rounded-lg border border-white/15 px-4 py-2 text-sm font-semibold text-white hover:bg-white/10">
                        Agregar plataforma
                    </button>
                </div>
                @error('pendingPlatform')<p class="text-sm text-rose-200">{{ $message }}</p>@enderror
            @endif

            @if($platforms !== [] || $currency)
                <div class="overflow-x-auto rounded-xl border border-white/10">
                    <table class="w-full min-w-[450px] text-left text-sm text-white/80">
                        <thead class="bg-violet-600 text-white">
                            <tr>
                                <th scope="col" class="p-3">Plataforma</th>
                                <th scope="col" class="p-3">% del presupuesto</th>
                                <th scope="col" class="p-3">Presupuesto mensual</th>
                                @if($canEdit)<th scope="col" class="p-3"><span class="sr-only">Acciones</span></th>@endif
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-white/10">
                            @forelse($platforms as $platform => $name)
                                @php($platformCurrency = $savedBudgets[$platform]['currency'] ?? $currency)
                                <tr wire:key="distribution-{{ $month }}-{{ $platform }}">
                                    <th scope="row" class="p-3 font-semibold text-white">{{ $name }}</th>
                                    <td class="p-3">
                                        @if(isset($editablePlatforms[$platform]) && $draftTotal > 0)
                                            <input type="text" inputmode="decimal" autocomplete="off"
                                                wire:model.change="platformPercentages.{{ $platform }}" wire:loading.attr="disabled"
                                                aria-label="Porcentaje del presupuesto para {{ $name }}" class="max-w-32 {{ $inputClass }}">
                                            @error('platformPercentages.'.$platform)<p class="mt-1 text-xs text-rose-200">{{ $message }}</p>@enderror
                                        @else
                                            {{ $currency && $draftTotal > 0 ? $platformPercentageLabels[$platform].' %' : '—' }}
                                        @endif
                                    </td>
                                    <td class="p-3">
                                        @if(isset($editablePlatforms[$platform]))
                                            <div class="flex items-center gap-2">
                                                <span class="text-xs text-white/65">{{ $currency }}</span>
                                                <x-budgets.whole-number-input :model="'platformAmounts.'.$platform" :live="true" aria-label="Presupuesto mensual en {{ $currency }} para {{ $name }}" wire:loading.attr="disabled" class="max-w-52 {{ $inputClass }}" />
                                            </div>
                                            @error('platformAmounts.'.$platform)<p class="mt-1 text-xs text-rose-200">{{ $message }}</p>@enderror
                                        @else
                                            {{ $platformCurrency ? $platformCurrency.' '.number_format((float) $platformAmounts[$platform], 0, ',', '.') : '—' }}
                                        @endif
                                    </td>
                                    @if($canEdit)
                                        <td class="p-3 text-right">
                                            @if(isset($editablePlatforms[$platform]))
                                                <button type="button" wire:click="removePlatform(@js($platform))" wire:loading.attr="disabled" aria-label="Quitar {{ $name }}" class="rounded-lg px-3 py-2 text-sm text-rose-200 hover:bg-rose-500/10">Quitar</button>
                                            @endif
                                        </td>
                                    @endif
                                </tr>
                            @empty
                                <tr><td colspan="{{ $canEdit ? 4 : 3 }}" class="p-3 text-white/60">No hay plataformas en la distribución de este período.</td></tr>
                            @endforelse
                        </tbody>
                        @if($currency)
                            <tfoot class="border-t border-white/10 bg-white/5 font-semibold text-white">
                                <tr>
                                    <th scope="row" class="p-3">Total distribuido</th>
                                    <td class="p-3">{{ $distributedPercentage !== null ? $distributedPercentage.' %' : '—' }}</td>
                                    <td class="p-3">{{ $currency }} {{ number_format((float) $distributedAmount, 0, ',', '.') }}</td>
                                    @if($canEdit)<td></td>@endif
                                </tr>
                            </tfoot>
                        @endif
                    </table>
                </div>
            @else
                <p class="text-sm text-white/60">No hay plataformas en la distribución de este período.</p>
            @endif

            @if($currency && $difference < 0)
                <div class="flex flex-wrap items-center gap-3 rounded-lg border border-amber-300/20 bg-amber-500/10 p-3">
                    <p class="text-sm text-amber-100">
                        Por encima del presupuesto total · {{ $currency }} {{ number_format((float) $differenceAmount, 0, ',', '.') }}
                    </p>
                    @if($canEdit)
                        <button type="button" wire:click="updateTotalFromDistribution" wire:loading.attr="disabled" class="rounded-lg border border-amber-200/30 px-3 py-2 text-sm font-semibold text-amber-100 hover:bg-amber-200/10 disabled:opacity-50">
                            Actualizar el presupuesto total
                        </button>
                    @endif
                </div>
            @elseif($currency && $difference > 0)
                <p class="text-sm text-white/70">Pendiente por distribuir · {{ $currency }} {{ number_format((float) $differenceAmount, 0, ',', '.') }}</p>
            @endif
            @if($hasRemovedPlatforms)
                <p class="text-sm text-white/70">Al guardar, el presupuesto de las plataformas quitadas quedará en cero para este mes.</p>
            @endif

            @error('distribution')
                <div role="alert" class="flex flex-wrap items-center gap-3 text-sm text-amber-100">
                    <span>{{ $message }}</span>
                    <button type="button" wire:click="reloadDistribution" wire:loading.attr="disabled" class="underline">Recargar presupuestos</button>
                </div>
            @enderror
            @if($canEdit)
                <button type="submit" wire:loading.attr="disabled" @disabled(! $hasChanges || $errors->any()) class="rounded-lg bg-violet-600 px-4 py-2 text-sm font-semibold text-white hover:bg-violet-500 disabled:opacity-50">
                    Guardar presupuesto y días de pauta
                </button>
                <span wire:loading wire:target="saveDistribution" role="status" class="ml-2 text-sm text-white/70">Guardando…</span>
            @endif
        </form>
    </section>

    @if($activePlatform !== null && isset($platforms[$activePlatform]))
        <section aria-labelledby="budget-platforms-title" class="space-y-4 rounded-2xl border border-white/10 bg-zinc-950/25 p-5">
            <h2 id="budget-platforms-title" class="text-xl font-bold text-white">Detalle por plataforma</h2>
            <nav aria-label="Plataformas de la distribución" class="flex flex-wrap gap-2 border-b border-white/10 pb-3">
                @foreach($platforms as $platform => $name)
                    <button type="button" wire:key="platform-tab-{{ $platform }}" wire:click="selectPlatformTab(@js($platform))" aria-pressed="{{ $activePlatform === $platform ? 'true' : 'false' }}" class="rounded-xl px-4 py-2 text-sm font-semibold {{ $activePlatform === $platform ? 'bg-violet-600 text-white' : 'text-white/70 hover:bg-white/10' }}">
                        {{ $name }}
                    </button>
                @endforeach
            </nav>
            <div wire:key="platform-detail-{{ $month }}-{{ $activePlatform }}">
                @php($detailCurrency = $savedBudgets[$activePlatform]['currency'] ?? $currency)
                <dl class="grid gap-3 sm:grid-cols-2">
                    <div class="rounded-xl border border-white/10 bg-white/[.03] p-3">
                        <dt class="text-sm text-white/60">Presupuesto mensual de {{ $platforms[$activePlatform] }}</dt>
                        <dd class="mt-1 font-semibold text-white">{{ $detailCurrency ? $detailCurrency.' '.number_format((float) $platformAmounts[$activePlatform], 0, ',', '.') : '—' }}</dd>
                    </div>
                    <div class="rounded-xl border border-white/10 bg-white/[.03] p-3">
                        <dt class="text-sm text-white/60">Porcentaje del presupuesto total</dt>
                        <dd class="mt-1 font-semibold text-white">{{ $currency && $draftTotal > 0 ? $platformPercentageLabels[$activePlatform].' %' : '—' }}</dd>
                    </div>
                </dl>
            </div>
            <livewire:budgets.platform-entities
                :customer-id="$customerId"
                :platform="$activePlatform"
                :plan="['month' => $month, 'days' => $selectedPacingDays, 'amount' => $draftAmounts[$activePlatform] / 100, 'currency' => $detailCurrency]"
                :key="'budget-platform-entities-'.$customerId.'-'.$activePlatform.'-'.$month"
            />
        </section>
    @endif
</div>
