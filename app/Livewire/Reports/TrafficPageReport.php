<?php

namespace App\Livewire\Reports;

use App\Http\Services\GoogleAnalytics\GoogleAnalyticsTrafficReportService;
use App\Http\Services\Reports\BudgetInvestmentReportService;
use App\Http\Services\Reports\GoogleAdsPerformanceReportService;
use App\Http\Services\Reports\MetaAdsPerformanceReportService;
use App\Jobs\BuildBudgetInvestmentReportJob;
use App\Jobs\BuildGoogleAdsPerformanceReportJob;
use App\Jobs\BuildMetaAdsPerformanceReportJob;
use App\Jobs\GenerateTrafficPageReportJob;
use App\Models\Customer;
use App\Models\GoogleAnalyticsProperty;
use App\Services\AccessControl\PermissionCatalog;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Throwable;

#[Layout('layouts.app')]
class TrafficPageReport extends Component
{
    #[Url]
    public string $dateFrom = '';
    #[Url]
    public string $dateTo = '';
    #[Url]
    public array $customerIds = [];
    public string $customerSearch = '';
    #[Locked]
    public array $customerOptions = [];
    #[Locked]
    public ?array $report = null;
    #[Locked]
    public bool $hasSearched = false;
    #[Locked]
    public ?string $selectedReport = null;
    #[Locked]
    public array $reportPropertyIds = [];
    #[Locked]
    public ?string $reportStatusKey = null;
    #[Locked]
    public ?string $reportResultCacheKey = null;
    #[Locked]
    public string $reportStatus = 'idle';
    #[Locked]
    public ?string $submittedFiltersFingerprint = null;
    #[Locked]
    public string $appliedDateFrom = '';
    #[Locked]
    public string $appliedDateTo = '';
    #[Locked]
    public array $appliedCustomerIds = [];
    #[Locked]
    public ?string $investmentStatusKey = null;
    #[Locked]
    public ?string $investmentResultKey = null;
    #[Locked]
    public string $investmentStatus = 'idle';
    #[Locked] public ?string $googleAdsStatusKey = null;
    #[Locked] public ?string $googleAdsResultKey = null;
    #[Locked] public string $googleAdsStatus = 'idle';
    #[Locked] public ?string $metaAdsStatusKey = null;
    #[Locked] public ?string $metaAdsResultKey = null;
    #[Locked] public string $metaAdsStatus = 'idle';

    public function mount(): void
    {
        abort_unless(Auth::user()?->hasPermission(PermissionCatalog::PREFIX.'.reportes.ver'), 403);
        $yesterday = $this->yesterday();
        $this->dateFrom = $this->dateFrom ?: Carbon::parse($yesterday)->startOfMonth()->toDateString();
        $this->dateTo = $this->dateTo ?: $yesterday;
        $accessibleCustomerIds = Auth::user()->accessibleCustomerIds();
        $this->customerIds = array_values(array_unique(array_map('intval', $this->customerIds)));
        abort_unless(array_diff($this->customerIds, $accessibleCustomerIds) === [], 403);
        $this->customerOptions = Customer::query()
            ->whereKey($accessibleCustomerIds)
            ->orderBy('name')
            ->get(['id', 'name'])
            ->toArray();
    }

    public function applyFilters(): void
    {
        $this->resetErrorBag('report');
        $this->validateFilters();
        $this->report = null;
        $this->selectedReport = null;
        $this->hasSearched = true;
        $this->reportStatus = 'idle';
        $this->reportStatusKey = null;
        $this->reportResultCacheKey = null;
        $this->investmentStatusKey = null;
        $this->investmentResultKey = null;
        $this->investmentStatus = 'idle';
        $this->googleAdsStatusKey = null;
        $this->googleAdsResultKey = null;
        $this->googleAdsStatus = 'idle';
        $this->metaAdsStatusKey = null;
        $this->metaAdsResultKey = null;
        $this->metaAdsStatus = 'idle';
        $this->reportPropertyIds = [];
        $this->submittedFiltersFingerprint = $this->filtersFingerprint();
        $this->appliedDateFrom = $this->dateFrom;
        $this->appliedDateTo = $this->dateTo;
        $this->appliedCustomerIds = array_values(array_unique(array_map('intval', $this->customerIds)));
        $this->queueAvailableReports();
        $this->queueInvestmentReports();
        $this->queueGoogleAdsReport();
        $this->queueMetaAdsReport();
    }

