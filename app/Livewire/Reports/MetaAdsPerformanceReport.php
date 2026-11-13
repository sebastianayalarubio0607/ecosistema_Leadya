<?php

namespace App\Livewire\Reports;

use App\Http\Services\Reports\MetaAdsPerformanceReportService;
use App\Jobs\BuildMetaAdsPerformanceReportJob;
use App\Models\Customer;
use App\Services\AccessControl\PermissionCatalog;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('layouts.app')]
class MetaAdsPerformanceReport extends Component
{
    #[Url] public string $dateFrom = '';
    #[Url] public string $dateTo = '';
    #[Url] public array $customerIds = [];
    #[Url] public string $currencyFilter = 'all';
    #[Url] public string $campaignFilter = 'all';
    #[Url] public array $conversionTypeFilter = [];
    #[Locked] public ?array $report = null;
    #[Locked] public string $reportState = 'idle';
    #[Locked] public bool $isRefreshing = false;
    #[Locked] public string $refreshQueueState = 'idle';
    #[Locked] public string $refreshMessage = '';
    #[Locked] public int $refreshStartedAt = 0;
    #[Locked] public array $appliedCustomerIds = [];
    #[Locked] public ?string $resultKey = null;
    #[Locked] public ?string $statusKey = null;

    public function mount(): void
    {
        $this->checkPermission('ver');
        $this->dateFrom = $this->dateFrom ?: now('America/Bogota')->subDay()->startOfMonth()->toDateString();
        $this->dateTo = $this->dateTo ?: now('America/Bogota')->subDay()->toDateString();
        $this->customerIds = array_values(array_unique(array_map('intval', $this->customerIds ?: Auth::user()->accessibleCustomerIds())));
        abort_unless(array_diff($this->customerIds, Auth::user()->accessibleCustomerIds()) === [], 403);
        $this->appliedCustomerIds = $this->customerIds;
        $keys = MetaAdsPerformanceReportService::reportKeys($this->customerIds, $this->dateFrom, $this->dateTo);
        $this->resultKey = $keys['result'];
        $this->statusKey = $keys['status'];
        $this->loadCachedReport();
    }

    public function refreshStatus(): void
    {
        $this->checkPermission('ver');
        abort_unless(array_diff($this->appliedCustomerIds, Auth::user()->accessibleCustomerIds()) === [], 403);
        $status = $this->statusKey ? Cache::get($this->statusKey) : null;
        if (!$status) {
            if ($this->isRefreshing && now()->timestamp - $this->refreshStartedAt > 180) {
                $this->isRefreshing = false;
                $this->refreshQueueState = 'stalled';
                $this->addError('report', 'La actualización no llegó a la cola reportes en 3 minutos. Verifica que el worker esté activo.');
            } else {
                $this->reportState = $this->isRefreshing ? 'queued' : 'stalled';
                $this->refreshQueueState = $this->isRefreshing ? 'queued' : 'stalled';
            }
            return;
        }
        $state = $status['state'] ?? 'stalled';
        if ($state === 'ready') {
            $this->loadCachedReport();
            if ($this->isRefreshing) $this->refreshMessage = 'Datos y gráficas actualizados desde Meta Ads.';
            $this->isRefreshing = false;
            $this->refreshQueueState = 'ready';
            $this->dispatchChartUpdate();
        } elseif ($state === 'failed') {
            $this->reportState = 'failed';
            $this->isRefreshing = false;
            $this->refreshQueueState = 'failed';
            $this->addError('report', 'No se pudieron consultar los datos de Meta Ads. Verifica el token y los permisos de Insights.');
        } else {
            $this->reportState = $state;
            $this->refreshQueueState = $state;
        }
    }

    public function updated($property): void
    {
        if (in_array($property, ['currencyFilter', 'campaignFilter'], true) || str_starts_with((string) $property, 'conversionTypeFilter')) {
            $this->refreshMessage = '';
            $this->dispatchChartUpdate();
        }
    }

    public function selectAllConversionTypes(): void
    {
        $this->conversionTypeFilter = [];
        $this->refreshMessage = '';
        $this->dispatchChartUpdate();
    }

