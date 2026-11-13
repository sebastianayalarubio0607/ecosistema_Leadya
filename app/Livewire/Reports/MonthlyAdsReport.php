<?php

namespace App\Livewire\Reports;

use App\Http\Services\Reports\MonthlyAdsReportService;
use App\Jobs\BuildMonthlyAdsReportJob;
use App\Models\Customer;
use App\Services\AccessControl\PermissionCatalog;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('layouts.app')]
class MonthlyAdsReport extends Component
{
    #[Locked] public string $platform = 'meta';
    #[Url] public int $year = 0;
    #[Url] public array $customerIds = [];
    #[Url] public string $currencyFilter = 'all';
    #[Url] public string $campaignFilter = 'all';
    #[Url] public array $conversionTypeFilter = [];
    #[Locked] public ?array $payload = null;
    #[Locked] public string $reportState = 'idle';
    #[Locked] public array $appliedCustomerIds = [];
    #[Locked] public ?string $resultKey = null;
    #[Locked] public ?string $statusKey = null;
    #[Locked] public array $customerOptions = [];

    public function mount(string $platform = 'meta'): void
    {
        abort_unless(in_array($platform, ['meta', 'google'], true), 404);
        $this->platform = $platform;
        $this->checkPermission();
        $this->year = $this->year ?: now('America/Bogota')->year;
        $this->customerIds = array_values(array_unique(array_map('intval', $this->customerIds ?: Auth::user()->accessibleCustomerIds())));
        abort_unless(array_diff($this->customerIds, Auth::user()->accessibleCustomerIds()) === [], 403);
        $this->appliedCustomerIds = $this->customerIds;
        $this->customerOptions = Customer::query()->whereKey($this->customerIds)->orderBy('name')->get(['id', 'name'])->toArray();
        $this->prepareReport();
    }

    public function updated($property): void
    {
        if (in_array($property, ['currencyFilter', 'campaignFilter'], true) || str_starts_with((string) $property, 'conversionTypeFilter')) {
            $this->normalizeFilters();
        }
    }

    public function applyFilters(): void
    {
        $this->validate([
            'year' => ['required', 'integer', 'min:2000', 'max:'.now('America/Bogota')->year],
            'customerIds' => ['required', 'array', 'min:1'],
            'customerIds.*' => ['integer', 'distinct'],
        ]);
        abort_unless(array_diff(array_map('intval', $this->customerIds), Auth::user()->accessibleCustomerIds()) === [], 403);
        $this->appliedCustomerIds = array_values(array_unique(array_map('intval', $this->customerIds)));
        $this->customerOptions = Customer::query()->whereKey($this->appliedCustomerIds)->orderBy('name')->get(['id', 'name'])->toArray();
        $this->currencyFilter = 'all';
        $this->campaignFilter = 'all';
        $this->conversionTypeFilter = [];
        $this->prepareReport(true);
    }

    public function refreshStatus(): void
    {
        $this->checkPermission();
        abort_unless(array_diff($this->appliedCustomerIds, Auth::user()->accessibleCustomerIds()) === [], 403);
        $state = $this->statusKey ? Cache::get($this->statusKey) : null;
        if (!$state) { $this->reportState = 'stalled'; return; }
        $this->reportState = $state['state'] ?? 'stalled';
        if ($this->reportState === 'ready') {
            $this->payload = $this->resultKey ? Cache::get($this->resultKey) : null;
            if (!$this->payload) {
                $this->reportState = 'expired';
                $this->prepareReport(true);
                return;
            }
            $this->normalizeFilters();
        }
        if ($this->reportState === 'failed') $this->addError('report', 'No se pudo preparar el reporte. Verifica el token o la credencial y los permisos de Insights.');
    }