    public function openReport(string $slug): void
    {
        $availableReport = collect($this->availableReports())->firstWhere('slug', $slug);
        abort_unless($availableReport, 404);
        $this->validateFilters();
        abort_unless($this->hasSearched, 422, 'Aplica los filtros antes de abrir un reporte.');
        if (! hash_equals((string) $this->submittedFiltersFingerprint, $this->filtersFingerprint())) {
            $this->addError('report', 'Los filtros cambiaron. Vuelve a buscarlos antes de abrir el reporte.');
            return;
        }
        $this->selectedReport = $slug;
        $this->report = null;
        if ($this->reportStatusKey) {
            $this->resetErrorBag('report');
            $this->refreshReportStatus();
        } else {
            $this->reportStatus = 'failed';
        }
    }

    /** Refreshes only cache-backed job state; it never makes a synchronous Analytics request. */
    public function refreshReportStatus(): void
    {
        abort_unless(Auth::user()?->hasPermission(PermissionCatalog::PREFIX.'.reportes_trafico_pagina.ver'), 403);
        if (! $this->reportStatusKey || ! $this->reportResultCacheKey) {
            return;
        }

        // Recheck customer scope on polling so a revoked assignment cannot expose a queued result.
        $this->validateFilters();
        if (! hash_equals((string) $this->submittedFiltersFingerprint, $this->filtersFingerprint())) {
            $this->report = null;
            $this->selectedReport = null;
            $this->hasSearched = false;
            $this->reportStatus = 'idle';
            $this->reportStatusKey = null;
            $this->reportResultCacheKey = null;
            $this->reportPropertyIds = [];
            $this->addError('report', 'Los filtros cambiaron. Vuelve a buscarlos para consultar el reporte.');
            return;
        }

        $status = Cache::get($this->reportStatusKey, ['state' => 'queued']);
        $this->reportStatus = $status['state'] ?? 'queued';

        if ($this->reportStatus === 'ready') {
            $cachedReport = Cache::get($this->reportResultCacheKey);
            if (is_array($cachedReport)) {
                // Keep the report payload off the page until the user opens its card.
                if ($this->selectedReport !== null) {
                    $this->report = $cachedReport;
                }
                return;
            }

            // The result expired while the report page was open; enqueue a fresh copy.
            $this->reportStatus = 'queued';
            Cache::put($this->reportStatusKey, ['state' => 'queued'], now()->addMinutes(20));
            GenerateTrafficPageReportJob::dispatch(
                $this->reportPropertyIds,
                $this->dateFrom,
                $this->dateTo,
                $this->reportStatusKey
            );
        } elseif ($this->reportStatus === 'failed') {
            $this->addError('report', $status['message'] ?? 'No se pudo preparar el reporte. Inténtalo de nuevo.');
        }
    }

    /** Refreshes cached status only; platform calls are started by applyFilters on this hub. */
    public function refreshAvailableReportStatuses(): void
    {
        if ($this->reportStatusKey && Auth::user()?->hasPermission(PermissionCatalog::PREFIX.'.reportes_trafico_pagina.ver')) {
            $this->refreshReportStatus();
        }
        $this->refreshInvestmentStatus();
        $this->refreshGoogleAdsStatus();
        $this->refreshMetaAdsStatus();
    }

