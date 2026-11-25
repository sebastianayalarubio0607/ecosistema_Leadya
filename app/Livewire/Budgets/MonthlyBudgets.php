<?php

namespace App\Livewire\Budgets;

use App\Models\Customer;
use App\Models\Currency;
use App\Models\MonthlyBudget;
use App\Models\MonthlyBudgetHistory;
use App\Models\Source;
use App\Http\Services\Reports\BudgetInvestmentReportService;
use App\Jobs\BuildBudgetInvestmentReportJob;
use App\Services\AccessControl\PermissionCatalog;
use App\Services\MonthlyEntityBudgets;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\QueryException;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

#[Layout('layouts.app')]
class MonthlyBudgets extends Component
{
    public string $filterMonth = '';
    public string $filterPlatform = '';
    public string $filterCustomer = '';
    public ?int $editingId = null;
    public string $customerId = '';
    public string $platform = 'meta';
    public string $month = '';
    public string $amount = '';
    public bool $showForm = false;
    public array $expandedCustomerIds = [];
    #[Locked]
    public string $investmentState = 'idle';
    #[Locked]
    public string $investmentResultKey = '';
    #[Locked]
    public string $investmentStatusKey = '';
    #[Locked]
    public string $investmentPeriodLabel = '';
    #[Locked]
    public ?int $historyBudgetId = null;

    public function mount(): void
    {
        $this->checkPermission('ver');
        $this->filterMonth = now()->format('Y-m');
        $this->month = $this->filterMonth;
        $this->loadInvestmentForSelectedMonth();
    }

    public function updatedFilterMonth(): void
    {
        $this->loadInvestmentForSelectedMonth();
    }

    public function updatedFilterCustomer(): void
    {
        $this->loadInvestmentForSelectedMonth();
    }

    public function refreshInvestmentStatus(): void
    {
        if (! $this->investmentStatusKey || ! $this->investmentResultKey) return;
        abort_unless(array_diff($this->investmentCustomerIds(), Auth::user()->accessibleCustomerIds()) === [], 403);

        if (Cache::has($this->investmentResultKey)) {
            $this->investmentState = 'ready';
            return;
        }

        $status = Cache::get($this->investmentStatusKey);
        $state = $status['state'] ?? null;
        if ($state === 'queued' && now()->timestamp - (int) ($status['queued_at'] ?? now()->timestamp) > 180) {
            $state = 'stalled';
        } elseif ($state === 'processing' && now()->timestamp - (int) ($status['processing_at'] ?? now()->timestamp) > 900) {
            $state = 'stalled';
        }
        $this->investmentState = in_array($state, ['queued', 'processing', 'failed', 'stalled'], true) ? $state : 'expired';
    }

    public function retryInvestmentQuery(): void
    {
        $this->checkPermission('ver');
        $this->loadInvestmentForSelectedMonth(force: true);
    }

    public function newBudget(): void
    {
        $this->checkPermission('crear');
        $this->reset(['editingId', 'customerId', 'amount']);
        $this->platform = 'meta';
        $this->month = now()->format('Y-m');
        $this->showForm = true;
    }

    public function editBudget(int $id): void
    {
        $budget = $this->findAccessibleBudget($id);
        $this->checkPermission('editar');
        $this->authorizeEditPeriod($budget);
        $this->editingId = $budget->id;
        $this->customerId = (string) $budget->customer_id;
        $this->platform = $budget->platform;
        $this->month = $budget->budget_month->format('Y-m');
        $this->amount = (string) $budget->amount;
        $this->showForm = true;
    }