    public function render()
    {
        $this->checkPermission();
        $this->normalizeFilters();
        $current = $this->payload['current'] ?? [];
        $campaigns = collect($current['campaigns'] ?? [])
            ->when($this->currencyFilter !== 'all', fn ($rows) => $rows->where('currency', $this->currencyFilter))
            ->values();
        $keywords = collect($current['keywords'] ?? [])->when($this->currencyFilter !== 'all', fn ($rows) => $rows->where('currency', $this->currencyFilter));
        $adSets = collect($current['ad_sets'] ?? [])->when($this->currencyFilter !== 'all', fn ($rows) => $rows->where('currency', $this->currencyFilter));
        $ads = collect($current['ads'] ?? [])->when($this->currencyFilter !== 'all', fn ($rows) => $rows->where('currency', $this->currencyFilter));
        if ($this->campaignFilter !== 'all') {
            $campaigns = $campaigns->where('filter_id', $this->campaignFilter)->values();
            $keywords = $keywords->where('campaign_filter_id', $this->campaignFilter)->values();
            $adSets = $adSets->filter(fn ($row) => str_starts_with((string) $row['filter_id'], $this->campaignFilter.':'))->values();
            $ads = $ads->filter(fn ($row) => str_starts_with((string) $row['filter_id'], $this->campaignFilter.':'))->values();
        }
        if ($this->conversionTypeFilter !== []) {
            if ($this->platform === 'google') {
                $campaigns = $campaigns->map(function ($row) use ($current) {
                    $row['action_totals'] = data_get($current, 'conversion_type_campaign_totals.'.$row['currency'].'.'.$row['filter_id'], []);
                    return $row;
                });
                $keywords = $keywords->map(function ($row) use ($current) {
                    $row['action_totals'] = data_get($current, 'conversion_type_keyword_totals.'.$row['currency'].'.'.$row['campaign_filter_id'].'.'.$row['keyword_identity'], []);
                    return $row;
                });
            }
            $campaigns = $campaigns->map(fn ($row) => $this->withActionFilter($row));
            $keywords = $keywords->map(fn ($row) => $this->withActionFilter($row));
            $adSets = $adSets->map(fn ($row) => $this->withActionFilter($row));
            $ads = $ads->map(fn ($row) => $this->withActionFilter($row));
            $campaigns = $campaigns->filter(fn ($row) => $row['conversions'] > 0)->values();
            $keywords = $keywords->filter(fn ($row) => $row['conversions'] > 0)->values();
            $adSets = $adSets->filter(fn ($row) => $row['conversions'] > 0)->values();
            $ads = $ads->filter(fn ($row) => $row['conversions'] > 0)->values();
        }

        return view('livewire.reports.monthly-ads-report', [
            'current' => $current, 'previous' => $this->payload['previous'] ?? [],
            'currencies' => array_keys($this->payload['months'] ?? []),
            'campaignOptions' => collect($current['campaigns'] ?? [])->map(fn ($row) => ['id' => $row['filter_id'], 'name' => $row['name'], 'currency' => $row['currency']])->unique('id')->values(),
            'conversionOptions' => collect($current['conversion_types'] ?? [])->when($this->currencyFilter !== 'all', fn ($rows) => $rows->where('currency', $this->currencyFilter))->pluck('name')->unique()->values(),
            'chartRows' => $this->chartRows(), 'campaigns' => $campaigns, 'keywords' => $keywords, 'adSets' => $adSets, 'ads' => $ads,
            'customers' => collect($this->customerOptions)->pluck('name')->all(),
            'title' => $this->platform === 'meta' ? 'META ADS MES A MES' : 'GOOGLE ADS MES A MES',
        ]);
    }

    private function prepareReport(bool $force = false): void
    {
        $this->checkPermission();
        $keys = MonthlyAdsReportService::reportKeys($this->platform, $this->appliedCustomerIds, $this->year);
        $this->resultKey = $keys['result'];
        $this->statusKey = $keys['status'];
        $this->payload = Cache::get($this->resultKey);
        if ($this->payload && !$force) { $this->reportState = 'ready'; return; }
        $state = Cache::get($this->statusKey);
        if ($force || !$state || ($state['state'] ?? '') === 'failed' || ($state['state'] ?? '') === 'expired' || (($state['state'] ?? '') === 'ready' && !$this->payload)) {
            Cache::put($this->statusKey, ['state' => 'queued', 'queued_at' => now()->timestamp], now()->addMinutes(30));
            BuildMonthlyAdsReportJob::dispatch($this->platform, $this->appliedCustomerIds, $this->year, $this->resultKey, $this->statusKey);
            $this->reportState = 'queued';
        } else {
            $this->reportState = $state['state'] ?? 'queued';
        }
    }

    private function normalizeFilters(): void
    {
        if (!$this->payload) return;
        $currencies = array_keys($this->payload['months'] ?? []);
        if ($this->currencyFilter !== 'all' && !in_array($this->currencyFilter, $currencies, true)) $this->currencyFilter = 'all';
        $campaigns = collect($this->payload['current']['campaigns'] ?? [])->when($this->currencyFilter !== 'all', fn ($rows) => $rows->where('currency', $this->currencyFilter));
        if ($this->campaignFilter !== 'all' && !$campaigns->contains('filter_id', $this->campaignFilter)) $this->campaignFilter = 'all';
        $names = collect($this->payload['current']['conversion_types'] ?? [])->when($this->currencyFilter !== 'all', fn ($rows) => $rows->where('currency', $this->currencyFilter))->pluck('name')->all();
        $this->conversionTypeFilter = array_values(array_intersect($this->conversionTypeFilter, $names));
    }

