<?php

namespace App\Livewire\Reports;

use App\Jobs\BuildBudgetInvestmentReportJob;
use App\Http\Services\Reports\BudgetInvestmentReportService;
use App\Models\Customer;
use App\Services\AccessControl\PermissionCatalog;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('layouts.app')]
class BudgetInvestmentReport extends Component
{
    #[Url]
    public string $dateFrom = '';
    #[Url]
    public string $dateTo = '';
    #[Url]
    public array $customerIds = [];
    #[Locked]
    public string $type = 'general';
    public bool $convert = false;
    #[Locked]
    public ?array $report = null;
    #[Locked]
    public string $reportState = 'idle';
    #[Locked]
    public ?string $reportResultKey = null;
    #[Locked]
    public ?string $reportStatusKey = null;
    #[Locked]
    public array $appliedCustomerIds = [];
    public ?string $errorMessage = null;

    public function mount(string $type = 'general'): void
    {
        abort_unless(in_array($type, ['general', 'cliente'], true), 404);
        $this->type = $type;
        $this->checkPermission('ver');
        $end = now()->subDay()->toDateString();
        $this->dateFrom = $this->dateFrom ?: Carbon::parse($end)->startOfMonth()->toDateString();
        $this->dateTo = $this->dateTo ?: $end;
        $this->customerIds = $this->customerIds ?: Auth::user()->accessibleCustomerIds();
        $this->loadCachedSearch();
    }

    public function search(): void
    {
        $this->checkPermission('ver');
        $maxDate = now()->subDay()->toDateString();
        $this->validate([
            'dateFrom' => ['required', 'date', 'before_or_equal:dateTo', 'before_or_equal:'.$maxDate],
            'dateTo' => ['required', 'date', 'after_or_equal:dateFrom', 'before_or_equal:'.$maxDate],
            'customerIds' => ['required', 'array', 'min:1'], 'customerIds.*' => ['integer', 'distinct'],
            'convert' => ['boolean'],
        ], ['customerIds.min' => 'Selecciona al menos un cliente.', 'dateTo.before_or_equal' => 'Solo puedes consultar hasta ayer.']);
        $ids = array_values(array_unique(array_map('intval', $this->customerIds)));
        abort_unless(array_diff($ids, Auth::user()->accessibleCustomerIds()) === [], 403);
        $this->customerIds = $ids;
        $this->report = null;
        $this->errorMessage = null;
        $this->appliedCustomerIds = $ids;
        $keys = BudgetInvestmentReportService::reportKeys($ids, $this->dateFrom, $this->dateTo, $this->convert);
        $this->reportResultKey = $keys['result'];
        $this->reportStatusKey = $keys['status'];
        if ($cached = \Illuminate\Support\Facades\Cache::get($this->reportResultKey)) {
            $this->report = $this->formatReport($cached);
            $this->reportState = 'ready';
            return;
        }
        $existing = \Illuminate\Support\Facades\Cache::get($this->reportStatusKey);
        if (in_array($existing['state'] ?? null, ['queued', 'processing'], true)) {
            $this->reportState = $existing['state'];
            return;
        }
        \Illuminate\Support\Facades\Cache::put($this->reportStatusKey, ['state' => 'queued', 'queued_at' => now()->timestamp], now()->addMinutes(30));
        $this->reportState = 'queued';
        BuildBudgetInvestmentReportJob::dispatch($ids, $this->dateFrom, $this->dateTo, $this->convert, $this->reportResultKey, $this->reportStatusKey);
    }

    public function refreshStatus(): void
    {
        if (!$this->reportStatusKey || !$this->reportResultKey) return;
        $accessible = Auth::user()->accessibleCustomerIds();
        abort_unless(array_diff($this->appliedCustomerIds, $accessible) === [], 403);
        $status = \Illuminate\Support\Facades\Cache::get($this->reportStatusKey);
        if (!$status) {
            $this->reportState = 'stalled';
            $this->errorMessage = 'No hay un worker procesando reportes. Reinicia composer dev o inicia el worker de reportes e inténtalo de nuevo.';
            return;
        }
        if (($status['state'] ?? null) === 'queued') {
            $status['queued_at'] ??= now()->timestamp;
            \Illuminate\Support\Facades\Cache::put($this->reportStatusKey, $status, now()->addMinutes(30));
            $this->reportState = now()->timestamp - (int) $status['queued_at'] > 180 ? 'stalled' : 'queued';
            if ($this->reportState === 'stalled') $this->errorMessage = 'El job sigue en cola tras 3 minutos. Verifica que esté activo el worker de reportes y vuelve a consultar.';
            return;
        }
        if (($status['state'] ?? null) === 'processing') {
            $status['processing_at'] ??= now()->timestamp;
            \Illuminate\Support\Facades\Cache::put($this->reportStatusKey, $status, now()->addMinutes(30));
            $this->reportState = now()->timestamp - (int) $status['processing_at'] > 900 ? 'stalled' : 'processing';
            if ($this->reportState === 'stalled') $this->errorMessage = 'El job lleva más de 15 minutos procesándose. Revisa los logs del worker de reportes.';
            return;
        }
        $this->reportState = $status['state'] ?? 'stalled';
        if ($this->reportState === 'ready') {
            $cached = \Illuminate\Support\Facades\Cache::get($this->reportResultKey);
            if ($cached) $this->report = $this->formatReport($cached);
            else $this->reportState = 'expired';
        } elseif ($this->reportState === 'failed') {
            $this->errorMessage = 'No se pudo completar la consulta de las plataformas. Revisa las credenciales y permisos de las cuentas seleccionadas e inténtalo nuevamente.';
        }
    }

