<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 25px 28px; }
        body { font-family: DejaVu Sans, sans-serif; color: #262238; font-size: 8px; }
        .banner { background: #4c1977; color: #fff; padding: 16px 20px; border-radius: 9px; }
        .brand { font-size: 8px; letter-spacing: 2px; color: #e5d7f7; }
        .title { font-size: 19px; margin: 7px 0 5px; }
        .muted { color: #716a7c; }
        .client { margin-top: 14px; padding: 12px; border: 1px solid #ddd6e8; border-radius: 8px; page-break-inside: auto; }
        .client-title { color: #4c1977; margin: 0 0 8px; font-size: 14px; }
        .section-title { color: #4c1977; font-size: 11px; margin: 12px 0 5px; }
        table { width: 100%; border-collapse: collapse; margin-top: 6px; }
        th { background: #711de2; color: #fff; text-align: left; padding: 5px; }
        td { padding: 5px; border-bottom: 1px solid #e6e1eb; }
        .currency-card { background: #f3eff8; padding: 8px; border-radius: 6px; width: 50%; }
        .value { font-size: 13px; font-weight: bold; margin-top: 3px; }
        .bar-bg { width: 100%; background: #e8e3ef; height: 7px; border-radius: 4px; }
        .bar { background: #20bfc1; height: 7px; border-radius: 4px; }
        .percent { color: #4c1977; font-weight: bold; white-space: nowrap; }
        .shared { background: #fff6dd; padding: 8px; margin-top: 9px; }
        .note { color: #777; font-size: 7px; margin-top: 10px; }
        .campaign-row { page-break-inside: avoid; }
    </style>
</head>
<body>
    <header class="banner"><div class="brand">LEADSQUALITY · REPORTE DE MARKETING</div><h1 class="title">PRESUPUESTO E INVERSIÓN · POR CLIENTE</h1><div>{{ \Illuminate\Support\Carbon::parse($report['from'])->format('d/m/Y') }} — {{ \Illuminate\Support\Carbon::parse($report['to'])->format('d/m/Y') }}</div></header>

    @foreach($report['customers'] as $customer)
        <section class="client">
            <h2 class="client-title">{{ $customer['name'] }} · Moneda base {{ $customer['currency'] }}</h2>
            <h3 class="section-title">Vista general</h3>
            @foreach($customer['overview_by_currency'] as $summary)
                <table><tr>
                    <td class="currency-card"><div class="muted">Presupuesto · {{ $summary['currency'] }}</div><div class="value">{{ number_format($summary['budget'], 2, ',', '.') }} {{ $summary['currency'] }}</div></td>
                    <td class="currency-card"><div class="muted">Inversión · {{ $summary['currency'] }}</div><div class="value">{{ number_format($summary['spend'], 2, ',', '.') }} {{ $summary['currency'] }}</div></td>
                </tr></table>
            @endforeach

            <h3 class="section-title">Comparación por plataforma</h3>
            <table><thead><tr><th>Plataforma</th><th>Presupuesto</th><th>Inversión del periodo</th><th>Participación inversión</th><th>Ejecución presupuesto</th></tr></thead><tbody>
                @foreach($customer['budgets'] as $budget)
                    <tr><td>{{ $budget['platform'] === 'meta' ? 'Meta Ads' : 'Google Ads' }} · {{ $budget['currency'] }}</td><td>{{ number_format($budget['amount'], 2, ',', '.') }}</td><td>{{ $budget['spend'] === null ? 'No comparable / tasa no disponible' : number_format($budget['spend'], 2, ',', '.') }}</td><td><div class="bar-bg"><div class="bar" style="width:{{ min(100, max(0, $budget['spend_share_percent'])) }}%"></div></div><span class="percent">{{ number_format($budget['spend_share_percent'], 1, ',', '.') }}%</span></td><td><div class="bar-bg"><div class="bar" style="width:{{ min(100, max(0, $budget['execution_percent'] ?? 0)) }}%"></div></div><span class="percent">{{ $budget['execution_percent'] === null ? '—' : number_format($budget['execution_percent'], 1, ',', '.') . '%' }}</span></td></tr>
                @endforeach
            </tbody></table>

            @foreach(['meta' => 'META ADS', 'google' => 'GOOGLE ADS'] as $platform => $platformName)
                @php($accounts = collect($customer['accounts'])->where('platform', $platform))
                <h3 class="section-title">Campañas · {{ $platformName }}</h3>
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
            @endforeach

            @if($customer['shared_accounts'])
                <div class="shared"><strong>Cuentas compartidas</strong><div class="muted">Se consultan una sola vez y no se atribuyen al total individual del cliente.</div>
                    @foreach($customer['shared_accounts'] as $account)<p>{{ strtoupper($account['platform']) }} · {{ $account['label'] }} · {{ number_format($account['spend'], 2, ',', '.') }} {{ $account['currency'] }} @if(!empty($account['error'])) · {{ $account['error'] }} @endif</p>@endforeach
                </div>
            @endif
        </section>
    @endforeach

    <p class="note">Los porcentajes se calculan por moneda. Las conversiones activadas son aproximadas y usan tasas de referencia de Frankfurter. {{ $report['generated_at'] }}</p>
</body>
</html>
