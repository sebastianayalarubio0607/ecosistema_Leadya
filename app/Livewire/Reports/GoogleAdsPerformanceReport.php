<?php

namespace App\Livewire\Reports;

use App\Jobs\BuildGoogleAdsPerformanceReportJob;
use App\Http\Services\Reports\GoogleAdsPerformanceReportService;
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
class GoogleAdsPerformanceReport extends Component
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
        $keys = GoogleAdsPerformanceReportService::reportKeys($this->customerIds, $this->dateFrom, $this->dateTo);
        $this->resultKey = $keys['result']; $this->statusKey = $keys['status'];
        $this->loadCachedReport();
    }

    public function refreshStatus(): void
    {
        $this->checkPermission('ver');
        abort_unless(array_diff($this->appliedCustomerIds, Auth::user()->accessibleCustomerIds()) === [], 403);
        $status = $this->statusKey ? Cache::get($this->statusKey) : null;
        if ($this->isRefreshing) {
            if (!$status) {
                if (now()->timestamp - $this->refreshStartedAt > 180) {
                    $this->isRefreshing = false;
                    $this->refreshQueueState = 'stalled';
                    $this->addError('report', 'La actualización no llegó a la cola reportes en 3 minutos. Verifica que el worker esté activo.');
                } else {
                    $this->refreshQueueState = 'queued';
                }
                return;
            }

            $this->refreshQueueState = $status['state'] ?? 'stalled';
            if ($this->refreshQueueState === 'ready') {
                $this->loadCachedReport();
                $this->isRefreshing = false;
                $this->refreshMessage = 'Datos y gráficas actualizados desde Google Ads.';
                $this->dispatchChartUpdate();
            } elseif ($this->refreshQueueState === 'failed') {
                $this->isRefreshing = false;
                $this->addError('report', 'No se pudieron actualizar los datos desde Google Ads. Revisa el estado de la cola reportes y los permisos de la cuenta.');
            }

            return;
        }

        if (!$status) { $this->reportState = 'stalled'; return; }
        $this->reportState = $status['state'] ?? 'stalled';
        if ($this->reportState === 'ready') $this->loadCachedReport();
        if ($this->reportState === 'failed') $this->addError('report', 'Falló la consulta de Google Ads. Revisa la cuenta, la credencial y sus permisos; luego vuelve a buscar los filtros en Reportes.');
    }

    public function selectAllConversionTypes(): void
    {
        $this->conversionTypeFilter = [];
        $this->refreshMessage = '';
        $this->dispatchChartUpdate();
    }

    public function updated($property): void
    {
        if (in_array($property, ['currencyFilter', 'campaignFilter'], true) || str_starts_with((string) $property, 'conversionTypeFilter')) {
            $this->refreshMessage = '';
            $this->dispatchChartUpdate();
        }
    }

    /** Refresh the complete Google Ads snapshot for the report's customer and date selection. */
    public function refreshFromGoogleAds(): void
    {
        $this->checkPermission('ver');
        abort_unless($this->report && $this->reportState === 'ready', 422, 'El reporte debe estar listo antes de actualizarlo.');
        abort_unless(!$this->isRefreshing, 409, 'Ya hay una consulta de Google Ads en proceso.');
        abort_unless(array_diff($this->appliedCustomerIds, Auth::user()->accessibleCustomerIds()) === [], 403);

        $currencies = array_keys($this->report['days'] ?? []);
        if ($this->currencyFilter !== 'all' && !in_array($this->currencyFilter, $currencies, true)) {
            $this->currencyFilter = 'all';
        }
        $this->campaignFilter = collect($this->report['campaigns'] ?? [])->contains('filter_id', $this->campaignFilter)
            ? $this->campaignFilter
            : 'all';
        $this->conversionTypeFilter = array_values(array_intersect($this->conversionTypeFilter, $this->availableConversionTypeNames()));

        $keys = GoogleAdsPerformanceReportService::reportKeys(
            $this->appliedCustomerIds,
            $this->report['from'],
            $this->report['to'],
        );
        $this->resultKey = $keys['result'];
        $this->statusKey = $keys['status'];
        Cache::put($this->statusKey, ['state' => 'queued', 'queued_at' => now()->timestamp], now()->addMinutes(30));

        $this->isRefreshing = true;
        $this->refreshQueueState = 'queued';
        $this->refreshStartedAt = now()->timestamp;
        $this->refreshMessage = '';
        $this->resetErrorBag('report');

        try {
            BuildGoogleAdsPerformanceReportJob::dispatch(
                $this->appliedCustomerIds,
                $this->report['from'],
                $this->report['to'],
                $this->resultKey,
                $this->statusKey,
            );
            $this->dispatchChartUpdate();
        } catch (\Throwable $exception) {
            report($exception);
            $this->isRefreshing = false;
            $this->refreshQueueState = 'failed';
            $this->addError('report', 'No se pudo iniciar la consulta de Google Ads. Verifica que el worker de la cola reportes esté activo.');
        }
    }

    public function downloadPdf()
    {
        $this->checkPermission('descargar_pdf');
        abort_unless(!$this->isRefreshing, 422, 'Espera a que termine la actualización de Google Ads antes de descargar el PDF.');
        abort_unless($this->report && $this->reportState === 'ready', 422, 'Espera a que termine la consulta de Google Ads.');
        abort_unless(array_diff($this->appliedCustomerIds, Auth::user()->accessibleCustomerIds()) === [], 403);
        $customers = Customer::query()->whereKey($this->appliedCustomerIds)->orderBy('name')->get(['id', 'name']);
        $binary = Pdf::loadView('reports.google-ads-performance-pdf', ['report' => $this->filteredReport(), 'customers' => $customers])
            ->setPaper('a4', 'landscape')->output();
        $file = 'reporte-google-ads-'.$this->dateFrom.'-'.$this->dateTo.'.pdf';
        return response()->streamDownload(static function () use ($binary): void { echo $binary; }, $file, ['Content-Type' => 'application/pdf']);
    }

    public function render()
    {
        $this->checkPermission('ver');
        $report = $this->filteredReport();
        $currencies = array_keys($this->report['days'] ?? []);
        $campaigns = collect($this->report['campaigns'] ?? [])
            ->when($this->currencyFilter !== 'all' && in_array($this->currencyFilter, $currencies, true), fn ($rows) => $rows->where('currency', $this->currencyFilter))
            ->map(fn ($row) => ['filter_id' => $row['filter_id'] ?? $row['name'], 'name' => $row['name']])
            ->unique('filter_id')->values()->all();
        if ($this->campaignFilter !== 'all' && !collect($campaigns)->contains('filter_id', $this->campaignFilter)) {
            $this->campaignFilter = 'all';
        }
        $availableConversionTypes = $this->availableConversionTypeNames();
        $this->conversionTypeFilter = array_values(array_intersect($this->conversionTypeFilter, $availableConversionTypes));

        return view('livewire.reports.google-ads-performance-report', [
            'customers' => Customer::query()->whereKey(Auth::user()->accessibleCustomerIds())->orderBy('name')->get(['id', 'name']),
            'canDownload' => Auth::user()->hasPermission(PermissionCatalog::PREFIX.'.reportes_google_ads.descargar_pdf'),
            'displayReport' => $report,
            'availableCurrencies' => $currencies,
            'availableCampaigns' => $campaigns,
            'availableConversionTypes' => $availableConversionTypes,
        ]);
    }

    /** Apply client-side report filters to cached results without making another platform request. */
    private function filteredReport(): ?array
    {
        if (!$this->report) return null;
        $report = $this->report;
        $currencies = array_keys($report['days'] ?? []);
        $currency = in_array($this->currencyFilter, $currencies, true) ? $this->currencyFilter : 'all';
        $campaignRows = collect($report['campaigns'] ?? []);
        if ($currency !== 'all') $campaignRows = $campaignRows->where('currency', $currency);
        $campaignIds = $campaignRows->pluck('filter_id')->filter()->all();
        $campaign = in_array($this->campaignFilter, $campaignIds, true) ? $this->campaignFilter : 'all';
        $currencyKeys = $currency === 'all' ? $currencies : [$currency];

        $report['campaigns'] = $campaignRows->when($campaign !== 'all', fn ($rows) => $rows->where('filter_id', $campaign))->values()->all();
        $report['keywords'] = collect($report['keywords'] ?? [])
            ->when($currency !== 'all', fn ($rows) => $rows->where('currency', $currency))
            ->when($campaign !== 'all', fn ($rows) => $rows->where('campaign_filter_id', $campaign))->values()->all();
        $report['customer_totals'] = collect($report['customer_totals'] ?? [])
            ->when($currency !== 'all', fn ($rows) => $rows->where('currency', $currency))->values()->all();
        $report['locations'] = collect($report['locations'] ?? [])
            ->when($currency !== 'all', fn ($rows) => $rows->where('currency', $currency))->values()->all();
        $availableTypes = $this->availableConversionTypeNames();
        $selectedTypes = array_values(array_intersect($this->conversionTypeFilter, $availableTypes));
        $typesByCurrency = [];
        $report['conversion_types'] = [];
        foreach ($currencyKeys as $code) {
            if ($campaign === 'all') {
                foreach (collect($this->report['conversion_types'] ?? [])->where('currency', $code) as $row) {
                    $typesByCurrency[$code][$row['name']] = ($typesByCurrency[$code][$row['name']] ?? 0) + (float) $row['value'];
                }
            } else {
                $typesByCurrency[$code] = data_get($this->report, 'conversion_type_campaign_totals.'.$code.'.'.$campaign, []);
            }
            if ($selectedTypes !== []) {
                $typesByCurrency[$code] = array_intersect_key($typesByCurrency[$code] ?? [], array_flip($selectedTypes));
            }
            $typeTotal = array_sum($typesByCurrency[$code] ?? []);
            foreach ($typesByCurrency[$code] ?? [] as $name => $value) {
                $report['conversion_types'][] = ['name' => $name, 'currency' => $code, 'value' => $value,
                    'percent' => $typeTotal > 0 ? round($value / $typeTotal * 100, 1) : 0];
            }
        }
        $report['conversion_types'] = $report['conversion_types'] ?? [];
        $report['conversion_types'] = array_values(array_filter($report['conversion_types'], fn ($row) => in_array($row['currency'], $currencyKeys, true)));

        $filteredCampaigns = $campaignRows->when($campaign !== 'all', fn ($rows) => $rows->where('filter_id', $campaign))->values();
        if ($selectedTypes !== []) {
            $filteredCampaigns = $filteredCampaigns->map(function ($row) use ($selectedTypes) {
                $filterId = (string) ($row['filter_id'] ?? '');
                $currencyCode = (string) ($row['currency'] ?? 'N/D');
                $actions = $filterId !== '' ? ($this->report['conversion_type_campaign_totals'][$currencyCode][$filterId] ?? []) : [];
                $row['conversions'] = (float) collect($actions)->only($selectedTypes)->sum();
                $row['cost_per_conversion'] = $row['conversions'] > 0 ? (float) ($row['cost'] ?? 0) / $row['conversions'] : 0.0;
                return $row;
            })->filter(fn ($row) => (float) ($row['conversions'] ?? 0) > 0)->values();
        }
        $report['campaigns'] = $filteredCampaigns->all();

        $report['keywords'] = collect($this->report['keywords'] ?? [])
            ->when($currency !== 'all', fn ($rows) => $rows->where('currency', $currency))
            ->when($campaign !== 'all', fn ($rows) => $rows->where('campaign_filter_id', $campaign))
            ->map(function ($row) use ($selectedTypes) {
                if ($selectedTypes !== []) {
                    $currencyCode = (string) ($row['currency'] ?? 'N/D');
                    $campaignFilterId = (string) ($row['campaign_filter_id'] ?? '');
                    $keywordIdentity = (string) ($row['keyword_identity'] ?? '');
                    $actions = ($campaignFilterId !== '' && $keywordIdentity !== '')
                        ? ($this->report['conversion_type_keyword_totals'][$currencyCode][$campaignFilterId][$keywordIdentity] ?? [])
                        : [];
                    $row['conversions'] = (float) collect($actions)->only($selectedTypes)->sum();
                    $row['cost_per_conversion'] = $row['conversions'] > 0 ? (float) ($row['cost'] ?? 0) / $row['conversions'] : 0.0;
                }
                return $row;
            })
            ->when($selectedTypes !== [], fn ($rows) => $rows->filter(fn ($row) => (float) ($row['conversions'] ?? 0) > 0))
            ->values()->all();

        // Rebuild client totals from the filtered campaigns. The same Ads
        // account may still be attributed to each of its assigned customers.
        $accountCustomers = collect($this->report['accounts'] ?? [])->keyBy('id');
        $customerTotals = [];
        foreach ($filteredCampaigns as $row) {
            $filterId = (string) ($row['filter_id'] ?? '');
            $accountId = (string) ($row['account_id'] ?? ($filterId !== '' ? explode(':', $filterId, 2)[0] : ''));
            $account = $accountId !== '' ? $accountCustomers->get($accountId) : null;
            $customerIds = $row['customer_ids'] ?? ($account['selected_customer_ids'] ?? []);
            if ($customerIds === []) continue;
            foreach ($customerIds as $customerId) {
                $currencyCode = (string) ($row['currency'] ?? $account['currency'] ?? 'N/D');
                $key = $customerId.'|'.$currencyCode;
                $customerIndex = array_search($customerId, $account['selected_customer_ids'] ?? [], true);
                $customerName = $customerIndex !== false ? ($account['customers'][$customerIndex] ?? 'Cliente') : 'Cliente';
                $customerTotals[$key] ??= ['customer_id' => (int) $customerId, 'customer' => $customerName,
                    'currency' => $currencyCode, 'cost' => 0.0, 'conversions' => 0.0, 'accounts_set' => [], 'shared_accounts_set' => []];
                $customerTotals[$key]['cost'] += (float) ($row['cost'] ?? 0);
                $customerTotals[$key]['conversions'] += (float) ($row['conversions'] ?? 0);
                if ($accountId !== '') $customerTotals[$key]['accounts_set'][$accountId] = true;
                if (count($customerIds) > 1 && $accountId !== '') $customerTotals[$key]['shared_accounts_set'][$accountId] = true;
            }
        }
        $filteredCustomerTotals = array_values(array_map(function ($row) {
            $row['accounts'] = count($row['accounts_set']);
            $row['shared_accounts'] = count($row['shared_accounts_set']);
            unset($row['accounts_set'], $row['shared_accounts_set']);
            return $row;
        }, $customerTotals));
        if ($campaign === 'all' && $selectedTypes === []) {
            $report['customer_totals'] = collect($this->report['customer_totals'] ?? [])->when($currency !== 'all', fn ($rows) => $rows->where('currency', $currency))->values()->all();
        } elseif ($campaign === 'all') {
            $customerTotalsByType = [];
            foreach ($this->report['accounts'] ?? [] as $account) {
                if (!in_array($account['currency'], $currencyKeys, true)) continue;
                $selectedConversions = 0.0;
                foreach ($this->report['conversion_type_campaign_totals'][$account['currency']] ?? [] as $campaignId => $actions) {
                    if (!str_starts_with((string) $campaignId, $account['id'].':')) continue;
                    $selectedConversions += (float) collect($actions)->only($selectedTypes)->sum();
                }
                foreach ($account['selected_customer_ids'] ?? [] as $customerIndex => $customerId) {
                    $key = $customerId.'|'.$account['currency'];
                    $customerTotalsByType[$key] ??= ['customer_id' => (int) $customerId, 'customer' => $account['customers'][$customerIndex] ?? 'Cliente', 'currency' => $account['currency'],
                        'cost' => 0.0, 'conversions' => 0.0, 'accounts_set' => [], 'shared_accounts_set' => []];
                    $customerTotalsByType[$key]['cost'] += (float) $account['cost'];
                    $customerTotalsByType[$key]['conversions'] += $selectedConversions;
                    $customerTotalsByType[$key]['accounts_set'][(string) $account['id']] = true;
                    if (count($account['selected_customer_ids'] ?? []) > 1) $customerTotalsByType[$key]['shared_accounts_set'][(string) $account['id']] = true;
                }
            }
            $report['customer_totals'] = array_values(array_map(function ($row) {
                $row['accounts'] = count($row['accounts_set']);
                $row['shared_accounts'] = count($row['shared_accounts_set']);
                unset($row['accounts_set'], $row['shared_accounts_set']);
                return $row;
            }, array_filter($customerTotalsByType, fn ($row) => (float) ($row['conversions'] ?? 0) > 0)));
        } else {
            $report['customer_totals'] = $filteredCustomerTotals;
        }

        $locationTotals = [];
        foreach ($currencyKeys as $code) {
            $campaignLocations = $this->report['conversion_type_location_totals'][$code] ?? [];
            if ($campaign !== 'all') $campaignLocations = isset($campaignLocations[$campaign]) ? [$campaign => $campaignLocations[$campaign]] : [];
            foreach ($campaignLocations as $campaignId => $actions) {
                foreach ($actions as $action => $cities) {
                    if ($selectedTypes !== [] && !in_array($action, $selectedTypes, true)) continue;
                    foreach ($cities as $city => $value) $locationTotals[$city] = ($locationTotals[$city] ?? 0) + (float) $value;
                }
            }
        }
        if ($campaign === 'all' && $selectedTypes === [] && $locationTotals === []) {
            $locationTotals = collect($this->report['locations'] ?? [])->whereIn('currency', $currencyKeys)->groupBy('name')->map(fn ($rows) => $rows->sum('value'))->all();
        }
        $locationSum = array_sum($locationTotals);
        $report['locations'] = collect($locationTotals)->map(fn ($value, $name) => ['name' => $name, 'value' => $value,
            'currency' => $currencyKeys[0] ?? 'N/D', 'percent' => $locationSum > 0 ? round($value / $locationSum * 100, 1) : 0])->sortByDesc('value')->values()->all();

        $days = [];
        $conversionSeriesByCurrency = [];
        $dailyConversionTypeBreakdownUnavailable = false;
        foreach ($currencyKeys as $code) {
            if ($campaign === 'all') {
                $days[$code] = $report['days'][$code] ?? [];
            } else {
                $days[$code] = data_get($report, 'campaign_days.'.$code.'.'.$campaign, []);
            }
            $dailyRows = collect($days[$code] ?? [])->keyBy('date');
            $campaignTypeDays = $this->report['conversion_type_days'][$code] ?? [];
            if ($campaign !== 'all') $campaignTypeDays = [$campaign => ($campaignTypeDays[$campaign] ?? [])];

            // Build a separate daily series for each conversion action. These are
            // stacked in the chart so each date remains a single column.
            $dailyByType = [];
            foreach ($campaignTypeDays as $typeDays) {
                foreach ($typeDays as $typeName => $typeValues) {
                    if ($selectedTypes !== [] && !in_array($typeName, $selectedTypes, true)) continue;
                    foreach ($typeValues as $day => $value) {
                        $dailyByType[$typeName][$day] = ($dailyByType[$typeName][$day] ?? 0) + (float) $value;
                    }
                }
            }

            $typeNames = array_values(array_unique(array_merge(array_keys($typesByCurrency[$code] ?? []), array_keys($dailyByType))));
            if ($selectedTypes !== []) $typeNames = array_values(array_intersect($selectedTypes, $typeNames));
            $breakdownTotalByDay = [];
            foreach ($typeNames as $typeName) {
                $typeDates = $dailyByType[$typeName] ?? [];
                foreach ($typeDates as $day => $value) {
                    $breakdownTotalByDay[$day] = ($breakdownTotalByDay[$day] ?? 0) + $value;
                    $dailyRows[$day] ??= ['date' => $day, 'conversions' => 0.0, 'cost' => 0.0];
                }
                $conversionSeriesByCurrency[$code][] = [
                    'name' => $typeName,
                    'data' => array_map(fn ($day) => (float) ($typeDates[$day] ?? 0), $dailyRows->keys()->sort()->values()->all()),
                ];
            }

            $selectedTypeTotal = (float) array_sum($typesByCurrency[$code] ?? []);
            $hasDailyBreakdown = array_sum($breakdownTotalByDay) > 0;
            if (!$hasDailyBreakdown && $selectedTypeTotal > 0) {
                // Preserve the aggregate series when the API has action totals
                // but no daily action segments for this report.
                $dailyConversionTypeBreakdownUnavailable = true;
                $conversionSeriesByCurrency[$code] = [[
                    'name' => 'Conversiones totales · sin desglose diario',
                    'data' => $dailyRows->map(fn ($row) => (float) ($row['conversions'] ?? 0))->values()->all(),
                ]];
            } elseif ($hasDailyBreakdown) {
                // The action query can omit a small residual (for example, an
                // unnamed action). Keep the stacked total equal to Ads' daily total.
                if ($selectedTypes === []) {
                    foreach ($dailyRows as $day => $dayRow) {
                        $residual = max(0, (float) ($dayRow['conversions'] ?? 0) - (float) ($breakdownTotalByDay[$day] ?? 0));
                        if ($residual > 0) $dailyByType['Otros / sin tipo'][$day] = $residual;
                    }
                    if (!empty($dailyByType['Otros / sin tipo'])) {
                        $typeDates = $dailyByType['Otros / sin tipo'];
                        $conversionSeriesByCurrency[$code][] = [
                            'name' => 'Otros / sin tipo',
                            'data' => array_map(fn ($day) => (float) ($typeDates[$day] ?? 0), $dailyRows->keys()->sort()->values()->all()),
                        ];
                    }
                }
                foreach ($dailyRows as $day => $dayRow) {
                    $dayRow['conversions'] = (float) ($selectedTypes !== []
                        ? ($breakdownTotalByDay[$day] ?? 0)
                        : max((float) ($dayRow['conversions'] ?? 0), (float) ($breakdownTotalByDay[$day] ?? 0)));
                    $dailyRows->put($day, $dayRow);
                }
            }
            $days[$code] = $dailyRows->sortKeys()->values()->all();
            $conversionSeriesByCurrency[$code] ??= [];
            $orderedDates = collect($days[$code])->pluck('date')->all();
            foreach ($conversionSeriesByCurrency[$code] as &$series) {
                $source = $dailyByType[$series['name']] ?? [];
                if ($series['name'] === 'Conversiones totales · sin desglose diario') continue;
                $series['data'] = array_map(fn ($day) => (float) ($source[$day] ?? 0), $orderedDates);
            }
            unset($series);
        }
        $report['days'] = array_filter($days, fn ($items) => $items !== []);
        $report['conversion_series'] = $conversionSeriesByCurrency;
        $campaignAccountId = $campaign === 'all' ? null : explode(':', $campaign, 2)[0];
        $unavailableLocationAccounts = $this->report['location_conversion_breakdown_unavailable_accounts'] ?? [];
        $unavailableKeywordAccounts = $this->report['keyword_conversion_breakdown_unavailable_accounts'] ?? [];
        $activeAccountIds = $campaignAccountId !== null ? [$campaignAccountId] : collect($this->report['accounts'] ?? [])->pluck('id')->all();
        $keywordRowsMissingActionKeys = collect($this->report['keywords'] ?? [])->contains(fn ($row) => empty($row['campaign_filter_id']) || empty($row['keyword_identity']));
        $report['view_filters'] = ['currency' => $currency, 'campaign' => $campaign === 'all' ? null : ($campaignRows->firstWhere('filter_id', $campaign)['name'] ?? null), 'conversion_types' => $selectedTypes, 'daily_conversion_type_breakdown_unavailable' => $dailyConversionTypeBreakdownUnavailable,
            'location_filter_unavailable' => ($campaign !== 'all' || $selectedTypes !== []) && array_intersect($activeAccountIds, $unavailableLocationAccounts) !== [],
            'keyword_filter_unavailable' => $selectedTypes !== [] && ($keywordRowsMissingActionKeys || array_intersect($activeAccountIds, $unavailableKeywordAccounts) !== [])];

        $totalsByCurrency = [];
        foreach ($currencyKeys as $code) {
            $rows = $filteredCampaigns->where('currency', $code);
            if ($campaign === 'all') {
                $accountsForCurrency = collect($this->report['accounts'] ?? [])->where('currency', $code);
                $totalsByCurrency[$code] = ['cost' => (float) ($this->report['totals']['cost_by_currency'][$code] ?? 0),
                    'conversions' => (float) ($selectedTypes !== [] ? array_sum($typesByCurrency[$code] ?? []) : ($this->report['totals']['conversions_by_currency'][$code] ?? 0)),
                    'clicks' => (int) $accountsForCurrency->sum('clicks'), 'impressions' => (int) $accountsForCurrency->sum('impressions')];
            } else {
                $totalsByCurrency[$code] = ['cost' => (float) $rows->sum('cost'), 'conversions' => (float) $rows->sum('conversions'),
                    'clicks' => (int) $rows->sum('clicks'), 'impressions' => (int) $rows->sum('impressions')];
            }
        }
        $cost = array_sum(array_column($totalsByCurrency, 'cost'));
        $conversions = array_sum(array_column($totalsByCurrency, 'conversions'));
        $clicks = array_sum(array_column($totalsByCurrency, 'clicks'));
        $impressions = array_sum(array_column($totalsByCurrency, 'impressions'));
        $rate = fn ($value, $base) => $base > 0 ? round($value / $base * 100, 2) : 0.0;
        $report['totals'] = array_merge($report['totals'], [
            'conversions' => $conversions,
            'cost_by_currency' => collect($totalsByCurrency)->map(fn ($row) => $row['cost'])->all(),
            'conversions_by_currency' => collect($totalsByCurrency)->map(fn ($row) => $row['conversions'])->all(),
            'cost_per_conversion_by_currency' => collect($totalsByCurrency)->map(fn ($row) => $row['conversions'] > 0 ? $row['cost'] / $row['conversions'] : 0)->all(),
            'clicks' => $clicks, 'impressions' => $impressions, 'ctr' => $rate($clicks, $impressions),
            'conversion_rate' => $rate($conversions, $clicks),
            // Previous-period totals don't carry campaign/action dimensions, so
            // don't show a misleading delta when any detail filter is active.
            'conversion_change' => $campaign === 'all' && $selectedTypes === [] && $currency === 'all' ? ($this->report['totals']['conversion_change'] ?? null) : null,
            'ctr_change' => $campaign === 'all' && $selectedTypes === [] && $currency === 'all' ? ($this->report['totals']['ctr_change'] ?? null) : null,
            'conversion_rate_change' => $campaign === 'all' && $selectedTypes === [] && $currency === 'all' ? ($this->report['totals']['conversion_rate_change'] ?? null) : null,
            'cost_change_by_currency' => [], 'cost_per_conversion_change_by_currency' => [],
        ]);

        return $report;
    }

    private function availableConversionTypeNames(): array
    {
        if (!$this->report) return [];
        $currencies = array_keys($this->report['days'] ?? []);
        $currency = in_array($this->currencyFilter, $currencies, true) ? $this->currencyFilter : 'all';
        $currencyKeys = $currency === 'all' ? $currencies : [$currency];
        $campaignRows = collect($this->report['campaigns'] ?? [])
            ->when($currency !== 'all', fn ($rows) => $rows->where('currency', $currency));
        $campaign = $campaignRows->contains('filter_id', $this->campaignFilter) ? $this->campaignFilter : 'all';
        $names = [];
        foreach ($currencyKeys as $code) {
            if ($campaign === 'all') {
                $names = array_merge($names, collect($this->report['conversion_types'] ?? [])->where('currency', $code)->pluck('name')->all());
            } else {
                $names = array_merge($names, array_keys(data_get($this->report, 'conversion_type_campaign_totals.'.$code.'.'.$campaign, [])));
            }
        }

        return array_values(array_unique($names));
    }

    private function dispatchChartUpdate(): void
    {
        if (!$this->report || $this->reportState !== 'ready') return;
        $report = $this->filteredReport();
        $this->dispatch('google-ads-performance-charts-updated', charts: [
            'days' => $report['days'] ?? [],
            'conversionSeries' => $report['conversion_series'] ?? [],
            'locations' => $report['locations'] ?? [],
            'conversionLabel' => !empty($report['view_filters']['daily_conversion_type_breakdown_unavailable'])
                ? 'Conversiones totales · sin desglose diario'
                : (empty($report['view_filters']['conversion_types']) ? 'Conversiones' : 'Conversiones seleccionadas'),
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
        abort_unless(Auth::user()?->hasPermission(PermissionCatalog::PREFIX.'.reportes_google_ads.'.$action), 403);
    }
}
