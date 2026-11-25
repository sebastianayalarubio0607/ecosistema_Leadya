@php
    $money = static fn ($amount, $currency) => $amount === null ? '—' : trim(($currency ?? '').' '.number_format((float) $amount, 0, ',', '.'));
    $percent = static fn ($amount) => $amount === null ? '' : ' · '.number_format($amount, 0, ',', '.').'%';
    $budgetCurrency = $row['allocated_budget_currency'];
    $spendCurrency = $campaign['currency'];
    $figures = [
        'Presupuesto asignado' => $money($row['allocated_budget'], $budgetCurrency),
        'Gasto acumulado' => $money($row['daily_spend'] === [] ? null : $row['spend'], $spendCurrency).$percent($row['allocated_spend_percent']),
        'Saldo' => $money($row['allocated_remaining'], $budgetCurrency),
        'Proyección de gasto' => $money($row['projected_spend'], $spendCurrency).$percent($row['projected_percent_of_allocation']),
        'Presupuesto diario inicial' => $money($row['planned_daily_budget'], $budgetCurrency),
        'Diario recomendado' => $money($row['recommended_daily_budget'], $budgetCurrency),
    ];
@endphp
<dl class="grid grid-cols-2 gap-2 md:grid-cols-3 xl:grid-cols-6">
    @foreach($figures as $label => $value)
        <div class="rounded-lg bg-white/5 p-2.5">
            <dt class="text-xs text-white/60">{{ $label }}</dt>
            <dd class="mt-1 text-sm font-semibold text-white">{{ $value }}</dd>
        </div>
    @endforeach
</dl>