    private function refreshInvestmentStatus(): void
    {
        if (!$this->investmentStatusKey || !$this->investmentResultKey || !$this->hasSearched) return;
        $ids = array_values(array_unique(array_map('intval', $this->appliedCustomerIds)));
        abort_unless(array_diff($ids, Auth::user()->accessibleCustomerIds()) === [], 403);
        if (!hash_equals((string) $this->submittedFiltersFingerprint, $this->filtersFingerprint())) {
            $this->investmentStatus = 'idle';
            $this->investmentStatusKey = null;
            $this->investmentResultKey = null;
            return;
        }
        if (Cache::has($this->investmentResultKey)) {
            $this->investmentStatus = 'ready';
            return;
        }
        $state = Cache::get($this->investmentStatusKey);
        if (!$state) {
            $this->investmentStatus = 'stalled';
            return;
        }
        if (($state['state'] ?? null) === 'queued') {
            $state['queued_at'] ??= now()->timestamp;
            Cache::put($this->investmentStatusKey, $state, now()->addMinutes(30));
            $this->investmentStatus = now()->timestamp - (int) $state['queued_at'] > 180 ? 'stalled' : 'queued';
            return;
        }
        if (($state['state'] ?? null) === 'processing') {
            $state['processing_at'] ??= now()->timestamp;
            Cache::put($this->investmentStatusKey, $state, now()->addMinutes(30));
            $this->investmentStatus = now()->timestamp - (int) $state['processing_at'] > 900 ? 'stalled' : 'processing';
            return;
        }
        $this->investmentStatus = $state['state'] ?? 'stalled';
    }

    public function backToGrid(): void
    {
        $this->report = null;
        $this->selectedReport = null;
        $this->resetErrorBag('report');
    }

    public function downloadPdf()
    {
        $this->resetErrorBag('report');
        abort_unless(Auth::user()?->hasPermission(PermissionCatalog::PREFIX.'.reportes_trafico_pagina.descargar_pdf'), 403);
        abort_unless(Auth::user()?->hasPermission(PermissionCatalog::PREFIX.'.reportes_trafico_pagina.ver'), 403);
        abort_unless($this->selectedReport === 'trafico-pagina', 404);

        $this->validateFilters();
        abort_unless($this->hasSearched, 422, 'Aplica los filtros antes de descargar el reporte.');
        if (! hash_equals((string) $this->submittedFiltersFingerprint, $this->filtersFingerprint())) {
            $this->addError('report', 'Los filtros cambiaron. Vuelve a buscarlos antes de descargar el PDF.');
            return null;
        }

        $report = $this->reportResultCacheKey ? Cache::get($this->reportResultCacheKey) : null;
        if (! is_array($report)) {
            $this->queueReportAgainForPdf();
            $this->addError('report', 'El PDF se está preparando en la cola reportes. Espera a que el reporte esté listo y vuelve a pulsar Descargar PDF.');
            return null;
        }

        $customerIds = array_values(array_unique(array_map('intval', $this->appliedCustomerIds)));
        abort_unless(array_diff($customerIds, Auth::user()->accessibleCustomerIds()) === [], 403,
            'Solo puedes exportar clientes asociados a tu usuario.');
        $customers = Customer::query()->whereKey($customerIds)->orderBy('name')->get(['id', 'name']);
        abort_if($customers->isEmpty(), 422, 'No hay clientes disponibles para exportar.');

        try {
            $pdf = Pdf::loadView('reports.traffic-page-pdf', [
                'report' => $report,
                'customers' => $customers,
                'dateFrom' => $this->appliedDateFrom,
                'dateTo' => $this->appliedDateTo,
                'generatedAt' => now('America/Bogota'),
            ])->setPaper('a4', 'landscape');
            $filename = 'reporte-trafico-pagina-'.Carbon::parse($this->appliedDateFrom)->format('Ymd').'-'.Carbon::parse($this->appliedDateTo)->format('Ymd').'.pdf';
            $contents = $pdf->output();
        } catch (Throwable $exception) {
            Log::error('Could not render Google Analytics traffic report PDF.', ['exception' => $exception]);
            $this->addError('report', 'No se pudo generar el PDF. Inténtalo de nuevo y, si continúa, revisa el registro del servidor.');
            return null;
        }

        return response()->streamDownload(static function () use ($contents): void {
            echo $contents;
        }, $filename, ['Content-Type' => 'application/pdf']);
    }

