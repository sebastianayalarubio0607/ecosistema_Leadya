<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 26px 30px; }
        body { font-family: DejaVu Sans, sans-serif; color: #262238; font-size: 9px; }
        .banner { background: #4c1977; color: #fff; padding: 17px 21px; border-radius: 9px; }
        .brand { font-size: 8px; letter-spacing: 2px; color: #e5d7f7; }
        .title { font-size: 20px; margin: 7px 0 5px; }
        .muted { color: #716a7c; }
        .section { margin-top: 14px; padding: 12px; border: 1px solid #ddd6e8; border-radius: 8px; }
        .section h2 { font-size: 13px; margin: 0 0 4px; color: #4c1977; }
        .section p { margin: 3px 0 8px; }
        .cards { width: 100%; border-spacing: 7px; margin: 3px -7px; }
        .card { width: 50%; background: #f3eff8; padding: 10px 12px; border-radius: 7px; }
        .value { font-size: 16px; font-weight: bold; margin-top: 4px; color: #2d2440; }
        table { width: 100%; border-collapse: collapse; margin-top: 7px; }
        th { background: #711de2; color: #fff; text-align: left; padding: 6px; }
        td { padding: 5px 6px; border-bottom: 1px solid #e6e1eb; }
        .platform { font-weight: bold; color: #4c1977; }
        .bar-bg { width: 100%; background: #e8e3ef; height: 8px; border-radius: 5px; }
        .bar { background: #8b35ff; height: 8px; border-radius: 5px; }
        .spend-bar { background: #20bfc1; height: 8px; border-radius: 5px; }
        .percent { white-space: nowrap; font-weight: bold; color: #4c1977; }
        .platform-section { page-break-inside: auto; }
        .campaign-row { page-break-inside: avoid; }
        .note { font-size: 7px; color: #777; margin-top: 12px; }
    </style>
</head>
<body>
    <header class="banner">
        <div class="brand">LEADSQUALITY · REPORTE DE MARKETING</div>
        <h1 class="title">PRESUPUESTO E INVERSIÓN · GENERAL</h1>
        <div>{{ \Illuminate\Support\Carbon::parse($report['from'])->format('d/m/Y') }} — {{ \Illuminate\Support\Carbon::parse($report['to'])->format('d/m/Y') }} · {{ count($report['customers']) }} clientes · Presupuesto agregado por mes: {{ collect($report['months'])->map(fn($m) => \Illuminate\Support\Carbon::parse($m)->format('m/Y'))->join(', ') }}</div>
    </header>

    <section class="section">
        <h2>Resumen general</h2>
        <p class="muted">Presupuesto mensual acumulado e inversión del periodo, separados por moneda.</p>
        @foreach($report['overview_by_currency'] as $summary)
            <table class="cards"><tr>
                <td class="card"><div class="muted">Presupuesto · {{ $summary['currency'] }}</div><div class="value">{{ number_format($summary['budget'], 2, ',', '.') }} {{ $summary['currency'] }}</div></td>
                <td class="card"><div class="muted">Inversión · {{ $summary['currency'] }}</div><div class="value">{{ number_format($summary['spend'], 2, ',', '.') }} {{ $summary['currency'] }}</div></td>
            </tr></table>
            <div class="muted">Ejecución del presupuesto: <strong class="percent">{{ $summary['execution_percent'] === null ? 'Sin presupuesto configurado' : number_format($summary['execution_percent'], 1, ',', '.') . '%' }}</strong></div>
            <table><thead><tr><th>Plataforma</th><th>Presupuesto</th><th>Inversión</th><th>Participación inversión</th><th>Ejecución presupuesto</th></tr></thead><tbody>
                @foreach($report['platform_currency_rows'] as $row)
                    @if($row['currency'] === $summary['currency'])
                        <tr>
                            <td class="platform">{{ $row['name'] }}</td>
                            <td>{{ number_format($row['budget'], 2, ',', '.') }} {{ $row['currency'] }} <span class="muted">({{ number_format($row['budget_share_percent'], 1, ',', '.') }}%)</span></td>
                            <td>{{ number_format($row['spend'], 2, ',', '.') }} {{ $row['currency'] }}</td>
                            <td><div class="bar-bg"><div class="spend-bar" style="width:{{ min(100, max(0, $row['spend_share_percent'])) }}%"></div></div><span class="percent">{{ number_format($row['spend_share_percent'], 1, ',', '.') }}%</span></td>
                            <td><div class="bar-bg"><div class="bar" style="width:{{ min(100, max(0, $row['execution_percent'] ?? 0)) }}%"></div></div><span class="percent">{{ $row['execution_percent'] === null ? '—' : number_format($row['execution_percent'], 1, ',', '.') . '%' }}</span></td>
                        </tr>
                    @endif
                @endforeach
            </tbody></table>
        @endforeach
    </section>

    @foreach(['meta' => 'META ADS', 'google' => 'GOOGLE ADS'] as $platform => $platformName)
        @php($accounts = collect($report['accounts'])->where('platform', $platform))
        <section class="section platform-section">
            <h2>Inversión por campaña · {{ $platformName }}</h2>
            <p class="muted">Detalle de las cuentas asociadas a los clientes incluidos en los filtros.</p>
            <table><thead><tr><th>Cuenta</th><th>Campaña</th><th>Presupuesto Ads</th><th>Inversión</th><th>Conversiones</th><th>Moneda</th></tr></thead><tbody>
                @forelse($accounts as $account)
                    @forelse($account['campaigns'] as $campaign)
                        <tr class="campaign-row"><td>{{ $account['label'] }}</td><td>{{ $campaign['name'] }}</td><td>{{ isset($campaign['budget']) ? number_format($campaign['budget'], 2, ',', '.') . ' · ' . ($campaign['budget_period'] ?? '') : '—' }}</td><td>{{ number_format($campaign['spend'], 2, ',', '.') }}</td><td>{{ number_format($campaign['conversions'], 0, ',', '.') }}</td><td>{{ $account['currency'] }}</td></tr>
                    @empty
                        <tr><td>{{ $account['label'] }}</td><td colspan="5">{{ $account['error'] ?? 'Sin campañas con inversión en el periodo.' }}</td></tr>
                    @endforelse
                @empty
                    <tr><td colspan="6">No hay cuentas asociadas de esta plataforma.</td></tr>
                @endforelse
            </tbody></table>
        </section>
    @endforeach

    @if(collect($report['accounts'])->contains(fn($account) => !empty($account['conversions'])))
        <section class="section"><h2>Conversión aproximada de monedas</h2><table><thead><tr><th>Cuenta</th><th>Importe original</th><th>Operación</th><th>Importe convertido</th><th>Fuente y fecha</th></tr></thead><tbody>
            @foreach($report['accounts'] as $account)@foreach(($account['conversions'] ?? []) as $target => $fx)
                <tr><td>{{ $account['label'] }}</td><td>{{ number_format($account['spend'], 2, ',', '.') }} {{ $account['currency'] }}</td><td>{{ $fx['rate'] ? '× ' . $fx['rate'] : '—' }}</td><td>{{ $fx['amount'] === null ? '—' : number_format($fx['amount'], 2, ',', '.') . ' ' . $target }}</td><td>{{ $fx['source'] }} · {{ $fx['date'] }}</td></tr>
            @endforeach @endforeach
        </tbody></table></section>
    @endif

    <p class="note">Las cuentas compartidas se consultan una sola vez y no se duplican en los totales. Los porcentajes se calculan dentro de cada moneda. {{ $report['generated_at'] }}</p>
</body>
</html>
