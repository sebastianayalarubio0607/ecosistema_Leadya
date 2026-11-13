<!doctype html>
<html lang="es"><head><meta charset="utf-8"><style>
@page{margin:25px 28px}body{font-family:DejaVu Sans,sans-serif;color:#262238;font-size:8px}.banner{background:#4c1977;color:#fff;padding:16px 19px;border-radius:8px;border-left:5px solid #20bfc1}.brand{font-size:7px;letter-spacing:2px;color:#e5d7f7}.title{font-size:19px;margin:7px 0 5px}.muted{color:#716a7c}.section{margin-top:12px;padding:11px;border:1px solid #ddd6e8;border-radius:7px}.section h2{font-size:12px;margin:0 0 5px;color:#4c1977}.cards{width:100%;border-spacing:5px;margin:4px -5px 8px}.card{width:20%;background:#f3eff8;padding:8px 9px;border-radius:6px;border-top:3px solid #711de2;vertical-align:top}.card-conversions{border-top-color:#10b981}.card-cpa{border-top-color:#f59e0b}.card-cost{border-top-color:#14b8a6}.card-rate{border-top-color:#0ea5e9}.card-ctr{border-top-color:#8b35ff}.metric-label{font-size:7px;color:#716a7c;text-transform:uppercase;letter-spacing:.4px}.value{font-size:13px;font-weight:bold;margin-top:4px;color:#262238}.small{font-size:7px;color:#777}.trend{display:inline-block;margin-top:5px;padding:3px 5px;border-radius:10px;font-size:7px;font-weight:bold}.trend-good{background:#dcfce7;color:#166534}.trend-bad{background:#fee2e2;color:#991b1b}.trend-flat{background:#eeeaf3;color:#625b6b}.trend-arrow{font-size:10px;font-weight:bold;margin-right:3px}.positive{color:#15803d;font-weight:bold}.negative{color:#b91c1c;font-weight:bold}table{width:100%;border-collapse:collapse;margin-top:6px}thead{display:table-header-group}th{background:#711de2;color:#fff;text-align:left;padding:5px}td{padding:4px 5px;border-bottom:1px solid #e6e1eb}tbody tr:nth-child(even){background:#faf9fc}tr{page-break-inside:avoid}.right{text-align:right}.chart-row{width:100%;border-spacing:5px;page-break-inside:avoid}.chart-dashboard{page-break-before:always;page-break-after:always}.chart-box{width:50%;vertical-align:top;background:#faf9fc;border:1px solid #e6e1eb;padding:8px}.bar-chart{width:100%;table-layout:fixed;border-collapse:separate;border-spacing:2px 0;margin-top:8px}.bar-chart td{height:82px;padding:2px 1px;vertical-align:bottom;text-align:center;border:0;border-bottom:1px solid #cfc8d8}.chart-bar{width:100%;min-height:2px}.chart-label{font-size:6px;color:#716a7c;padding-top:3px!important;vertical-align:top!important}.chart-value{font-size:6px;color:#4c1977;border:0!important;padding:2px 0!important}.paired-bar-chart{width:100%;height:72px;table-layout:fixed;border:0;margin:0}.paired-bar-chart td{width:50%;height:70px;vertical-align:bottom;border:0;padding:0 2px}.legend{margin-top:5px}.legend-chip{display:inline-block;margin-right:9px;font-size:7px}.legend-dot{font-size:10px;margin-right:3px}.share-track{height:7px;background:#e7e1ef;border-radius:4px}.share-fill{height:7px;border-radius:4px}.share-row td{border:0;padding:3px 4px}.warning{margin-top:7px;padding:7px;background:#fff7ed;color:#9a3412;border-left:3px solid #fb923c}.filter-badge{display:inline-block;margin-top:6px;margin-right:4px;padding:4px 7px;border-radius:10px;background:#eee7f8;color:#4c1977;font-size:7px;font-weight:bold}.section-title-row{margin-bottom:5px}.footer{margin-top:12px;padding-top:5px;border-top:1px solid #ddd6e8;color:#716a7c;font-size:7px}
</style></head><body>
@php
    $formatMoney = fn($amount, $currency) => $currency.' '.number_format((float) $amount, 0, ',', '.');
    $trend = function ($value): array {
        if ($value === null) return ['arrow' => '-', 'class' => 'trend-flat', 'label' => 'Sin comparación'];
        $value = (float) $value;
        $arrow = $value > 0 ? '↑' : ($value < 0 ? '↓' : '→');
        $class = $value > 0 ? 'trend-good' : ($value < 0 ? 'trend-bad' : 'trend-flat');
        return ['arrow' => $arrow, 'class' => $class, 'label' => number_format(abs($value), 1, ',', '.').'% vs periodo anterior'];
    };
    $conversionTrend = $trend($report['totals']['conversion_change']);
    $rateTrend = $trend($report['totals']['conversion_rate_change']);
    $ctrTrend = $trend($report['totals']['ctr_change']);
@endphp
<header class="banner"><div class="brand">LEADSQUALITY · REPORTE DE MARKETING</div><h1 class="title">GOOGLE ADS · RENDIMIENTO</h1><div>{{ $customers->pluck('name')->join(', ') }} · {{ \Illuminate\Support\Carbon::parse($report['from'])->format('d/m/Y') }} - {{ \Illuminate\Support\Carbon::parse($report['to'])->format('d/m/Y') }}</div><div class="small" style="color:#e5d7f7;margin-top:4px">{{ count($report['accounts']) }} cuentas consultadas · Moneda según la cuenta de Google Ads · Comparación con {{ \Illuminate\Support\Carbon::parse($report['previous_from'])->format('d/m/Y') }} - {{ \Illuminate\Support\Carbon::parse($report['previous_to'])->format('d/m/Y') }}</div>
@if(!empty($report['view_filters']['currency']) && $report['view_filters']['currency'] !== 'all')<span class="filter-badge">Moneda: {{ $report['view_filters']['currency'] }}</span>@endif
@if(!empty($report['view_filters']['campaign']))<span class="filter-badge">Campaña: {{ $report['view_filters']['campaign'] }}</span>@endif
@if(!empty($report['view_filters']['conversion_types']))<span class="filter-badge">Tipos: {{ implode(', ', $report['view_filters']['conversion_types']) }}</span>@endif
</header>
@if($report['warnings'])<p class="warning">{{ implode(' ', $report['warnings']) }}</p>@endif
@if(!empty($report['view_filters']['campaign']))<p class="small" style="margin:6px 0">El filtro de campaña se aplica a las gráficas diarias y tablas de campaña y palabras clave. Los indicadores generales y el gasto por cliente conservan el total del periodo.</p>@endif
@if(!empty($report['view_filters']['conversion_types']))<p class="small" style="margin:6px 0">El filtro de tipo se aplica a las conversiones diarias y al desglose por tipo. La línea de CPA divide la inversión total entre las conversiones seleccionadas; no atribuye inversión individual a cada acción.</p>@endif
<table class="cards"><tr>
    <td class="card card-conversions"><div class="metric-label">✓ Conversiones</div><div class="value">{{ number_format($report['totals']['conversions'],0,',','.') }}</div><span class="trend {{ $conversionTrend['class'] }}"><span class="trend-arrow">{{ $conversionTrend['arrow'] }}</span>{{ $conversionTrend['label'] }}</span></td>
    <td class="card card-cpa"><div class="metric-label">$ Coste por conversión</div>
        @foreach($report['totals']['cost_per_conversion_by_currency'] as $currency => $amount)
            @php
                $cpaTrend = $trend($report['totals']['cost_per_conversion_change_by_currency'][$currency] ?? null);
            @endphp
            <div class="value">{{ $formatMoney($amount,$currency) }}</div><span class="trend {{ $cpaTrend['class'] }}"><span class="trend-arrow">{{ $cpaTrend['arrow'] }}</span>{{ $cpaTrend['label'] }}</span>
        @endforeach
    </td>
    <td class="card card-cost"><div class="metric-label">↗ Inversión</div>
        @foreach($report['totals']['cost_by_currency'] as $currency => $amount)
            @php
                $costTrend = $trend($report['totals']['cost_change_by_currency'][$currency] ?? null);
            @endphp
            <div class="value">{{ $formatMoney($amount,$currency) }}</div><span class="trend {{ $costTrend['class'] }}"><span class="trend-arrow">{{ $costTrend['arrow'] }}</span>{{ $costTrend['label'] }}</span>
        @endforeach
    </td>
    <td class="card card-rate"><div class="metric-label">⚡ Tasa de conversión</div><div class="value">{{ number_format($report['totals']['conversion_rate'],2,',','.') }}%</div><span class="trend {{ $rateTrend['class'] }}"><span class="trend-arrow">{{ $rateTrend['arrow'] }}</span>{{ $rateTrend['label'] }}</span></td>
    <td class="card card-ctr"><div class="metric-label">↗ CTR</div><div class="value">{{ number_format($report['totals']['ctr'],2,',','.') }}%</div><span class="trend {{ $ctrTrend['class'] }}"><span class="trend-arrow">{{ $ctrTrend['arrow'] }}</span>{{ $ctrTrend['label'] }}</span><div class="small">{{ number_format($report['totals']['clicks'],0,',','.') }} clics</div></td>
</tr></table>
<section class="section"><h2>Gasto por cliente</h2><p class="muted">Suma de cuentas Google Ads asociadas. Las cuentas compartidas se muestran en cada cliente, pero solo se cuentan una vez en el total general.</p><table><thead><tr><th>Cliente</th><th>Moneda</th><th class="right">Inversión</th><th class="right">Conversiones</th><th class="right">Cuentas</th><th class="right">Compartidas</th></tr></thead><tbody>
@foreach($report['customer_totals'] as $row)
    <tr><td>{{ $row['customer'] }}</td><td>{{ $row['currency'] }}</td><td class="right">{{ $formatMoney($row['cost'],$row['currency']) }}</td><td class="right">{{ number_format($row['conversions'],0,',','.') }}</td><td class="right">{{ $row['accounts'] }}</td><td class="right">{{ $row['shared_accounts'] ?: '-' }}</td></tr>
@endforeach
</tbody></table></section>
@php
    $locationTotals = collect($report['locations'])->groupBy('name')->map(fn($rows, $name) => ['name' => $name, 'value' => (float) $rows->sum('value')])->sortByDesc('value')->values();
    $locationSum = (float) $locationTotals->sum('value');
    $pieColors = ['#8b35ff','#20bfc1','#f59e0b','#0ea5e9','#ec4899','#84cc16','#f97316','#6366f1','#14b8a6','#e11d48','#a3e635','#06b6d4'];
@endphp
<table class="chart-row chart-dashboard">
@foreach($report['days'] as $currency=>$days)
<tr>
<td class="chart-box"><strong>CONVERSIONES Y COSTE/CONVERSIÓN POR DÍA · {{ $currency }}</strong><div class="small">Barras comparables por día; valores mostrados arriba de cada barra.</div>
@php
    $maxConv = max(1, ...array_column($days, 'conversions'));
    $cpaValues = array_map(fn($day) => $day['conversions'] > 0 ? $day['cost'] / $day['conversions'] : 0, $days);
    $maxCpa = max(1, ...$cpaValues);
@endphp
<table class="bar-chart"><tbody><tr>
@foreach($days as $index => $day)
    @php $conversionHeight = max(2, (float) $day['conversions'] / $maxConv * 54); $cpaHeight = max(2, (float) $cpaValues[$index] / $maxCpa * 54); @endphp
    <td><table class="paired-bar-chart"><tr><td><div class="chart-value">{{ number_format($day['conversions'],0,',','.') }}</div><div class="chart-bar" style="height:{{ $conversionHeight }}px;background:#20bfc1"></div></td><td><div class="chart-value">{{ number_format($cpaValues[$index],0,',','.') }}</div><div class="chart-bar" style="height:{{ $cpaHeight }}px;background:#8b35ff"></div></td></tr></table></td>
@endforeach
</tr><tr>@foreach($days as $day)<td class="chart-label">{{ \Illuminate\Support\Carbon::parse($day['date'])->format('d/m') }}</td>@endforeach</tr></tbody></table>
<div class="legend"><span class="legend-chip" style="color:#0f766e"><span class="legend-dot">■</span>Conversiones</span><span class="legend-chip" style="color:#7e22ce"><span class="legend-dot">■</span>Coste/conv.</span></div>
@if(!empty($report['view_filters']['daily_conversion_type_breakdown_unavailable']))<p class="small">No hubo desglose diario por tipo para esta selección; se muestran las conversiones totales por día.</p>@endif
<p class="small">Periodo: {{ \Illuminate\Support\Carbon::parse($report['previous_from'])->format('d/m/Y') }} - {{ \Illuminate\Support\Carbon::parse($report['previous_to'])->format('d/m/Y') }} (comparación)</p></td>
<td class="chart-box"><strong>INVERSIÓN POR DÍA · {{ $currency }}</strong><div class="small">Distribución relativa del coste diario</div>
@php
    $maxCost = max(1, ...array_column($days, 'cost'));
@endphp
<table class="bar-chart"><tbody><tr>
@foreach($days as $day)
    @php $barHeight = max(2, (float) $day['cost'] / $maxCost * 74); @endphp
    <td><div class="chart-value">{{ number_format($day['cost'],0,',','.') }}</div><div class="chart-bar" style="height:{{ $barHeight }}px;background:#8b35ff"></div></td>
@endforeach
</tr><tr>@foreach($days as $day)<td class="chart-label">{{ \Illuminate\Support\Carbon::parse($day['date'])->format('d/m') }}</td>@endforeach</tr></tbody></table>
<div class="legend"><span class="legend-chip" style="color:#7e22ce"><span class="legend-dot">■</span>Inversión diaria · {{ $currency }}</span></div>
</td>
</tr>
@endforeach
<tr>
<td class="chart-box"><strong>UBICACIONES · PARTICIPACIÓN DE CONVERSIONES</strong>
@if($locationSum > 0)<table><tbody>@foreach($locationTotals as $index => $location)@php $percent = $location['value'] / $locationSum * 100; $color = $pieColors[$index % count($pieColors)]; @endphp
<tr class="share-row"><td style="width:36%"><span style="color:{{ $color }}">■</span> {{ $location['name'] }}</td><td style="width:48%"><div class="share-track"><div class="share-fill" style="width:{{ $percent }}%;background:{{ $color }}"></div></div></td><td class="right">{{ number_format($percent,1,',','.') }}%</td><td class="right">{{ number_format($location['value'],0,',','.') }}</td></tr>@endforeach</tbody></table>
@else<p class="small">Sin datos de ubicación en este periodo.</p>@endif
</td><td class="chart-box"><strong>TIPOS DE CONVERSIÓN · PARTICIPACIÓN</strong>
@forelse($report['conversion_types'] as $item)<div class="share-row"><table style="margin:0"><tr><td style="width:34%">{{ $item['name'] }}</td><td style="width:44%"><div class="share-track"><div class="share-fill" style="width:{{ min(100,(float) $item['percent']) }}%;background:#8b35ff"></div></div></td><td class="right" style="width:12%">{{ number_format($item['percent'],1,',','.') }}%</td><td class="right" style="width:10%">{{ number_format($item['value'],0,',','.') }} {{ $item['currency'] }}</td></tr></table></div>@empty<p class="small">Sin datos de conversión en el periodo.</p>@endforelse
</td></tr></table>
<section class="section"><h2>Resumen total de campañas</h2><table><thead><tr><th>Campaña</th><th class="right">Conversiones</th><th class="right">Coste/conv.</th><th class="right">Inversión</th><th class="right">Impresiones</th><th class="right">Clics</th><th class="right">CTR</th></tr></thead><tbody>
@forelse($report['campaigns'] as $row)
<tr><td>{{ $row['name'] }}</td><td class="right">{{ number_format($row['conversions'],0,',','.') }}</td><td class="right">{{ $formatMoney($row['cost_per_conversion'],$row['currency']) }}</td><td class="right">{{ $formatMoney($row['cost'],$row['currency']) }}</td><td class="right">{{ number_format($row['impressions'],0,',','.') }}</td><td class="right">{{ number_format($row['clicks'],0,',','.') }}</td><td class="right">{{ number_format($row['ctr'],2,',','.') }}%</td></tr>
@empty
<tr><td colspan="7">Sin datos.</td></tr>
@endforelse
</tbody></table></section>
<section class="section"><h2>Resumen total de palabras clave</h2><table><thead><tr><th>Campaña</th><th>Palabra clave</th><th class="right">Conversiones</th><th class="right">Coste/conv.</th><th class="right">Inversión</th><th class="right">Impresiones</th><th class="right">Clics</th><th class="right">CTR</th></tr></thead><tbody>
@forelse($report['keywords'] as $row)
<tr><td>{{ $row['campaign'] }}</td><td>{{ $row['keyword'] }}</td><td class="right">{{ number_format($row['conversions'],0,',','.') }}</td><td class="right">{{ $formatMoney($row['cost_per_conversion'],$row['currency']) }}</td><td class="right">{{ $formatMoney($row['cost'],$row['currency']) }}</td><td class="right">{{ number_format($row['impressions'],0,',','.') }}</td><td class="right">{{ number_format($row['clicks'],0,',','.') }}</td><td class="right">{{ number_format($row['ctr'],2,',','.') }}%</td></tr>
@empty
<tr><td colspan="8">Sin datos.</td></tr>
@endforelse
</tbody></table></section>
<p class="footer"><strong>Cómo leer las variaciones:</strong> verde indica una variación positiva (aumento) y rojo una variación negativa (disminución); ↑ sube y ↓ baja. Una flecha → indica que no hubo cambio. Sin comparación significa que el periodo anterior no tuvo datos.</p>
<p class="footer">Reporte generado {{ now('America/Bogota')->format('d/m/Y H:i') }} · Los resultados se consultan desde las cuentas Google Ads asociadas a los clientes seleccionados.</p>
</body></html>
