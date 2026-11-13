<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Reporte de tráfico de página</title>
    <style>
        @page { size: 1000px 2100px; margin: 34px 36px; }
        * { box-sizing: border-box; }
        body { margin: 0; color: #252235; font-family: DejaVu Sans, sans-serif; font-size: 9px; }
        .topline { border-bottom: 2px solid #7625d5; padding: 0 2px 12px; margin-bottom: 14px; }
        .topline table { width: 100%; border-collapse: collapse; }
        .topline td { vertical-align: middle; }
        .brand { width: 19%; color: #242b4c; font-size: 20px; font-weight: bold; }
        .brand span { color: #8629d8; }
        .report-name { width: 44%; color: #7625d5; font-size: 12px; line-height: 1.25; text-transform: uppercase; letter-spacing: 1px; }
        .customer-brand { width: 37%; text-align: right; color: #fff; }
        .customer-brand span { display: inline-block; max-width: 100%; background: #252525; padding: 7px 10px; font-size: 9px; font-weight: bold; overflow-wrap: anywhere; }
        .hero-image { display: block; width: 100%; height: 310px; object-fit: cover; }
        .period-row { text-align: right; margin: 9px 0 18px; }
        .date { display: inline-block; min-width: 255px; padding: 7px 11px; color: #625c6a; border: 1px solid #7625d5; font-size: 8px; text-align: left; }
        .panel { border: 1px solid #dedbe4; border-radius: 7px; padding: 13px 15px; margin-bottom: 14px; page-break-inside: avoid; }
        .panel-title { color: #282433; font-size: 12px; font-weight: bold; margin: 0 0 4px; text-transform: uppercase; }
        .panel-subtitle { color: #76717f; font-size: 8px; margin-bottom: 10px; }
        .split { width: 100%; border-collapse: separate; border-spacing: 9px 0; margin: 0 -9px; }
        .split > tbody > tr > td { width: 50%; vertical-align: top; }
        .channels > tbody > tr > td:first-child { width: 44%; }
        .channels > tbody > tr > td:last-child { width: 56%; }
        table.data { border-collapse: collapse; width: 100%; font-size: 8px; }
        .data th { background: #7625d5; color: #fff; text-align: left; padding: 6px; }
        .data td { border-bottom: 1px solid #e7e4ea; padding: 5px 6px; vertical-align: top; }
        .data tr:nth-child(even) td { background: #f7f6f8; }
        .right { text-align: right !important; }
        .total td { background: #eee8f4 !important; color: #54217d; font-weight: bold; }
        .trend-image { display: block; width: 100%; height: auto; }
        .city-chart { display: block; width: 290px; height: 290px; margin: 0 auto; }
        .city-legend { width: 100%; border-collapse: collapse; font-size: 8px; }
        .city-legend td { padding: 4px 3px; color: #625c6a; }
        .chart-legend { width: 100%; border-collapse: collapse; margin-top: 7px; font-size: 7px; }
        .chart-legend td { width: 50%; padding: 3px 5px; color: #625c6a; }
        .dot { display: inline-block; width: 7px; height: 7px; border-radius: 50%; margin-right: 4px; }
        .bar-label { width: 20%; color: #585263; }
        .bar-cell { width: 65%; }
        .bar-number { width: 15%; text-align: right; color: #514b5b; }
        .bar-bg { background: #eeeaf2; height: 10px; width: 100%; }
        .bar { height: 10px; background: #7625d5; }
        .bar.new { background: #36b998; margin-top: 3px; }
        .small { font-size: 7px; overflow-wrap: anywhere; }
        .footer { color: #77717f; border-top: 1px solid #e4e0e8; font-size: 7px; margin-top: 12px; padding-top: 8px; }
    </style>
</head>
<body>
@php
    $palette = ['#7625d5', '#10b7c9', '#ef5b8d', '#ffad32', '#55b65f', '#4c69d8', '#e375b6', '#24a8a2', '#9a6ce0', '#7f8d32'];
    $channels = $report['channels'] ?? [];
    $days = $report['days'] ?? [];
    $cities = $report['cities'] ?? [];
    $pages = array_slice($report['pages'] ?? [], 0, 15);
    $comparisonMaximum = max(1, ...array_map(fn ($channel) => max($channel['users'], $channel['new_users']), $channels ?: [['users' => 0, 'new_users' => 0]]));
    $customerNames = $customers->pluck('name')->join(', ');
    $heroImage = base64_encode(file_get_contents(public_path('images/report-traffic-banner.jpg')));

    $lineSvg = '<svg xmlns="http://www.w3.org/2000/svg" width="700" height="250" viewBox="0 0 700 250"><rect width="700" height="250" fill="#fff"/>';
    $lineLeft = 42; $lineRight = 685; $lineTop = 24; $lineBottom = 202;
    $dailyMax = max(1, ...array_map(fn ($day) => max($day['channels'] ?: [0]), $days ?: [['channels' => [0]]]));
    foreach (range(0, 4) as $tick) {
        $y = $lineTop + ($tick * ($lineBottom - $lineTop) / 4);
        $tickValue = (int) round($dailyMax * (4 - $tick) / 4);
        $lineSvg .= '<line x1="'.$lineLeft.'" y1="'.$y.'" x2="'.$lineRight.'" y2="'.$y.'" stroke="#d8d8dc" stroke-width="1"/>';
        $lineSvg .= '<text x="'.$lineLeft.'" y="'.($y - 3).'" fill="#5d5963" font-size="9" text-anchor="end">'.number_format($tickValue, 0, ',', '.').'</text>';
    }
    foreach ($channels as $channelIndex => $channel) {
        $points = [];
        foreach ($days as $dayIndex => $day) {
            $x = count($days) <= 1 ? ($lineLeft + $lineRight) / 2 : $lineLeft + ($dayIndex * ($lineRight - $lineLeft) / (count($days) - 1));
            $y = $lineBottom - (($day['channels'][$channelIndex] ?? 0) / $dailyMax) * ($lineBottom - $lineTop);
            $points[] = round($x, 1).','.round($y, 1);
        }
        if ($points) $lineSvg .= '<polyline points="'.implode(' ', $points).'" fill="none" stroke="'.$palette[$channelIndex % count($palette)].'" stroke-width="2.6" stroke-linejoin="round" stroke-linecap="round"/>';
    }
    foreach ($days as $dayIndex => $day) {
        if ($dayIndex === 0 || $dayIndex === count($days) - 1 || $dayIndex % max(1, (int) ceil(count($days) / 7)) === 0) {
            $x = count($days) <= 1 ? ($lineLeft + $lineRight) / 2 : $lineLeft + ($dayIndex * ($lineRight - $lineLeft) / (count($days) - 1));
            $label = htmlspecialchars($day['label'], ENT_QUOTES, 'UTF-8');
            $lineSvg .= '<text x="'.$x.'" y="224" fill="#5d5963" font-size="9" text-anchor="middle">'.$label.'</text>';
        }
    }
    $lineSvg .= '</svg>';
    $lineChart = 'data:image/svg+xml;base64,'.base64_encode($lineSvg);

    $donutSvg = '<svg xmlns="http://www.w3.org/2000/svg" width="290" height="290" viewBox="0 0 220 220"><circle cx="110" cy="110" r="72" fill="none" stroke="#eeeaf2" stroke-width="42"/>';
    $circumference = 2 * pi() * 72;
    $cityOffset = 0;
    foreach ($cities as $index => $city) {
        $segmentLength = max(0, min($circumference, (float) $city['percent'] / 100 * $circumference));
        $donutSvg .= '<circle cx="110" cy="110" r="72" fill="none" stroke="'.$palette[$index % count($palette)].'" stroke-width="42" stroke-dasharray="'.round($segmentLength, 3).' '.round($circumference - $segmentLength, 3).'" stroke-dashoffset="'.round(-$cityOffset, 3).'" transform="rotate(-90 110 110)"/>';
        $cityOffset += $segmentLength;
    }
    $donutSvg .= '<circle cx="110" cy="110" r="48" fill="#fff"/><text x="110" y="103" fill="#5d5963" font-family="DejaVu Sans" font-size="10" text-anchor="middle">Usuarios</text><text x="110" y="127" fill="#252235" font-family="DejaVu Sans" font-size="18" font-weight="bold" text-anchor="middle">'.number_format($report['totals']['city_users'] ?? 0, 0, ',', '.').'</text></svg>';
    $cityChart = 'data:image/svg+xml;base64,'.base64_encode($donutSvg);
@endphp
    <div class="topline"><table><tr>
        <td class="brand">Leads<span>Ya</span></td>
        <td class="report-name">Reporte de marketing<br><strong>Página web</strong></td>
        <td class="customer-brand"><span>{{ $customerNames }}</span></td>
    </tr></table></div>

    <img class="hero-image" src="data:image/jpeg;base64,{{ $heroImage }}" alt="Análisis de tráfico web">
    <div class="period-row"><span class="date">{{ \Illuminate\Support\Carbon::parse($dateFrom)->format('j M Y') }} - {{ \Illuminate\Support\Carbon::parse($dateTo)->format('j M Y') }}</span></div>

    <div class="panel">
        <h2 class="panel-title">Total de usuarios por canal</h2>
        <div class="panel-subtitle">Cantidad de usuarios por canal y tendencia diaria durante el periodo seleccionado.</div>
        <table class="split channels"><tr>
            <td>
                <table class="data"><thead><tr><th>Canales</th><th class="right">Total de usuarios</th><th class="right">% Δ</th></tr></thead><tbody>
                    @forelse($channels as $channel)
                        <tr><td>{{ $channel['name'] }}</td><td class="right">{{ number_format($channel['users'], 0, ',', '.') }}</td><td class="right">{{ $channel['change_percent'] === null ? '—' : number_format($channel['change_percent'], 1, ',', '.').'%' }}</td></tr>
                    @empty<tr><td colspan="3">No hay datos de canales.</td></tr>@endforelse
                    <tr class="total"><td>Total</td><td class="right">{{ number_format($report['totals']['users'], 0, ',', '.') }}</td><td class="right">—</td></tr>
                </tbody></table>
            </td>
            <td>
                @if($days && $channels)
                    <img class="trend-image" src="{{ $lineChart }}" alt="Tendencia diaria de usuarios por canal">
                    <table class="chart-legend"><tr>
                        @foreach($channels as $index => $channel)
                            <td><span class="dot" style="background:{{ $palette[$index % count($palette)] }}"></span>{{ $channel['name'] }}</td>
                            @if($index % 2 === 1)</tr><tr>@endif
                        @endforeach
                    </tr></table>
                @else
                    <div class="panel-subtitle">Sin actividad diaria para mostrar en el periodo.</div>
                @endif
            </td>
        </tr></table>
    </div>

    <div class="panel">
        <h2 class="panel-title">Porcentaje total de usuarios por ciudad</h2>
        <div class="panel-subtitle">Distribución de usuarios por ciudad durante el periodo seleccionado.</div>
        @if($cities)
            <table class="split"><tr>
                <td style="vertical-align:middle"><img class="city-chart" src="{{ $cityChart }}" alt="Porcentaje de usuarios por ciudad"></td>
                <td style="vertical-align:middle">
                    <table class="city-legend"><tbody>
                        @foreach($cities as $index => $city)
                            <tr><td><span class="dot" style="background:{{ $palette[$index % count($palette)] }}"></span>{{ $city['name'] }}</td><td class="right">{{ number_format($city['percent'], 1, ',', '.') }}%</td></tr>
                        @endforeach
                    </tbody></table>
                </td>
            </tr></table>
        @else
            <div class="panel-subtitle">Google Analytics no devolvió usuarios con ciudad identificada.</div>
        @endif
    </div>

    <div class="panel">
        <h2 class="panel-title">Usuarios nuevos vs. total de usuarios</h2>
        <div class="panel-subtitle">Comparativo por canal durante el periodo seleccionado.</div>
        @if($channels)
            <table class="data">
                @foreach($channels as $channel)
                    <tr>
                        <td class="bar-label">{{ $channel['name'] }}</td>
                        <td class="bar-cell"><div class="bar-bg"><div class="bar" style="width:{{ min(100, $channel['users'] / $comparisonMaximum * 100) }}%"></div></div><div class="bar-bg" style="margin-top:3px"><div class="bar new" style="width:{{ min(100, $channel['new_users'] / $comparisonMaximum * 100) }}%"></div></div></td>
                        <td class="bar-number">{{ number_format($channel['users'], 0, ',', '.') }} / {{ number_format($channel['new_users'], 0, ',', '.') }}</td>
                    </tr>
                @endforeach
            </table>
            <div class="panel-subtitle" style="margin:8px 0 0"><span class="dot" style="background:#7625d5"></span>Total de usuarios &nbsp;&nbsp; <span class="dot" style="background:#36b998"></span>Usuarios nuevos</div>
        @else
            <div class="panel-subtitle">No hay canales con datos para comparar.</div>
        @endif
    </div>

    <div class="panel">
        <h2 class="panel-title">Páginas más visitadas del website</h2>
        <div class="panel-subtitle">Ordenadas por usuarios · Se muestran hasta las primeras 15 páginas.</div>
        <table class="data"><thead><tr><th style="width:5%">#</th><th style="width:30%">Título de la página</th><th>URL de la página</th><th class="right" style="width:15%">Total de usuarios</th></tr></thead><tbody>
            @forelse($pages as $index => $page)<tr><td>{{ $index + 1 }}</td><td>{{ $page['title'] }}</td><td class="small">{{ $page['url'] }}</td><td class="right">{{ number_format($page['users'], 0, ',', '.') }}</td></tr>
            @empty<tr><td colspan="4">No hay datos de páginas para este periodo.</td></tr>@endforelse
        </tbody></table>
    </div>

    <div class="footer">Reporte generado con Google Analytics 4 · Los usuarios se agregan por propiedad GA4 asignada; Analytics no permite deduplicarlos entre propiedades. · Periodo consultado: {{ \Illuminate\Support\Carbon::parse($dateFrom)->format('d/m/Y') }} al {{ \Illuminate\Support\Carbon::parse($dateTo)->format('d/m/Y') }}</div>
</body>
</html>
