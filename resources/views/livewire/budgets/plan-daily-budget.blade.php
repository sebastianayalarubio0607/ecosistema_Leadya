@php
    $isCampaign = $type === 'campaign';
    $field = $isCampaign ? 'leadsQualityBudgetInputs.'.$row['leadsquality_input_key'] : 'entityLeadsQualityBudgetInputs.'.$row['budget_input_key'];
    $action = $isCampaign
        ? "saveControlCampaignDailyBudget('".$campaign['key']."')"
        : "saveEntityLeadsQualityDailyBudget('".$campaign['key']."', '".$type."', '".$row['id']."')";
@endphp
<div class="flex flex-wrap items-end gap-3 rounded-lg bg-white/5 p-3">
    @if($canEditControlSchedule)
        <form wire:submit="{{ $action }}" class="flex flex-wrap items-end gap-2">
            <label class="text-xs text-white/70">Presupuesto diario de LeadsQuality · {{ $row['leadsquality_currency'] ?? $campaign['currency'] }}
                <x-budgets.whole-number-input :model="$field" required class="{{ $inputClass }}" />
            </label>
            <button type="submit" wire:loading.attr="disabled" class="{{ $saveClass }}">Guardar diario</button>
            @error($field)<p class="w-full text-xs text-rose-200">{{ $message }}</p>@enderror
        </form>
    @else
        <p class="text-xs text-white/70">Presupuesto diario de LeadsQuality · {{ $row['leadsquality_budget'] === null ? 'Sin configurar' : ($row['leadsquality_currency'] ?? $campaign['currency']).' '.number_format($row['leadsquality_budget'], 0, ',', '.') }}</p>
    @endif
    <p class="text-xs text-white/65">
        Gasto diario promedio {{ $row['daily_spend_average'] === null ? '—' : $campaign['currency'].' '.number_format($row['daily_spend_average'], 0, ',', '.') }}
        · Plan del mes {{ $row['leadsquality_month_plan'] === null ? '—' : ($row['leadsquality_currency'] ?? $campaign['currency']).' '.number_format($row['leadsquality_month_plan'], 0, ',', '.') }}
    </p>
</div>