    public function downloadPdf()
    {
        $this->checkPermission('descargar_pdf');
        abort_unless($this->report && $this->reportState === 'ready', 422, 'Consulta primero el reporte y espera a que los datos estén listos.');
        abort_unless(array_diff($this->appliedCustomerIds, Auth::user()->accessibleCustomerIds()) === [], 403,
            'Ya no tienes acceso a uno o más clientes de este reporte.');
        $view = $this->type === 'cliente' ? 'reports.budget-investment-client-pdf' : 'reports.budget-investment-general-pdf';
        $pdf = Pdf::loadView($view, ['report' => $this->report])->setPaper('a4', 'landscape')->output();
        $name = 'presupuesto-inversion-'.$this->type.'-'.$this->report['from'].'-'.$this->report['to'].'.pdf';
        return response()->streamDownload(static function () use ($pdf): void { echo $pdf; }, $name, ['Content-Type' => 'application/pdf']);
    }

    public function render()
    {
        if ($this->report) {
            abort_unless(array_diff($this->appliedCustomerIds, Auth::user()->accessibleCustomerIds()) === [], 403,
                'Ya no tienes acceso a uno o más clientes de este reporte.');
        }
        $permission = PermissionCatalog::PREFIX.'.reportes_inversion_'.$this->type.'.ver';
        abort_unless(Auth::user()?->hasPermission($permission), 403);
        return view('livewire.reports.budget-investment-report', [
            'customers' => Customer::query()->whereKey(Auth::user()->accessibleCustomerIds())->orderBy('name')->get(['id', 'name']),
            'canDownload' => Auth::user()?->hasPermission(PermissionCatalog::PREFIX.'.reportes_inversion_'.$this->type.'.descargar_pdf'),
        ]);
    }

    private function formatReport(array $data): array
    {
        return $this->type === 'cliente' ? $this->byCustomer($data) : $this->withGeneralOverview($data);
    }

    private function loadCachedSearch(): void
    {
        $ids = array_values(array_unique(array_map('intval', $this->customerIds)));
        if ($ids === [] || ! $this->dateFrom || ! $this->dateTo) return;
        abort_unless(array_diff($ids, Auth::user()->accessibleCustomerIds()) === [], 403);
        $keys = BudgetInvestmentReportService::reportKeys($ids, $this->dateFrom, $this->dateTo, $this->convert);
        $this->reportResultKey = $keys['result'];
        $this->reportStatusKey = $keys['status'];
        $this->appliedCustomerIds = $ids;
        if ($cached = \Illuminate\Support\Facades\Cache::get($this->reportResultKey)) {
            $this->report = $this->formatReport($cached);
            $this->reportState = 'ready';
            return;
        }
        $status = \Illuminate\Support\Facades\Cache::get($this->reportStatusKey);
        $state = $status['state'] ?? null;
        if (in_array($state, ['queued', 'processing', 'failed'], true)) {
            $this->reportState = $state;
            if ($state === 'failed') $this->errorMessage = 'La consulta de las plataformas falló. Verifica credenciales y accesos; puedes volver a consultar desde estos filtros.';
        } elseif ($state === 'ready') {
            $this->reportState = 'expired';
        }
    }