    public function refreshFromMeta(): void
    {
        $this->checkPermission('ver');
        abort_unless($this->report && $this->reportState === 'ready', 422, 'El reporte debe estar listo antes de actualizarlo.');
        abort_unless(!$this->isRefreshing, 409, 'Ya hay una consulta de Meta Ads en proceso.');
        abort_unless(array_diff($this->appliedCustomerIds, Auth::user()->accessibleCustomerIds()) === [], 403);
        $keys = MetaAdsPerformanceReportService::reportKeys($this->appliedCustomerIds, $this->report['from'], $this->report['to']);
        $this->resultKey = $keys['result'];
        $this->statusKey = $keys['status'];
        Cache::put($this->statusKey, ['state' => 'queued', 'queued_at' => now()->timestamp], now()->addMinutes(30));
        $this->isRefreshing = true;
        $this->refreshQueueState = 'queued';
        $this->refreshStartedAt = now()->timestamp;
        $this->refreshMessage = '';
        $this->resetErrorBag('report');
        try {
            BuildMetaAdsPerformanceReportJob::dispatch($this->appliedCustomerIds, $this->report['from'], $this->report['to'], $this->resultKey, $this->statusKey);
        } catch (\Throwable $exception) {
            report($exception);
            $this->isRefreshing = false;
            $this->refreshQueueState = 'failed';
            $this->addError('report', 'No se pudo iniciar la consulta de Meta Ads. Verifica el worker de la cola reportes.');
        }
    }

    public function downloadPdf()
    {
        $this->checkPermission('descargar_pdf');
        abort_unless(!$this->isRefreshing && $this->report && $this->reportState === 'ready', 422, 'Espera a que termine la consulta de Meta Ads antes de descargar el PDF.');
        abort_unless(array_diff($this->appliedCustomerIds, Auth::user()->accessibleCustomerIds()) === [], 403);
        $customers = Customer::query()->whereKey($this->appliedCustomerIds)->orderBy('name')->get(['id', 'name']);
        $binary = Pdf::loadView('reports.meta-ads-performance-pdf', ['report' => $this->filteredReport(), 'customers' => $customers])->setPaper('a4', 'landscape')->output();
        return response()->streamDownload(static function () use ($binary): void { echo $binary; }, 'reporte-meta-ads-'.$this->dateFrom.'-'.$this->dateTo.'.pdf', ['Content-Type' => 'application/pdf']);
    }

    public function render()
    {
        $this->checkPermission('ver');
        $report = $this->filteredReport();
        $currencies = array_keys($this->report['days'] ?? []);
        $campaigns = collect($this->report['campaigns'] ?? [])->when($this->currencyFilter !== 'all', fn ($rows) => $rows->where('currency', $this->currencyFilter))
            ->map(fn ($row) => ['filter_id' => $row['filter_id'], 'name' => $row['name']])->unique('filter_id')->values()->all();
        if ($this->campaignFilter !== 'all' && !collect($campaigns)->contains('filter_id', $this->campaignFilter)) $this->campaignFilter = 'all';
        $availableTypes = $this->availableConversionTypeNames();
        $this->conversionTypeFilter = array_values(array_intersect($this->conversionTypeFilter, $availableTypes));
        return view('livewire.reports.meta-ads-performance-report', [
            'customers' => Customer::query()->whereKey(Auth::user()->accessibleCustomerIds())->orderBy('name')->get(['id', 'name']),
            'canDownload' => Auth::user()->hasPermission(PermissionCatalog::PREFIX.'.reportes_meta_ads.descargar_pdf'),
            'displayReport' => $report, 'availableCurrencies' => $currencies, 'availableCampaigns' => $campaigns,
            'availableConversionTypes' => $availableTypes,
        ]);
    }