    private function chartRows(): array
    {
        $months = [];
        $codes = $this->currencyFilter === 'all' ? array_keys($this->payload['months'] ?? []) : [$this->currencyFilter];
        foreach ($codes as $currency) {
            for ($number = 1; $number <= 12; $number++) {
                $key = sprintf('%04d-%02d', $this->year, $number);
                $source = data_get($this->payload, 'months.'.$currency.'.'.$key, []);
                $previousKey = sprintf('%04d-%02d', $this->year - 1, $number);
                $prior = data_get($this->payload, 'previous_months.'.$currency.'.'.$previousKey, []);
                $selectedCampaigns = $this->campaignFilter === 'all'
                    ? ($source['campaigns'] ?? [])
                    : array_intersect_key($source['campaigns'] ?? [], [$this->campaignFilter => true]);
                $types = [];
                foreach ($selectedCampaigns as $campaign) foreach (($campaign['types'] ?? []) as $name => $value) {
                    if ($this->conversionTypeFilter !== [] && !in_array($name, $this->conversionTypeFilter, true)) continue;
                    $types[$name] = ($types[$name] ?? 0) + (float) $value;
                }
                $conversions = $this->conversionTypeFilter !== [] ? array_sum($types) : ($this->campaignFilter === 'all' ? (float) ($source['conversions'] ?? 0) : (float) collect($selectedCampaigns)->sum('conversions'));
                if ($this->campaignFilter === 'all' && $this->conversionTypeFilter === []) {
                    $known = array_sum($types);
                    if ($conversions > $known) $types['Otros / sin desglose'] = $conversions - $known;
                }
                $spend = $this->campaignFilter === 'all' ? (float) ($source['spend'] ?? 0) : (float) collect($selectedCampaigns)->sum('spend');
                $priorCampaigns = $this->campaignFilter === 'all' ? ($prior['campaigns'] ?? []) : array_intersect_key($prior['campaigns'] ?? [], [$this->campaignFilter => true]);
                $priorTypes = [];
                foreach ($priorCampaigns as $campaign) foreach (($campaign['types'] ?? []) as $name => $value) {
                    if ($this->conversionTypeFilter !== [] && !in_array($name, $this->conversionTypeFilter, true)) continue;
                    $priorTypes[$name] = ($priorTypes[$name] ?? 0) + (float) $value;
                }
                $previousConversions = $this->conversionTypeFilter !== [] ? array_sum($priorTypes) : ($this->campaignFilter === 'all' ? (float) ($prior['conversions'] ?? 0) : (float) collect($priorCampaigns)->sum('conversions'));
                $previousSpend = $this->campaignFilter === 'all' ? (float) ($prior['spend'] ?? 0) : (float) collect($priorCampaigns)->sum('spend');
                $months[] = ['key' => $key, 'number' => $number, 'label' => CarbonLabel::month($number), 'currency' => $currency,
                    'conversions' => $conversions, 'spend' => $spend, 'types' => $types,
                    'previous_conversions' => $previousConversions, 'previous_spend' => $previousSpend];
            }
        }
        return $months;
    }

    private function withActionFilter(array $row): array
    {
        $row['conversions'] = (float) collect($row['action_totals'] ?? [])->only($this->conversionTypeFilter)->sum();
        $row['cost_per_conversion'] = $row['conversions'] > 0 ? ($row['spend'] ?? $row['cost'] ?? 0) / $row['conversions'] : 0;
        if (isset($row['cost'])) $row['cost'] = $row['spend'] ?? $row['cost'];
        return $row;
    }

    private function checkPermission(): void
    {
        $module = $this->platform === 'google' ? 'reportes_google_ads' : 'reportes_meta_ads';
        abort_unless(Auth::user()?->hasPermission(PermissionCatalog::PREFIX.'.'.$module.'.ver'), 403);
    }
}

/** Short Spanish labels used by the monthly axis. */
final class CarbonLabel
{
    public static function month(int $month): string
    {
        return ['Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'][$month - 1] ?? (string) $month;
    }
}