    public function save(): void
    {
        $user = Auth::user();
        abort_unless($user, 403);
        if ($this->editingId) {
            $existing = $this->findAccessibleBudget($this->editingId);
            $this->checkPermission('editar');
            $this->authorizeEditPeriod($existing);
        } else {
            $this->checkPermission('crear');
        }
        $this->validate([
            'customerId' => ['required', 'integer'],
            'platform' => ['required', 'string', Rule::exists('sources', 'code')],
            'month' => ['required', 'date_format:Y-m'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:999999999999.99'],
        ]);
        $customer = Customer::query()->whereKey((int) $this->customerId)->firstOrFail();
        abort_unless(in_array($customer->id, $user->accessibleCustomerIds(), true), 403);
        $currency = $customer->defaultCurrency?->code;
        if (!$currency) {
            $this->addError('amount', 'Configura primero la moneda predeterminada del cliente.');
            return;
        }
        $date = Carbon::createFromFormat('!Y-m', $this->month)->startOfMonth()->toDateString();
        if (Carbon::parse($date)->lt(now()->startOfMonth())) {
            $this->checkPermission('modificar_meses_anteriores');
        }

        if (! $this->editingId && MonthlyBudget::query()
            ->where('customer_id', $customer->id)
            ->where('platform', $this->platform)
            ->whereDate('budget_month', $date)
            ->exists()) {
            $this->addError('platform', 'Ya existe un presupuesto para este cliente, plataforma y mes. Despliega el cliente en la tabla y edita el presupuesto existente.');
            return;
        }

        $budgetCustomerId = $existing->customer_id ?? $customer->id;
        try {
            DB::transaction(function () use ($customer, $currency, $date, $user, $budgetCustomerId): void {
                Customer::query()->whereKey($budgetCustomerId)->lockForUpdate()->firstOrFail();
                $budget = $this->editingId ? $this->findAccessibleBudget($this->editingId) : null;
                $old = $budget?->only(['customer_id', 'platform', 'budget_month', 'amount', 'currency_code']);
                $budget ??= new MonthlyBudget();
                $savedCustomerId = $budget->exists ? $budget->customer_id : $customer->id;
                $savedPlatform = $budget->exists ? $budget->platform : $this->platform;
                $savedMonth = $budget->exists ? $budget->budget_month->toDateString() : $date;
                MonthlyEntityBudgets::assertPlatformLimit($savedCustomerId, $savedPlatform, $savedMonth, (int) round((float) $this->amount * 100), 'amount');
                $budget->fill([
                    'customer_id' => $savedCustomerId, 'platform' => $savedPlatform, 'budget_month' => $savedMonth,
                    'amount' => $this->amount, 'currency_code' => $budget->exists ? $budget->currency_code : $currency,
                    'created_by' => $budget->exists ? $budget->created_by : $user->id, 'updated_by' => $user->id,
                ])->save();
                MonthlyBudgetHistory::create([
                    'monthly_budget_id' => $budget->id, 'user_id' => $user->id,
                    'action' => $old ? 'updated' : 'created', 'old_values' => $old,
                    'new_values' => $budget->only(['customer_id', 'platform', 'budget_month', 'amount', 'currency_code']),
                ]);
            });
        } catch (QueryException $exception) {
            if (($exception->errorInfo[1] ?? null) !== 1062) {
                throw $exception;
            }

            $this->addError('platform', 'Ya existe un presupuesto para este cliente, plataforma y mes. Despliega el cliente en la tabla y edita el presupuesto existente.');
            return;
        }
        $this->showForm = false;
        $this->dispatch('notify', message: 'Presupuesto guardado.');
    }

    public function showHistory(int $id): void
    {
        $this->findAccessibleBudget($id);
        $this->historyBudgetId = $id;
    }

    public function closeHistory(): void { $this->historyBudgetId = null; }

    public function toggleCustomer(int $customerId): void
    {
        abort_unless(in_array($customerId, Auth::user()->accessibleCustomerIds(), true), 403);
        if (in_array($customerId, $this->expandedCustomerIds, true)) {
            $this->expandedCustomerIds = array_values(array_diff($this->expandedCustomerIds, [$customerId]));
            return;
        }

        $this->expandedCustomerIds[] = $customerId;
    }

    public function render()
    {
        $ids = Auth::user()->accessibleCustomerIds();
        $customerQuery = Customer::query()->with('defaultCurrency')->whereKey($ids)->orderBy('name');
        if ($this->filterCustomer !== '') $customerQuery->whereKey($this->filterCustomer);
        $customers = $customerQuery->paginate(20);

        $budgetQuery = MonthlyBudget::query()->with('updater')->whereIn('customer_id', $customers->getCollection()->modelKeys());
        if ($this->filterMonth !== '') $budgetQuery->whereYear('budget_month', substr($this->filterMonth, 0, 4))->whereMonth('budget_month', substr($this->filterMonth, 5, 2));
        if ($this->filterPlatform !== '') $budgetQuery->where('platform', $this->filterPlatform);
        $budgets = $budgetQuery->orderBy('platform')->get()->groupBy('customer_id');
        $investmentReport = $this->investmentState === 'ready' && $this->investmentResultKey !== ''
            ? Cache::get($this->investmentResultKey)
            : null;
        $investmentsByCustomer = [];
        foreach (($investmentReport['accounts'] ?? []) as $account) {
            foreach ($account['selected_customer_ids'] ?? [] as $customerId) {
                $customerId = (int) $customerId;
                $platform = $account['platform'];
                $investmentsByCustomer[$customerId][$platform] ??= [
                    'spend_by_currency' => [], 'shared_by_currency' => [], 'error' => null,
                ];
                if (! empty($account['error'])) {
                    $investmentsByCustomer[$customerId][$platform]['error'] = true;
                    continue;
                }

                $currency = $account['currency'] ?: 'N/D';
                $bucket = ! empty($account['shared']) ? 'shared_by_currency' : 'spend_by_currency';
                $investmentsByCustomer[$customerId][$platform][$bucket][$currency] =
                    ($investmentsByCustomer[$customerId][$platform][$bucket][$currency] ?? 0) + (float) $account['spend'];
            }
        }
        $investmentTotalsByCustomer = [];
        $sharedInvestmentTotalsByCustomer = [];
        foreach ($investmentsByCustomer as $customerId => $platforms) {
            foreach ($platforms as $platform) {
                foreach ($platform['spend_by_currency'] as $currency => $amount) {
                    $investmentTotalsByCustomer[$customerId][$currency] =
                        ($investmentTotalsByCustomer[$customerId][$currency] ?? 0) + $amount;
                }
                foreach ($platform['shared_by_currency'] as $currency => $amount) {
                    $sharedInvestmentTotalsByCustomer[$customerId][$currency] =
                        ($sharedInvestmentTotalsByCustomer[$customerId][$currency] ?? 0) + $amount;
                }
            }
        }

        return view('livewire.budgets.monthly-budgets', [
            'budgetCustomers' => $customers,
            'budgetsByCustomer' => $budgets,
            'customers' => Customer::query()->with('defaultCurrency')->whereKey($ids)->orderBy('name')->get(),
            'sources' => Source::query()->where('is_active', true)->orderBy('name')->get(),
            'investmentsByCustomer' => $investmentsByCustomer,
            'investmentTotalsByCustomer' => $investmentTotalsByCustomer,
            'sharedInvestmentTotalsByCustomer' => $sharedInvestmentTotalsByCustomer,
            'currencies' => Currency::query()->where('status', true)->orderBy('code')->get(),
            'history' => $this->historyBudgetId ? MonthlyBudgetHistory::with('user')->where('monthly_budget_id', $this->historyBudgetId)->latest()->get() : collect(),
        ]);
    }

    private function findAccessibleBudget(int $id): MonthlyBudget
    {
        return MonthlyBudget::query()->whereIn('customer_id', Auth::user()->accessibleCustomerIds())->findOrFail($id);
    }

    private function loadInvestmentForSelectedMonth(bool $force = false): void
    {
        $this->investmentResultKey = '';
        $this->investmentStatusKey = '';
        $this->investmentPeriodLabel = '';
        if (! preg_match('/^\d{4}-\d{2}$/', $this->filterMonth)) {
            $this->investmentState = 'month_required';
            return;
        }

        $from = Carbon::createFromFormat('!Y-m', $this->filterMonth)->startOfMonth();
        $to = $from->copy()->endOfMonth()->min(now()->subDay()->startOfDay());
        if ($to->lt($from)) {
            $this->investmentState = 'no_spend_yet';
            $this->investmentPeriodLabel = $from->format('m/Y');
            return;
        }

        $customerIds = $this->investmentCustomerIds();
        if ($customerIds === []) {
            $this->investmentState = 'no_customers';
            return;
        }

        $dateFrom = $from->toDateString();
        $dateTo = $to->toDateString();
        $this->investmentPeriodLabel = Carbon::parse($dateFrom)->format('d/m/Y').' al '.Carbon::parse($dateTo)->format('d/m/Y');
        $keys = BudgetInvestmentReportService::reportKeys($customerIds, $dateFrom, $dateTo, false);
        $this->investmentResultKey = $keys['result'];
        $this->investmentStatusKey = $keys['status'];

        if ($force) {
            Cache::forget($this->investmentResultKey);
            Cache::forget($this->investmentStatusKey);
        }

        if (! $force && Cache::has($this->investmentResultKey)) {
            $this->investmentState = 'ready';
            return;
        }

        $status = Cache::get($this->investmentStatusKey);
        if (! $force && in_array($status['state'] ?? null, ['queued', 'processing', 'failed'], true)) {
            $this->investmentState = $status['state'];
            return;
        }

        Cache::put($this->investmentStatusKey, ['state' => 'queued', 'queued_at' => now()->timestamp], now()->addMinutes(30));
        $this->investmentState = 'queued';
        BuildBudgetInvestmentReportJob::dispatch($customerIds, $dateFrom, $dateTo, false, $this->investmentResultKey, $this->investmentStatusKey);
    }

    private function investmentCustomerIds(): array
    {
        $ids = Auth::user()->accessibleCustomerIds();
        if ($this->filterCustomer !== '') {
            $ids = array_values(array_intersect($ids, [(int) $this->filterCustomer]));
        }

        return array_values(array_unique(array_map('intval', $ids)));
    }

    private function authorizeEditPeriod(MonthlyBudget $budget): void
    {
        $month = $budget->budget_month->startOfMonth();
        $this->checkPermission($month->lt(now()->startOfMonth()) ? 'modificar_meses_anteriores' : 'modificar_mes');
    }

    private function checkPermission(string $action): void
    {
        abort_unless(Auth::user()?->hasPermission(PermissionCatalog::PREFIX.'.presupuestos.'.$action), 403);
    }
}