    private function filteredReport(): ?array
    {
        if (!$this->report) return null;
        $report = $this->report;
        $currencies = array_keys($report['days'] ?? []);
        $currency = in_array($this->currencyFilter, $currencies, true) ? $this->currencyFilter : 'all';
        $currencyKeys = $currency === 'all' ? $currencies : [$currency];
        $campaignRows = collect($this->report['campaigns'] ?? [])->when($currency !== 'all', fn ($rows) => $rows->where('currency', $currency));
        $campaign = $campaignRows->contains('filter_id', $this->campaignFilter) ? $this->campaignFilter : 'all';
        $selectedTypes = array_values(array_intersect($this->conversionTypeFilter, $this->availableConversionTypeNames()));
        $filteredCampaigns = $campaignRows->when($campaign !== 'all', fn ($rows) => $rows->where('filter_id', $campaign))->values();
        if ($selectedTypes !== []) $filteredCampaigns = $filteredCampaigns->map(fn ($row) => $this->applyActionFilter($row, $selectedTypes))->filter(fn ($row) => $row['conversions'] > 0)->values();
        $report['campaigns'] = $filteredCampaigns->all();
        foreach (['ad_sets', 'ads'] as $table) {
            $report[$table] = collect($this->report[$table] ?? [])->when($currency !== 'all', fn ($rows) => $rows->where('currency', $currency))
                ->when($campaign !== 'all', fn ($rows) => $rows->where('campaign_filter_id', $campaign))
                ->map(fn ($row) => $selectedTypes !== [] ? $this->applyActionFilter($row, $selectedTypes) : $row)
                ->when($selectedTypes !== [], fn ($rows) => $rows->filter(fn ($row) => $row['conversions'] > 0))->values()->all();
        }
        $conversionTypes = [];
        foreach ($currencyKeys as $code) {
            $types = [];
            foreach ($filteredCampaigns as $campaignRow) {
                foreach (($campaignRow['action_totals'] ?? []) as $name => $value) $types[$name] = ($types[$name] ?? 0) + (float) $value;
            }
            if ($selectedTypes !== []) $types = array_intersect_key($types, array_flip($selectedTypes));
            $total = array_sum($types);
            foreach ($types as $name => $value) $conversionTypes[] = ['name' => $name, 'currency' => $code, 'value' => $value, 'percent' => $total > 0 ? round($value / $total * 100, 1) : 0];
        }
        $report['conversion_types'] = $conversionTypes;

        $days = []; $series = []; $unavailable = false;
        foreach ($currencyKeys as $code) {
            $ids = $campaign === 'all' ? $campaignRows->where('currency', $code)->pluck('filter_id')->all() : [$campaign];
            $daily = [];
            foreach ($ids as $campaignId) foreach (($this->report['campaign_days'][$code][$campaignId] ?? []) as $row) {
                $date = $row['date'];
                $daily[$date] ??= ['date' => $date, 'spend' => 0.0, 'conversions' => 0.0, 'clicks' => 0, 'impressions' => 0];
                foreach (['spend', 'conversions', 'clicks', 'impressions'] as $metric) $daily[$date][$metric] += $row[$metric] ?? 0;
                foreach (($this->report['conversion_type_days'][$code][$campaignId] ?? []) as $name => $byDate) {
                    if ($selectedTypes !== [] && !in_array($name, $selectedTypes, true)) continue;
                    $series[$code][$name][$date] = ($series[$code][$name][$date] ?? 0) + (float) ($byDate[$date] ?? 0);
                }
            }
            ksort($daily);
            $ordered = array_values($daily);
            $dateKeys = array_column($ordered, 'date');
            $actionValues = [];
            foreach ($series[$code] ?? [] as $name => $byDate) {
                $actionValues[$name] = array_map(fn ($date) => (float) ($byDate[$date] ?? 0), $dateKeys);
            }
            if ($selectedTypes === [] && $ordered !== []) {
                $residuals = [];
                foreach ($ordered as $index => $row) {
                    $sum = 0.0; foreach ($actionValues as $values) $sum += $values[$index] ?? 0;
                    $residuals[] = max(0.0, (float) $row['conversions'] - $sum);
                }
                if (array_sum($residuals) > 0) {
                    if ($actionValues === []) $unavailable = true;
                    else $actionValues['Otros / sin tipo'] = $residuals;
                }
            }
            $series[$code] = array_map(fn ($name, $values) => ['name' => $name, 'data' => $values], array_keys($actionValues), array_values($actionValues));
            $seriesTotal = array_fill(0, count($ordered), 0.0);
            foreach ($series[$code] as $line) foreach ($line['data'] as $i => $value) $seriesTotal[$i] += $value;
            if ($selectedTypes !== [] && array_sum($seriesTotal) === 0 && array_sum(array_column($ordered, 'conversions')) > 0) $unavailable = true;
            foreach ($ordered as $index => &$row) if ($selectedTypes !== []) $row['conversions'] = $seriesTotal[$index] ?? 0.0;
            unset($row);
            $days[$code] = $ordered;
        }
        $report['days'] = array_filter($days, fn ($rows) => $rows !== []);
        $report['conversion_series'] = $series;
        $report['view_filters'] = ['currency' => $currency, 'campaign' => $campaign === 'all' ? null : ($campaignRows->firstWhere('filter_id', $campaign)['name'] ?? null),
            'conversion_types' => $selectedTypes, 'daily_conversion_type_breakdown_unavailable' => $unavailable];
        $report['totals'] = $this->totalsFromCampaigns($filteredCampaigns->all());
        $report['customer_totals'] = $this->customerTotalsFromCampaigns($filteredCampaigns->all());
        return $report;
    }