    public function clearFilters(): void
    {
        $this->resetErrorBag();
        $this->report = null;
        $this->selectedReport = null;
        $this->hasSearched = false;
        $this->customerIds = [];
        $this->customerSearch = '';
        $this->dateTo = $this->yesterday();
        $this->dateFrom = Carbon::parse($this->dateTo)->startOfMonth()->toDateString();
        $this->reportStatus = 'idle';
        $this->reportStatusKey = null;
        $this->reportResultCacheKey = null;
        $this->investmentStatusKey = null;
        $this->investmentResultKey = null;
        $this->investmentStatus = 'idle';
        $this->googleAdsStatusKey = null;
        $this->googleAdsResultKey = null;
        $this->googleAdsStatus = 'idle';
        $this->reportPropertyIds = [];
        $this->submittedFiltersFingerprint = null;
        $this->appliedDateFrom = '';
        $this->appliedDateTo = '';
        $this->appliedCustomerIds = [];
    }

    public function selectVisibleCustomers(): void
    {
        $visibleIds = array_map('intval', array_column($this->filteredCustomerOptions(), 'id'));
        $this->customerIds = array_values(array_unique(array_merge(
            array_map('intval', $this->customerIds),
            $visibleIds
        )));
        $this->resetErrorBag('customerIds');
    }

    public function clearCustomerSelection(): void
    {
        $this->customerIds = [];
        $this->resetErrorBag('customerIds');
    }

    private function filteredCustomerOptions(): array
    {
        $search = mb_strtolower(trim($this->customerSearch));

        return collect($this->customerOptions)
            ->filter(function (array $customer) use ($search): bool {
                if ($search === '') return true;

                return str_contains(mb_strtolower((string) ($customer['name'] ?? '')), $search)
                    || str_contains((string) ($customer['id'] ?? ''), $search);
            })
            ->values()
            ->all();
    }

    private function validateFilters(): void
    {
        $this->validate([
            'dateFrom' => ['required', 'date', 'before_or_equal:dateTo', 'before_or_equal:'.$this->yesterday()],
            'dateTo' => ['required', 'date', 'after_or_equal:dateFrom', 'before_or_equal:'.$this->yesterday()],
            'customerIds' => ['required', 'array', 'min:1'],
            'customerIds.*' => ['required', 'integer', 'distinct'],
        ], [
            'dateTo.before_or_equal' => 'La fecha final no puede ser posterior a ayer.',
            'dateFrom.before_or_equal' => 'El periodo debe iniciar antes de la fecha final y no puede incluir hoy.',
            'customerIds.min' => 'Selecciona al menos un cliente.',
        ]);

        $customerIds = array_values(array_unique(array_map('intval', $this->customerIds)));
        abort_unless(array_diff($customerIds, Auth::user()->accessibleCustomerIds()) === [], 403,
            'Solo puedes consultar clientes asociados a tu usuario.');
    }