    private function byCustomer(array $data): array
    {
        foreach ($data['customers'] as &$customer) {
            $customer['budgets'] = array_values(array_filter($data['budgets'], fn ($b) => $b['customer_id'] === (int) $customer['id']));
            $customer['accounts'] = array_values(array_filter($data['accounts'], fn ($account) => !$account['shared'] && in_array((int) $customer['id'], $account['selected_customer_ids'], true)));
            $customer['shared_accounts'] = array_values(array_filter($data['shared_accounts'], fn ($account) => in_array((int) $customer['id'], $account['selected_customer_ids'], true)));
            foreach ($customer['budgets'] as &$budget) {
                $platformAccounts = array_filter($customer['accounts'], fn ($account) => $account['platform'] === $budget['platform']);
                if ($data['convert']) {
                    $amounts = [];
                    foreach ($platformAccounts as $account) {
                        $converted = $account['conversions'][$budget['currency']]['amount'] ?? null;
                        if ($converted !== null) $amounts[] = (float) $converted;
                    }
                    $budget['spend'] = $amounts === [] ? null : array_sum($amounts);
                    $budget['spend_currency'] = $budget['currency'];
                } else {
                    $sameCurrency = array_filter($platformAccounts, fn ($account) => $account['currency'] === $budget['currency']);
                    $budget['spend'] = $sameCurrency === [] && $platformAccounts !== [] ? null : array_sum(array_column($sameCurrency, 'spend'));
                    $budget['spend_currency'] = $budget['currency'];
                }

                $budget['execution_percent'] = $budget['spend'] !== null && (float) $budget['amount'] > 0
                    ? round(((float) $budget['spend'] / (float) $budget['amount']) * 100, 1)
                    : null;
            }
            unset($budget);

            $spendByCurrency = collect($customer['budgets'])->groupBy('currency')->map(
                fn ($rows) => $rows->sum(fn ($row) => $row['spend'] === null ? 0 : (float) $row['spend'])
            );
            $budgetByCurrency = collect($customer['budgets'])->groupBy('currency')->map(
                fn ($rows) => (float) $rows->sum('amount')
            );
            foreach ($customer['budgets'] as &$budget) {
                $currencySpend = (float) ($spendByCurrency[$budget['currency']] ?? 0);
                $currencyBudget = (float) ($budgetByCurrency[$budget['currency']] ?? 0);
                $budget['spend_share_percent'] = $currencySpend > 0 && $budget['spend'] !== null
                    ? round(((float) $budget['spend'] / $currencySpend) * 100, 1)
                    : 0.0;
                $budget['budget_share_percent'] = $currencyBudget > 0
                    ? round(((float) $budget['amount'] / $currencyBudget) * 100, 1)
                    : 0.0;
            }
            unset($budget);

            $customer['overview_by_currency'] = collect($customer['budgets'])->groupBy('currency')->map(
                fn ($rows, $currency) => [
                    'currency' => $currency,
                    'budget' => (float) $rows->sum('amount'),
                    'spend' => (float) $rows->sum(fn ($row) => $row['spend'] === null ? 0 : (float) $row['spend']),
                    'platforms' => $rows->map(fn ($row) => [
                        'name' => $row['platform'] === 'meta' ? 'Meta Ads' : 'Google Ads',
                        'platform' => $row['platform'],
                        'value' => $row['spend'] === null ? 0 : (float) $row['spend'],
                        'share_percent' => $row['spend_share_percent'],
                    ])->values()->all(),
                ]
            )->values()->all();
        }
        unset($customer);
        return $data;
    }

    private function withGeneralOverview(array $data): array
    {
        $groups = collect($data['platform_currency_rows'])->groupBy('currency');
        $data['overview_by_currency'] = [];
        $data['platform_currency_rows'] = $groups->flatMap(function ($rows, $currency) use (&$data): array {
            $totalSpend = (float) $rows->sum('spend');
            $totalBudget = (float) $rows->sum('budget');
            $decorated = $rows->map(function ($row) use ($totalSpend, $totalBudget): array {
                $row['spend_share_percent'] = $totalSpend > 0 ? round(((float) $row['spend'] / $totalSpend) * 100, 1) : 0.0;
                $row['budget_share_percent'] = $totalBudget > 0 ? round(((float) $row['budget'] / $totalBudget) * 100, 1) : 0.0;
                $row['execution_percent'] = (float) $row['budget'] > 0 ? round(((float) $row['spend'] / (float) $row['budget']) * 100, 1) : null;
                $row['gap'] = (float) $row['budget'] - (float) $row['spend'];
                $row['name'] = $row['platform'] === 'meta' ? 'Meta Ads' : 'Google Ads';
                return $row;
            })->values();

            $data['overview_by_currency'][] = [
                'currency' => (string) $currency,
                'budget' => $totalBudget,
                'spend' => $totalSpend,
                'execution_percent' => $totalBudget > 0 ? round(($totalSpend / $totalBudget) * 100, 1) : null,
                'platforms' => $decorated->map(fn ($row) => [
                    'name' => $row['name'], 'platform' => $row['platform'], 'value' => (float) $row['spend'],
                    'share_percent' => $row['spend_share_percent'],
                ])->all(),
            ];

            return $decorated->all();
        })->values()->all();

        return $data;
    }

    private function checkPermission(string $action): void
    {
        abort_unless(Auth::user()?->hasPermission(PermissionCatalog::PREFIX.'.reportes_inversion_'.$this->type.'.'.$action), 403);
    }
}