    private function applyActionFilter(array $row, array $selectedTypes): array
    {
        $row['conversions'] = (float) collect($row['action_totals'] ?? [])->only($selectedTypes)->sum();
        $row['cost_per_conversion'] = $row['conversions'] > 0 ? (float) $row['spend'] / $row['conversions'] : 0.0;
        return $row;
    }

    private function availableConversionTypeNames(): array
    {
        if (!$this->report) return [];
        $currencies = array_keys($this->report['days'] ?? []);
        $currency = in_array($this->currencyFilter, $currencies, true) ? $this->currencyFilter : 'all';
        $currencyKeys = $currency === 'all' ? $currencies : [$currency];
        $campaignRows = collect($this->report['campaigns'] ?? [])->when($currency !== 'all', fn ($rows) => $rows->where('currency', $currency));
        $campaign = $campaignRows->contains('filter_id', $this->campaignFilter) ? $this->campaignFilter : 'all';
        $names = [];
        foreach ($currencyKeys as $code) {
            if ($campaign === 'all') $names = array_merge($names, collect($this->report['conversion_types'] ?? [])->where('currency', $code)->pluck('name')->all());
            else $names = array_merge($names, array_keys($this->report['action_totals'][$code][$campaign] ?? []));
        }
        return array_values(array_unique($names));
    }

    private function totalsFromCampaigns(array $campaigns): array
    {
        $byCurrency = [];
        foreach ($campaigns as $row) {
            $code = $row['currency'];
            $byCurrency[$code] ??= ['spend' => 0.0, 'conversions' => 0.0, 'clicks' => 0, 'impressions' => 0];
            foreach (array_keys($byCurrency[$code]) as $metric) $byCurrency[$code][$metric] += $row[$metric] ?? 0;
        }
        foreach ($byCurrency as &$row) {
            $row['cost_per_conversion'] = $row['conversions'] > 0 ? $row['spend'] / $row['conversions'] : 0.0;
            $row['cpc'] = $row['clicks'] > 0 ? $row['spend'] / $row['clicks'] : 0.0;
            $row['cpm'] = $row['impressions'] > 0 ? $row['spend'] / $row['impressions'] * 1000 : 0.0;
            $row['ctr'] = $row['impressions'] > 0 ? $row['clicks'] / $row['impressions'] * 100 : 0.0;
        }
        unset($row);
        return ['by_currency' => $byCurrency, 'conversions' => array_sum(array_column($byCurrency, 'conversions'))];
    }

    private function customerTotalsFromCampaigns(array $campaigns): array
    {
        $rows = [];
        foreach ($campaigns as $campaign) foreach ($campaign['customer_ids'] ?? [] as $customerId) {
            $key = $customerId.'|'.$campaign['currency'];
            $rows[$key] ??= ['customer_id' => $customerId, 'customer' => $campaign['customer_names'][$customerId] ?? 'Cliente', 'currency' => $campaign['currency'], 'spend' => 0.0, 'conversions' => 0.0, 'accounts_set' => [], 'shared_accounts_set' => []];
            $rows[$key]['spend'] += (float) $campaign['spend'];
            $rows[$key]['conversions'] += (float) $campaign['conversions'];
            $rows[$key]['accounts_set'][$campaign['account_id']] = true;
            if (count($campaign['customer_ids'] ?? []) > 1) $rows[$key]['shared_accounts_set'][$campaign['account_id']] = true;
        }
        return array_values(array_map(function ($row) {
            $row['accounts'] = count($row['accounts_set']); $row['shared_accounts'] = count($row['shared_accounts_set']);
            unset($row['accounts_set'], $row['shared_accounts_set']); return $row;
        }, $rows));
    }

    private function dispatchChartUpdate(): void
    {
        if (!$this->report || $this->reportState !== 'ready') return;
        $report = $this->filteredReport();
        $this->dispatch('meta-ads-performance-charts-updated', charts: [
            'days' => $report['days'] ?? [], 'conversionSeries' => $report['conversion_series'] ?? [],
        ]);
    }

    private function loadCachedReport(): void
    {
        $this->report = $this->resultKey ? Cache::get($this->resultKey) : null;
        if ($this->report) { $this->reportState = 'ready'; return; }
        $this->reportState = $this->statusKey ? (Cache::get($this->statusKey)['state'] ?? 'expired') : 'expired';
    }

    private function checkPermission(string $action): void
    {
        abort_unless(Auth::user()?->hasPermission(PermissionCatalog::PREFIX.'.reportes_meta_ads.'.$action), 403);
    }
}