    public function render()
    {
        $allCustomers = $this->customerOptions;
        $customers = $this->filteredCustomerOptions();
        $report = is_array($this->report) ? $this->report : null;
        if ($report !== null) {
            // Livewire can rehydrate an older or incomplete public report payload; normalize its view contract.
            $report['channels'] = array_values(array_map(fn ($channel) => array_merge(
                ['name' => '(not set)', 'users' => 0, 'new_users' => 0, 'change_percent' => null],
                is_array($channel) ? $channel : []
            ), is_array($report['channels'] ?? null) ? $report['channels'] : []));
            $report['days'] = array_values(array_map(fn ($day) => array_merge(
                ['label' => '', 'channels' => []],
                is_array($day) ? $day : [],
                ['channels' => is_array($day) && is_array($day['channels'] ?? null) ? array_values($day['channels']) : []]
            ), is_array($report['days'] ?? null) ? $report['days'] : []));
            $report['channel_names'] = array_values(array_map('strval', is_array($report['channel_names'] ?? null) ? $report['channel_names'] : []));
            if ($report['channel_names'] === [] && $report['channels'] !== []) {
                $report['channel_names'] = array_values(array_map('strval', array_column($report['channels'], 'name')));
            }
            $report['property_names'] = array_values(array_map('strval', is_array($report['property_names'] ?? null) ? $report['property_names'] : []));
            $report['cities'] = array_values(array_map(fn ($city) => array_merge(
                ['name' => '(not set)', 'users' => 0, 'percent' => 0],
                is_array($city) ? $city : []
            ), is_array($report['cities'] ?? null) ? $report['cities'] : []));
            $report['pages'] = array_values(array_map(fn ($page) => array_merge(
                ['title' => '(not set)', 'url' => '', 'users' => 0],
                is_array($page) ? $page : []
            ), is_array($report['pages'] ?? null) ? $report['pages'] : []));
            $report['totals'] = array_merge(
                ['users' => 0, 'new_users' => 0, 'city_users' => 0],
                is_array($report['totals'] ?? null) ? $report['totals'] : []
            );
            $report['properties'] = (int) ($report['properties'] ?? 0);
        }

        $channelSeries = [];
        $cityPalette = ['#84cc16', '#f97316', '#ec4899', '#3b82f6', '#06b6d4', '#0ea5e9', '#22d3ee', '#f59e0b', '#8b5cf6', '#a855f7'];
        $cityDonut = 'conic-gradient(#334155 0% 100%)';
        $comparisonMaximum = 1;
        if ($report) {
            $dailyValues = collect($report['days'])->flatMap(fn (array $day) => $day['channels'])->all();
            $dailyMaximum = max([1, ...$dailyValues]);
            $dayCount = max(1, count($report['days']) - 1);
            foreach ($report['channel_names'] as $channelIndex => $channelName) {
                $points = [];
                foreach ($report['days'] as $dayIndex => $day) {
                    $x = 44 + ($dayIndex * 700 / $dayCount);
                    $y = 190 - (($day['channels'][$channelIndex] ?? 0) / $dailyMaximum * 160);
                    $points[] = number_format($x, 1, '.', '').','.number_format($y, 1, '.', '');
                }
                $channelSeries[] = [
                    'name' => $channelName,
                    'color' => ['#7c3aed', '#14b8a6', '#ec4899', '#f59e0b', '#3b82f6', '#84cc16', '#06b6d4', '#f97316', '#a855f7', '#64748b'][$channelIndex % 10],
                    'points' => implode(' ', $points),
                    'total' => array_sum(array_map(fn (array $day) => $day['channels'][$channelIndex] ?? 0, $report['days'])),
                ];
            }

            $cityStops = [];
            $cityOffset = 0.0;
            foreach ($report['cities'] as $index => $city) {
                $end = min(100, $cityOffset + (float) $city['percent']);
                $cityStops[] = $cityPalette[$index % count($cityPalette)].' '.$cityOffset.'% '.$end.'%';
                $cityOffset = $end;
            }
            if ($cityOffset < 100) {
                $cityStops[] = '#334155 '.$cityOffset.'% 100%';
            }
            if ($cityStops !== []) {
                $cityDonut = 'conic-gradient('.implode(', ', $cityStops).')';
            }
            $comparisonMaximum = max(1, ...array_column($report['channels'], 'users'));
        }

        return view('livewire.reports.traffic-page-report', [
            'customers' => $customers,
            'totalCustomerOptions' => count($this->customerOptions),
            'appliedCustomerNames' => collect($allCustomers)->whereIn('id', $this->appliedCustomerIds)->pluck('name')->values()->all(),
            'report' => $report,
            'availableReports' => $this->availableReports(),
            'channelSeries' => $channelSeries,
            'cityPalette' => $cityPalette,
            'cityDonut' => $cityDonut,
            'comparisonMaximum' => $comparisonMaximum,
            'hasDailyChannelData' => collect($channelSeries)->contains(fn (array $series) => $series['total'] > 0),
            'hasCityData' => $report !== null && $report['cities'] !== [],
            'hasComparisonData' => $report !== null && $report['channels'] !== [],
            'reportIsPending' => in_array($this->reportStatus, ['queued', 'processing'], true),
            'investmentReportIsPending' => in_array($this->investmentStatus, ['queued', 'processing'], true),
            'googleAdsReportIsPending' => in_array($this->googleAdsStatus, ['queued', 'processing'], true),
            'metaAdsReportIsPending' => in_array($this->metaAdsStatus, ['queued', 'processing'], true),
            // Keep report totals in the Livewire view data, independent of Blade-local scope.
            'totalUsers' => array_sum(array_column($report['channels'] ?? [], 'users')),
            'totalChangePercent' => $this->aggregateChannelChange($report['channels'] ?? []),
            'newUsers' => (int) data_get($report, 'totals.new_users', 0),
            'propertyCount' => (int) ($report['properties'] ?? 0),
        ]);
    }

    /** Queue each active report the current user can view for the currently submitted filters. */
    private function queueAvailableReports(): void
    {
        $reports = $this->availableReports();
        if ($reports === []) {
            $this->addError('report', 'No tienes permisos para ver reportes activos.');
            return;
        }

        if (! collect($reports)->contains('slug', 'trafico-pagina')) {
            return;
        }

        $customerIds = array_values(array_unique(array_map('intval', $this->customerIds)));
        $properties = GoogleAnalyticsProperty::query()
            ->whereHas('customers', fn ($query) => $query->whereIn('customers.id', $customerIds))
            ->orderBy('google_property_id')
            ->get(['id', 'google_property_id', 'display_name']);

        if ($properties->isEmpty()) {
            $this->reportStatus = 'failed';
            $this->addError('report', 'No hay propiedades GA4 asignadas a los clientes seleccionados.');
            return;
        }

        $this->reportPropertyIds = $properties->modelKeys();
        $this->reportResultCacheKey = GoogleAnalyticsTrafficReportService::cacheKey(
            $properties->pluck('google_property_id')->all(), $this->dateFrom, $this->dateTo
        );
        // Shared status prevents duplicate jobs when two authorized users request identical filters.
        $this->reportStatusKey = 'google-analytics:traffic:status:'.hash('sha256', $this->reportResultCacheKey);

        if (Cache::has($this->reportResultCacheKey)) {
            Cache::put($this->reportStatusKey, ['state' => 'ready'], now()->addMinutes(60));
            $this->reportStatus = 'ready';
            return;
        }

        $existingStatus = Cache::get($this->reportStatusKey);
        if (in_array($existingStatus['state'] ?? null, ['queued', 'processing'], true)) {
            $this->reportStatus = $existingStatus['state'];
            return;
        }

        Cache::put($this->reportStatusKey, ['state' => 'queued'], now()->addMinutes(20));
        $this->reportStatus = 'queued';
        GenerateTrafficPageReportJob::dispatch(
            $this->reportPropertyIds, $this->dateFrom, $this->dateTo, $this->reportStatusKey
        );
        $this->refreshReportStatus();
    }

    /** Start one shared Meta/Google Ads query for both investment report cards. */
    private function queueInvestmentReports(): void
    {
        $user = Auth::user();
        $canOpenInvestmentReport = $user?->hasPermission(PermissionCatalog::PREFIX.'.reportes_inversion_general.ver')
            || $user?->hasPermission(PermissionCatalog::PREFIX.'.reportes_inversion_cliente.ver');
        if (!$canOpenInvestmentReport) return;

        $ids = array_values(array_unique(array_map('intval', $this->appliedCustomerIds)));
        sort($ids);
        $keys = BudgetInvestmentReportService::reportKeys($ids, $this->appliedDateFrom, $this->appliedDateTo, false);
        $this->investmentResultKey = $keys['result'];
        $this->investmentStatusKey = $keys['status'];
        if (Cache::has($this->investmentResultKey)) {
            $this->investmentStatus = 'ready';
            return;
        }
        $existing = Cache::get($this->investmentStatusKey);
        if (in_array($existing['state'] ?? null, ['queued', 'processing'], true)) {
            $this->investmentStatus = $existing['state'];
            return;
        }
        Cache::put($this->investmentStatusKey, ['state' => 'queued', 'queued_at' => now()->timestamp], now()->addMinutes(30));
        $this->investmentStatus = 'queued';
        BuildBudgetInvestmentReportJob::dispatch(
            $ids, $this->appliedDateFrom, $this->appliedDateTo, false,
            $this->investmentResultKey, $this->investmentStatusKey
        );
    }

    /** Submit the dedicated Google Ads report when the common report filters are applied. */
    private function queueGoogleAdsReport(): void
    {
        if (!Auth::user()?->hasPermission(PermissionCatalog::PREFIX.'.reportes_google_ads.ver')) return;
        $ids = array_values(array_unique(array_map('intval', $this->appliedCustomerIds)));
        sort($ids);
        $keys = GoogleAdsPerformanceReportService::reportKeys($ids, $this->appliedDateFrom, $this->appliedDateTo);
        $this->googleAdsResultKey = $keys['result'];
        $this->googleAdsStatusKey = $keys['status'];
        if (Cache::has($this->googleAdsResultKey)) {
            Cache::put($this->googleAdsStatusKey, ['state' => 'ready'], now()->addHour());
            $this->googleAdsStatus = 'ready';
            return;
        }
        $existing = Cache::get($this->googleAdsStatusKey);
        if (in_array($existing['state'] ?? null, ['queued', 'processing'], true)) {
            $this->googleAdsStatus = $existing['state'];
            return;
        }
        Cache::put($this->googleAdsStatusKey, ['state' => 'queued', 'queued_at' => now()->timestamp], now()->addMinutes(30));
        $this->googleAdsStatus = 'queued';
        BuildGoogleAdsPerformanceReportJob::dispatch($ids, $this->appliedDateFrom, $this->appliedDateTo, $this->googleAdsResultKey, $this->googleAdsStatusKey);
    }

    private function refreshGoogleAdsStatus(): void
    {
        if (!$this->googleAdsStatusKey || !$this->googleAdsResultKey || !$this->hasSearched) return;
        abort_unless(array_diff($this->appliedCustomerIds, Auth::user()->accessibleCustomerIds()) === [], 403);
        if (Cache::has($this->googleAdsResultKey)) { $this->googleAdsStatus = 'ready'; return; }
        $state = Cache::get($this->googleAdsStatusKey);
        if (!$state) { $this->googleAdsStatus = 'stalled'; return; }
        $name = ($state['state'] ?? '') === 'queued' ? 'queued_at' : 'processing_at';
        if (in_array($state['state'] ?? null, ['queued', 'processing'], true)) {
            $state[$name] ??= now()->timestamp;
            Cache::put($this->googleAdsStatusKey, $state, now()->addMinutes(30));
            $limit = $name === 'queued_at' ? 180 : 900;
            $this->googleAdsStatus = now()->timestamp - (int) $state[$name] > $limit ? 'stalled' : $state['state'];
            return;
        }
        $this->googleAdsStatus = $state['state'] ?? 'stalled';
    }

    private function queueMetaAdsReport(): void
    {
        if (!Auth::user()?->hasPermission(PermissionCatalog::PREFIX.'.reportes_meta_ads.ver')) return;
        $ids = array_values(array_unique(array_map('intval', $this->appliedCustomerIds)));
        sort($ids);
        $keys = MetaAdsPerformanceReportService::reportKeys($ids, $this->appliedDateFrom, $this->appliedDateTo);
        $this->metaAdsResultKey = $keys['result'];
        $this->metaAdsStatusKey = $keys['status'];
        if (Cache::has($this->metaAdsResultKey)) {
            Cache::put($this->metaAdsStatusKey, ['state' => 'ready'], now()->addHour());
            $this->metaAdsStatus = 'ready';
            return;
        }
        $existing = Cache::get($this->metaAdsStatusKey);
        if (in_array($existing['state'] ?? null, ['queued', 'processing'], true)) {
            $this->metaAdsStatus = $existing['state'];
            return;
        }
        Cache::put($this->metaAdsStatusKey, ['state' => 'queued', 'queued_at' => now()->timestamp], now()->addMinutes(30));
        $this->metaAdsStatus = 'queued';
        BuildMetaAdsPerformanceReportJob::dispatch($ids, $this->appliedDateFrom, $this->appliedDateTo, $this->metaAdsResultKey, $this->metaAdsStatusKey);
    }

    private function refreshMetaAdsStatus(): void
    {
        if (!$this->metaAdsStatusKey || !$this->metaAdsResultKey || !$this->hasSearched) return;
        abort_unless(array_diff($this->appliedCustomerIds, Auth::user()->accessibleCustomerIds()) === [], 403);
        if (Cache::has($this->metaAdsResultKey)) { $this->metaAdsStatus = 'ready'; return; }
        $state = Cache::get($this->metaAdsStatusKey);
        if (!$state) { $this->metaAdsStatus = 'stalled'; return; }
        $statusName = ($state['state'] ?? '') === 'queued' ? 'queued_at' : 'processing_at';
        if (in_array($state['state'] ?? null, ['queued', 'processing'], true)) {
            $state[$statusName] ??= now()->timestamp;
            Cache::put($this->metaAdsStatusKey, $state, now()->addMinutes(30));
            $limit = $statusName === 'queued_at' ? 180 : 900;
            $this->metaAdsStatus = now()->timestamp - (int) $state[$statusName] > $limit ? 'stalled' : $state['state'];
            return;
        }
        $this->metaAdsStatus = $state['state'] ?? 'stalled';
    }

    /** Reuse the report queue if the cached PDF source expired. */
    private function queueReportAgainForPdf(): void
    {
        if ($this->reportPropertyIds === [] || ! $this->reportStatusKey) {
            return;
        }

        $status = Cache::get($this->reportStatusKey, []);
        if (in_array($status['state'] ?? null, ['queued', 'processing'], true)) {
            $this->reportStatus = $status['state'];
            return;
        }

        Cache::put($this->reportStatusKey, ['state' => 'queued'], now()->addMinutes(20));
        $this->reportStatus = 'queued';
        $this->report = null;
        GenerateTrafficPageReportJob::dispatch(
            $this->reportPropertyIds,
            $this->appliedDateFrom,
            $this->appliedDateTo,
            $this->reportStatusKey
        );
    }

    /** Active catalog cards are filtered by the same view permission enforced by the report action. */
    private function availableReports(): array
    {
        return collect(config('reports.catalog', []))
            ->filter(fn (array $report) => ($report['active'] ?? false)
                && Auth::user()?->hasPermission($report['permission'] ?? ''))
            ->map(fn (array $report, string $slug) => $report + ['slug' => $slug])
            ->values()
            ->all();
    }

    /** Tie cached results to the exact filter submission, including the selected customer scope. */
    private function filtersFingerprint(): string
    {
        $customerIds = array_values(array_unique(array_map('intval', $this->customerIds)));
        sort($customerIds);

        return hash('sha256', json_encode([
            'date_from' => $this->dateFrom,
            'date_to' => $this->dateTo,
            'customer_ids' => $customerIds,
        ], JSON_THROW_ON_ERROR));
    }

    /** Calculate the overall change from summed current and previous channel totals. */
    private function aggregateChannelChange(array $channels): ?float
    {
        $previousUsers = array_sum(array_column($channels, 'previous_users'));
        if ($previousUsers <= 0) {
            return null;
        }

        $currentUsers = array_sum(array_column($channels, 'users'));

        return (($currentUsers - $previousUsers) / $previousUsers) * 100;
    }

    private function yesterday(): string
    {
        return now('America/Bogota')->startOfDay()->subDay()->toDateString();
    }
}
