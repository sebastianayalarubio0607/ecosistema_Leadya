<?php

namespace App\Livewire\Budgets;

use App\Http\Services\Reports\BudgetInvestmentReportService;
use App\Http\Services\Reports\ActiveCampaignsService;
use App\Http\Services\Reports\BudgetControlService;
use App\Jobs\BuildBudgetInvestmentReportJob;
use App\Models\CampaignDailyBudget;
use App\Models\CampaignDailyBudgetHistory;
use App\Models\CampaignEntityDailyBudget;
use App\Models\CampaignOperatingSchedule;
use App\Models\Customer;
use App\Models\MonthlyBudget;
use App\Models\MonthlyBudgetHistory;
use App\Models\Source;
use App\Services\AccessControl\PermissionCatalog;
use App\Services\MonthlyEntityBudgets;
use Illuminate\Support\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
class BudgetOverview extends Component
{
    use WithPagination;

    public string $dateFrom = '';
    public string $dateTo = '';
    public string $customerId = '';
    public string $platform = '';
    public string $campaignSearch = '';
    public string $campaignStatus = '';
    public string $campaignBudgetMonth = '';
    public string $controlMonth = '';
    public string $controlPlatform = 'google';
    public string $planTotal = '';
    public string $planMetaPercent = '';
    public array $groupAllocationInputs = [];
    #[Locked]
    public string $loadedControlMonth = '';
    #[Locked]
    public array $loadedPlanAmounts = [];
    public array $operatingDaysInputs = [];
    public array $campaignAllocationInputs = [];
    public array $campaignStartDateInputs = [];
    public array $campaignEndDateInputs = [];
    public array $entityLeadsQualityBudgetInputs = [];
    public array $leadsQualityBudgetInputs = [];
    public string $campaignPickerSearch = '';
    public string $selectedCampaignKey = '';
    public string $newLeadsQualityBudget = '';
    public bool $showAddCampaignModal = false;
    #[Locked]
    public ?int $campaignHistoryBudgetId = null;
    public ?string $campaignActionMessage = null;
    public bool $campaignActionError = false;
    #[Locked]
    public string $activeTab = 'info';
    #[Locked]
    public bool $clientMode = false;
    #[Locked]
    public int $clientId = 0;
    #[Locked]
    public array $campaignData = [];
    #[Locked]
    public array $controlCampaignData = [];
    #[Locked]
    public string $reportState = 'idle';
    #[Locked]
    public string $reportResultKey = '';
    #[Locked]
    public string $reportStatusKey = '';
    #[Locked]
    public array $appliedCustomerIds = [];
    public ?string $errorMessage = null;

    public function mount(?string $customerId = null): void
    {
        $this->checkPermission();
        $this->campaignBudgetMonth = now()->format('Y-m');
        $this->controlMonth = now()->format('Y-m');
        $ids = Auth::user()->accessibleCustomerIds();
        if ($customerId !== null) {
            abort_unless(ctype_digit($customerId), 404);
            $this->clientId = (int) $customerId;
            abort_unless(in_array($this->clientId, array_map('intval', $ids), true), 404);
            $this->clientMode = true;
            $this->customerId = (string) $this->clientId;
        }
        $monthScopeIds = $this->clientMode ? [$this->clientId] : $ids;
        $firstBudgetMonth = MonthlyBudget::query()->whereIn('customer_id', $monthScopeIds)->min('budget_month');
        $this->dateFrom = $firstBudgetMonth
            ? Carbon::parse($firstBudgetMonth)->format('Y-m')
            : now()->startOfYear()->format('Y-m');
        $this->dateTo = now()->format('Y-m');
        $this->search();
    }

    public function search(): void
    {
        $this->checkPermission();
        if ($this->clientMode) {
            abort_unless(in_array($this->clientId, array_map('intval', Auth::user()->accessibleCustomerIds()), true), 403);
            $this->customerId = (string) $this->clientId;
        }
        $maxMonth = now()->format('Y-m');
        $this->validate([
            'dateFrom' => ['required', 'date_format:Y-m', 'before_or_equal:dateTo'],
            'dateTo' => ['required', 'date_format:Y-m', 'after_or_equal:dateFrom', 'before_or_equal:'.$maxMonth],
            'customerId' => ['nullable', 'integer'],
            'platform' => ['nullable', 'string', Rule::exists('sources', 'code')],
        ], [
            'dateTo.before_or_equal' => 'Solo puedes consultar hasta el mes actual.',
            'dateFrom.before_or_equal' => 'El mes inicial debe ser anterior o igual al mes final.',
        ]);
        $this->resetPage();

        $ids = Auth::user()->accessibleCustomerIds();
        if ($this->customerId !== '') {
            abort_unless(in_array((int) $this->customerId, array_map('intval', $ids), true), 403);
            $ids = [(int) $this->customerId];
        }
        $ids = array_values(array_unique(array_map('intval', $ids)));
        $this->appliedCustomerIds = $ids;
        $this->errorMessage = null;

        if ($ids === []) {
            $this->reportState = 'ready';
            $this->reportResultKey = '';
            $this->reportStatusKey = '';
            return;
        }

        [$from, $to] = $this->dateRange();
        if ($to->lt($from)) {
            $this->reportState = 'ready';
            $this->reportResultKey = '';
            $this->reportStatusKey = '';
            return;
        }

        $keys = BudgetInvestmentReportService::reportKeys($ids, $from->toDateString(), $to->toDateString(), false);
        $this->reportResultKey = $keys['result'];
        $this->reportStatusKey = $keys['status'];

        if (Cache::has($this->reportResultKey)) {
            $this->reportState = 'ready';
            return;
        }

        $status = Cache::get($this->reportStatusKey);
        if (in_array($status['state'] ?? null, ['queued', 'processing'], true)) {
            $this->reportState = $status['state'];
            return;
        }

        Cache::put($this->reportStatusKey, ['state' => 'queued', 'queued_at' => now()->timestamp], now()->addMinutes(30));
        $this->reportState = 'queued';
        BuildBudgetInvestmentReportJob::dispatch($ids, $from->toDateString(), $to->toDateString(), false, $this->reportResultKey, $this->reportStatusKey);
    }

    public function refreshStatus(): void
    {
        if (! $this->reportStatusKey || ! $this->reportResultKey) return;
        abort_unless(array_diff($this->appliedCustomerIds, Auth::user()->accessibleCustomerIds()) === [], 403);

        if (Cache::has($this->reportResultKey)) {
            $this->reportState = 'ready';
            return;
        }

        $status = Cache::get($this->reportStatusKey);
        $state = $status['state'] ?? null;
        if ($state === 'queued' && now()->timestamp - (int) ($status['queued_at'] ?? now()->timestamp) > 180) {
            $state = 'stalled';
        } elseif ($state === 'processing' && now()->timestamp - (int) ($status['processing_at'] ?? now()->timestamp) > 900) {
            $state = 'stalled';
        }
        $this->reportState = in_array($state, ['queued', 'processing', 'failed', 'stalled'], true) ? $state : 'expired';
    }

    public function retry(): void
    {
        $this->checkPermission();
        Cache::forget($this->reportResultKey);
        Cache::forget($this->reportStatusKey);
        $this->search();
    }

    public function setClientTab(string $tab): void
    {
        abort_unless($this->clientMode && in_array($tab, ['info', 'campaigns', 'control', 'plan', 'distribution'], true), 404);
        $customer = $this->authorizedCampaignCustomer();
        $this->resetValidation();
        $this->activeTab = $tab;
        $this->resetPage();
        if (in_array($tab, ['campaigns', 'control', 'plan'], true)) {
            if ($this->campaignData === []) {
                $this->campaignData = app(ActiveCampaignsService::class)->forCustomer($customer);
            }
            $this->loadCampaignBudgetInputs($customer);
            if ($this->isControlTab()) $this->loadBudgetControlData($customer);
            if ($tab === 'plan') $this->loadMonthlyPlanInputs();
        }
    }

    public function refreshCampaigns(): void
    {
        abort_unless($this->clientMode, 404);
        abort_unless(in_array($this->clientId, array_map('intval', Auth::user()->accessibleCustomerIds()), true), 403);
        $customer = Customer::query()->whereKey($this->clientId)->firstOrFail();
        $this->campaignData = app(ActiveCampaignsService::class)->forCustomer($customer, refresh: true);
        $this->loadCampaignBudgetInputs($customer);
        if ($this->isControlTab()) $this->loadBudgetControlData($customer);
    }

    public function updatedControlMonth(): void
    {
        abort_unless($this->isControlTab(), 404);
        $customer = $this->authorizedCampaignCustomer();
        $this->resetValidation();
        try {
            $this->validateOnly('controlMonth', ['required', 'date_format:Y-m', 'before_or_equal:'.now()->format('Y-m')]);
        } catch (ValidationException $exception) {
            $this->controlMonth = $this->loadedControlMonth;
            throw $exception;
        }
        $this->loadBudgetControlData($customer);
        if ($this->activeTab === 'plan') $this->loadMonthlyPlanInputs();
    }

    public function setControlPlatform(string $platform): void
    {
        abort_unless($this->clientMode && $this->isControlTab() && in_array($platform, ['google', 'meta'], true), 404);
        abort_unless(in_array($this->clientId, array_map('intval', Auth::user()->accessibleCustomerIds()), true), 403);
        $this->controlPlatform = $platform;
    }

    public function saveMonthlyPlan(): void
    {
        abort_unless($this->activeTab === 'plan', 404);
        $customer = $this->authorizedCampaignCustomer();
        $this->authorizeControlMonth();
        $this->validate([
            'planTotal' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:999999999999.99'],
            'planMetaPercent' => ['required', 'numeric', 'decimal:0,2', 'between:0,100'],
        ]);

        $totalCents = (int) round((float) $this->planTotal * 100);
        $metaBasisPoints = (int) round((float) $this->planMetaPercent * 100);
        $metaCents = intdiv($totalCents * $metaBasisPoints + 5000, 10000);
        $amounts = ['meta' => $metaCents, 'google' => $totalCents - $metaCents];
        $month = $this->controlMonth.'-01';
        $user = Auth::user();

        DB::transaction(function () use ($customer, $month, $amounts, $user): void {
            Customer::query()->whereKey($customer->id)->lockForUpdate()->firstOrFail();
            $budgets = $this->planBudgetQuery()->lockForUpdate()->get()->keyBy('platform');
            $savedAmounts = $budgets->sortKeys()->pluck('amount', 'platform')->all();
            if ($this->loadedPlanAmounts !== $savedAmounts) {
                throw ValidationException::withMessages(['planTotal' => 'Otro usuario actualizó este presupuesto. Vuelve a abrir la pestaña para cargar los montos guardados.']);
            }
            $currencies = $budgets->pluck('currency_code')->unique();
            $currency = $currencies->first() ?? $customer->defaultCurrency?->code;
            if (! $currency || $currencies->count() > 1) {
                throw ValidationException::withMessages([
                    'planTotal' => $currencies->count() > 1
                        ? 'Los presupuestos existentes usan monedas distintas.'
                        : 'Configura la moneda predeterminada del cliente.',
                ]);
            }

            foreach ($amounts as $platform => $cents) {
                $budget = $budgets->get($platform);
                if ($budget && (int) round((float) $budget->amount * 100) === $cents) continue;
                if (! $budget && $cents === 0) continue;

                if ($budget) {
                    abort_unless($user->hasPermission(PermissionCatalog::PREFIX.'.presupuestos.editar'), 403);
                    if ($month >= now()->startOfMonth()->toDateString()) {
                        abort_unless($user->hasPermission(PermissionCatalog::PREFIX.'.presupuestos.modificar_mes'), 403);
                    }
                } else {
                    abort_unless($user->hasPermission(PermissionCatalog::PREFIX.'.presupuestos.crear'), 403);
                }

                MonthlyEntityBudgets::assertPlatformLimit($customer->id, $platform, $month, $cents, 'planTotal');
                $fields = ['customer_id', 'platform', 'budget_month', 'amount', 'currency_code'];
                $old = $budget?->only($fields);
                $budget ??= new MonthlyBudget([
                    'customer_id' => $customer->id, 'platform' => $platform, 'budget_month' => $month,
                    'currency_code' => $currency, 'created_by' => $user->id,
                ]);
                $budget->fill(['amount' => number_format($cents / 100, 2, '.', ''), 'updated_by' => $user->id])->save();
                MonthlyBudgetHistory::create([
                    'monthly_budget_id' => $budget->id, 'user_id' => $user->id,
                    'action' => $old ? 'updated' : 'created', 'old_values' => $old,
                    'new_values' => $budget->only($fields),
                ]);
            }
        });

        $this->loadBudgetControlData($customer);
        $this->loadMonthlyPlanInputs();
        $this->dispatch('notify', message: 'Presupuesto mensual guardado.');
    }

    private function planBudgetQuery(): Builder
    {
        return MonthlyBudget::query()->where('customer_id', $this->clientId)
            ->where('budget_month', $this->controlMonth.'-01')
            ->whereIn('platform', ['meta', 'google']);
    }

    private function loadMonthlyPlanInputs(): void
    {
        $budgets = $this->planBudgetQuery()->get()->keyBy('platform');
        $this->loadedPlanAmounts = $budgets->sortKeys()->pluck('amount', 'platform')->all();
        $total = $budgets->pluck('currency_code')->unique()->count() > 1 ? 0 : (float) $budgets->sum('amount');
        $this->planTotal = $total > 0 ? number_format($total, 2, '.', '') : '';
        $this->planMetaPercent = $total > 0
            ? number_format((float) ($budgets->get('meta')?->amount ?? 0) / $total * 100, 2, '.', '')
            : '';
    }

    private function isControlTab(): bool
    {
        return in_array($this->activeTab, ['control', 'plan'], true);
    }

    public function saveCampaignOperatingDays(string $campaignKey): void
    {
        $this->assertCanEditCampaignBudgets();
        abort_unless($this->isControlTab(), 404);
        $this->authorizeControlMonth();
        $month = Carbon::parse($this->controlMonth.'-01');

        $campaign = collect($this->controlCampaignData)->firstWhere('key', $campaignKey);
        abort_unless(is_array($campaign), 404);
        $field = 'operatingDaysInputs.'.$campaignKey;
        $monthStart = $month->copy()->startOfMonth();
        $monthEnd = $month->copy()->endOfMonth();
        $allocationField = 'campaignAllocationInputs.'.$campaignKey;
        $startField = 'campaignStartDateInputs.'.$campaignKey;
        $endField = 'campaignEndDateInputs.'.$campaignKey;
        $start = $this->campaignStartDateInputs[$campaignKey] ?? null;
        $rules = [
            $field => ['required', 'array', 'min:1'],
            $field.'.*' => ['required', 'integer', 'between:1,7'],
            $allocationField => ['nullable', 'numeric', 'decimal:0,2', 'between:0,100'],
            $startField => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.$monthStart->toDateString(), 'before_or_equal:'.$monthEnd->toDateString()],
            $endField => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.($start ? $startField : $monthStart->toDateString()), 'before_or_equal:'.$monthEnd->toDateString()],
        ];
        $groupShares = [];
        if ($this->activeTab === 'plan') {
            foreach ($campaign['groups'] as $group) {
                $key = $group['budget_input_key'];
                $rules['groupAllocationInputs.'.$key] = ['nullable', 'numeric', 'decimal:0,2', 'between:0,100'];
            }
        }
        $this->validate($rules, [$field.'.min' => 'Selecciona al menos un día de operación.']);
        if ($this->activeTab === 'plan') {
            foreach ($campaign['groups'] as $group) {
                $groupShares[$group['id']] = (float) ($this->groupAllocationInputs[$group['budget_input_key']] ?? 0);
            }
        }
        $weekdays = array_values(array_unique(array_map('intval', $this->operatingDaysInputs[$campaignKey])));
        sort($weekdays);
        $identity = [
            'customer_id' => $this->clientId,
            'platform' => $campaign['platform'],
            'account_id' => $campaign['account_id'],
            'campaign_id' => $campaign['id'],
            'budget_month' => $month->toDateString(),
        ];
        DB::transaction(function () use ($identity, $campaign, $campaignKey, $allocationField, $weekdays, $groupShares): void {
            Customer::query()->whereKey($this->clientId)->lockForUpdate()->firstOrFail();
            $schedule = CampaignOperatingSchedule::query()->firstOrNew($identity);
            $otherAllocation = CampaignOperatingSchedule::query()
                ->where('customer_id', $this->clientId)
                ->where('platform', $identity['platform'])
                ->where('budget_month', $identity['budget_month'])
                ->where(fn ($query) => $query->where('campaign_id', '!=', $identity['campaign_id'])
                    ->orWhere('account_id', '!=', $identity['account_id']))
                ->sum('allocation_percent');
            $allocation = (float) ($this->campaignAllocationInputs[$campaignKey] ?? 0);
            if (round($otherAllocation + $allocation, 2) > 100) {
                throw ValidationException::withMessages([$allocationField => 'Las campañas de la plataforma no pueden sumar más del 100%.']);
            }

            if ($this->activeTab === 'plan' && $groupShares !== []) {
                $shares = array_replace($schedule->group_allocations ?? [], $groupShares);
                if (round(array_sum($shares), 2) > 100) {
                    throw ValidationException::withMessages(['groupAllocationInputs.'.$campaignKey => 'Los grupos de la campaña no pueden sumar más del 100%.']);
                }
                $schedule->group_allocations = array_filter($shares);
            }
            $schedule->fill([
                'campaign_name' => $campaign['name'],
                'weekdays' => $weekdays,
                'start_date' => ($this->campaignStartDateInputs[$campaignKey] ?? '') ?: null,
                'end_date' => ($this->campaignEndDateInputs[$campaignKey] ?? '') ?: null,
                'allocation_percent' => $allocation,
                'created_by' => $schedule->exists ? $schedule->created_by : Auth::id(),
                'updated_by' => Auth::id(),
            ])->save();
        });

        $customer = Customer::query()->whereKey($this->clientId)->firstOrFail();
        $this->loadBudgetControlData($customer);
        $this->dispatch('notify', message: 'Distribución, fechas y días guardados para '.$month->format('m/Y').'.');
    }

    public function saveEntityLeadsQualityDailyBudget(string $campaignKey, string $entityType, string $entityId): void
    {
        $this->assertCanEditCampaignBudgets();
        $this->authorizeControlMonth();
        abort_unless($this->isControlTab() && in_array($entityType, ['group', 'ad'], true), 404);

        $campaign = collect($this->controlCampaignData)->firstWhere('key', $campaignKey);
        abort_unless(is_array($campaign), 404);
        $group = collect($campaign['groups'] ?? [])->firstWhere('id', $entityType === 'group' ? $entityId : null);
        if ($entityType === 'ad') {
            foreach ($campaign['groups'] ?? [] as $candidateGroup) {
                $ad = collect($candidateGroup['ads'] ?? [])->firstWhere('id', $entityId);
                if ($ad) { $group = $candidateGroup; break; }
            }
        }
        abort_unless(is_array($group), 404);
        $entity = $entityType === 'group'
            ? $group
            : collect($group['ads'] ?? [])->firstWhere('id', $entityId);
        abort_unless(is_array($entity) && (string) $entity['id'] === $entityId, 404);

        $inputKey = $this->entityBudgetInputKey($campaign, $entityType, $entityId);
        $field = 'entityLeadsQualityBudgetInputs.'.$inputKey;
        $this->validate([$field => ['required', 'numeric', 'min:0', 'max:999999999999']], [
            $field.'.required' => 'Indica el presupuesto diario de LeadsQuality.',
            $field.'.numeric' => 'El presupuesto debe ser un monto válido.',
            $field.'.min' => 'El presupuesto diario no puede ser negativo.',
        ]);

        $month = Carbon::createFromFormat('!Y-m', $this->controlMonth)->startOfMonth()->toDateString();
        $amount = (float) $this->entityLeadsQualityBudgetInputs[$inputKey];
        $budget = CampaignEntityDailyBudget::query()->firstOrNew([
            'customer_id' => $this->clientId,
            'platform' => $campaign['platform'],
            'account_id' => $campaign['account_id'],
            'campaign_id' => $campaign['id'],
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'budget_month' => $month,
        ]);
        $budget->fill([
            'entity_name' => $entity['name'],
            'amount' => $amount,
            'currency_code' => $campaign['currency'] === '—' ? 'COP' : $campaign['currency'],
            'created_by' => $budget->exists ? $budget->created_by : Auth::id(),
            'updated_by' => Auth::id(),
        ])->save();

        $this->loadBudgetControlData(Customer::query()->whereKey($this->clientId)->firstOrFail());
        $this->dispatch('notify', message: 'Presupuesto diario de LeadsQuality guardado para '.$entity['name'].'.');
    }

    public function saveControlCampaignDailyBudget(string $campaignKey): void
    {
        $this->assertCanEditCampaignBudgets();
        $this->authorizeControlMonth();
        abort_unless($this->isControlTab(), 404);
        $campaign = collect($this->controlCampaignData)->firstWhere('key', $campaignKey);
        abort_unless(is_array($campaign), 404);
        $inputKey = $campaign['leadsquality_input_key'];
        $field = 'leadsQualityBudgetInputs.'.$inputKey;
        $this->validate([$field => ['required', 'numeric', 'min:0.01', 'max:999999999999']], [
            $field.'.required' => 'Indica el presupuesto diario de LeadsQuality.',
            $field.'.numeric' => 'El presupuesto debe ser un monto válido.',
            $field.'.min' => 'El presupuesto diario debe ser mayor que cero.',
            $field.'.max' => 'El presupuesto supera el máximo permitido.',
        ]);

        $month = Carbon::createFromFormat('!Y-m', $this->controlMonth)->startOfMonth()->toDateString();
        $budget = CampaignDailyBudget::query()->firstOrNew([
            'customer_id' => $this->clientId,
            'platform' => $campaign['platform'],
            'account_id' => $campaign['account_id'],
            'campaign_id' => $campaign['id'],
            'budget_month' => $month,
        ]);
        $isNew = ! $budget->exists;
        $oldAmount = $isNew ? null : (float) $budget->amount;
        $amount = (float) $this->leadsQualityBudgetInputs[$inputKey];
        if ($isNew || round($oldAmount, 2) !== round($amount, 2)) {
            $budget->fill([
                'campaign_name' => $campaign['name'],
                'currency_code' => $campaign['currency'] === '—' ? 'COP' : $campaign['currency'],
                'amount' => $amount,
                'created_by' => $isNew ? Auth::id() : $budget->created_by,
                'updated_by' => Auth::id(),
            ])->save();
            CampaignDailyBudgetHistory::create([
                'campaign_daily_budget_id' => $budget->id,
                'user_id' => Auth::id(),
                'action' => $isNew ? 'created' : 'updated',
                'old_amount' => $oldAmount,
                'new_amount' => $amount,
            ]);
        }

        $this->loadBudgetControlData(Customer::query()->whereKey($this->clientId)->firstOrFail());
        $this->dispatch('notify', message: 'Presupuesto diario de LeadsQuality guardado para '.$campaign['name'].'.');
    }

    private function authorizeControlMonth(): void
    {
        $this->validate(['controlMonth' => ['required', 'date_format:Y-m', 'before_or_equal:'.now()->format('Y-m')]]);
        abort_unless($this->controlMonth === $this->loadedControlMonth, 409);
        if ($this->isClosedControlMonth()) {
            abort_unless(Auth::user()->hasPermission(PermissionCatalog::PREFIX.'.presupuestos.modificar_meses_anteriores'), 403);
        }
    }

    private function isClosedControlMonth(): bool
    {
        return $this->controlMonth < now()->format('Y-m');
    }

    private function entityBudgetInputKey(array $campaign, string $type, string $entityId): string
    {
        return $type.'_'.md5($campaign['platform'].'|'.$campaign['account_id'].'|'.$campaign['id'].'|'.$entityId);
    }

    private function loadBudgetControlData(Customer $customer): void
    {
        $month = Carbon::parse($this->controlMonth.'-01');
        $this->loadedControlMonth = $this->controlMonth;
        $from = $month->copy()->startOfMonth();
        $to = $month->copy()->endOfMonth()->min(now()->subDay()->startOfDay());
        $this->controlCampaignData = app(BudgetControlService::class)->forCustomer(
            $customer,
            $from,
            $to,
            $this->campaignData['campaigns'] ?? [],
            $this->controlMonth
        );
        $this->operatingDaysInputs = collect($this->controlCampaignData)
            ->mapWithKeys(fn (array $campaign) => [$campaign['key'] => $campaign['weekdays']])
            ->all();
        $this->campaignAllocationInputs = collect($this->controlCampaignData)->mapWithKeys(fn (array $campaign) => [$campaign['key'] => (string) ($campaign['allocation_percent'] ?? 0)])->all();
        $this->campaignStartDateInputs = collect($this->controlCampaignData)->mapWithKeys(fn (array $campaign) => [$campaign['key'] => $campaign['start_date'] ?? ''])->all();
        $this->campaignEndDateInputs = collect($this->controlCampaignData)->mapWithKeys(fn (array $campaign) => [$campaign['key'] => $campaign['end_date'] ?? ''])->all();
        $this->groupAllocationInputs = collect($this->controlCampaignData)->pluck('groups')->collapse()
            ->mapWithKeys(fn (array $group) => [$group['budget_input_key'] => $group['allocation_percent'] ?: ''])->all();
        $this->leadsQualityBudgetInputs = collect($this->controlCampaignData)
            ->mapWithKeys(fn (array $campaign) => [$campaign['leadsquality_input_key'] => $campaign['leadsquality_budget'] === null ? '' : (string) $campaign['leadsquality_budget']])
            ->all();
        $this->entityLeadsQualityBudgetInputs = collect($this->controlCampaignData)
            ->flatMap(function (array $campaign) {
                $rows = [];
                foreach ($campaign['groups'] ?? [] as $group) {
                    $groupKey = $this->entityBudgetInputKey($campaign, 'group', (string) $group['id']);
                    $rows[$groupKey] = $group['leadsquality_budget'] === null ? '' : (string) $group['leadsquality_budget'];
                    foreach ($group['ads'] ?? [] as $ad) {
                        $adKey = $this->entityBudgetInputKey($campaign, 'ad', (string) $ad['id']);
                        $rows[$adKey] = $ad['leadsquality_budget'] === null ? '' : (string) $ad['leadsquality_budget'];
                    }
                }
                return $rows;
            })->all();
    }

    public function updatedCampaignSearch(): void { $this->resetPage(); }
    public function updatedCampaignStatus(): void { $this->resetPage(); }

    public function updatedCampaignBudgetMonth(): void
    {
        $this->validateOnly('campaignBudgetMonth', ['required', 'date_format:Y-m']);
        $this->resetPage();
        if ($this->clientMode && in_array($this->clientId, array_map('intval', Auth::user()->accessibleCustomerIds()), true)) {
            $this->loadCampaignBudgetInputs(Customer::query()->whereKey($this->clientId)->firstOrFail());
        }
    }

    public function updatedSelectedCampaignKey(): void
    {
        $this->newLeadsQualityBudget = '';
        $this->resetValidation('newLeadsQualityBudget');
    }

    public function openAddCampaignModal(): void
    {
        $customer = $this->authorizedCampaignCustomer();
        abort_unless(Auth::user()->hasPermission(PermissionCatalog::PREFIX.'.presupuestos.editar'), 403);
        $this->authorizeCampaignBudgetMonth();
        if (($this->campaignData['campaigns'] ?? []) === []) {
            $this->campaignData = app(ActiveCampaignsService::class)->forCustomer($customer, refresh: true);
        }
        $this->campaignPickerSearch = '';
        $this->selectedCampaignKey = '';
        $this->newLeadsQualityBudget = '';
        $this->showAddCampaignModal = true;
        $this->resetValidation();
    }

    public function closeAddCampaignModal(): void
    {
        $this->showAddCampaignModal = false;
        $this->resetValidation();
    }

    public function saveCampaignLeadsQualityBudget(string $campaignKey): void
    {
        $this->assertCanEditCampaignBudgets();
        $this->authorizeCampaignBudgetMonth();
        $campaign = $this->campaignForKey($campaignKey);
        $this->validateBudgetAmount('leadsQualityBudgetInputs.'.$campaignKey);
        $changed = $this->persistLeadsQualityBudget($campaign, (float) $this->leadsQualityBudgetInputs[$campaignKey]);
        $this->campaignActionMessage = $changed
            ? 'Presupuesto diario de LeadsQuality guardado (solo informativo).'
            : 'El valor de LeadsQuality no cambió; se conserva el historial existente.';
        $this->campaignActionError = false;
    }

    public function addCampaignToBudgetList(): void
    {
        $this->assertCanEditCampaignBudgets();
        $this->authorizeCampaignBudgetMonth();
        $this->validate([
            'selectedCampaignKey' => ['required', 'string'],
            'newLeadsQualityBudget' => ['required', 'numeric', 'min:0.01', 'max:999999999999'],
        ], [
            'selectedCampaignKey.required' => 'Selecciona una campaña del listado.',
            'newLeadsQualityBudget.required' => 'Indica el presupuesto diario de LeadsQuality.',
            'newLeadsQualityBudget.numeric' => 'El presupuesto debe ser un monto válido.',
            'newLeadsQualityBudget.min' => 'El presupuesto diario debe ser mayor que cero.',
            'newLeadsQualityBudget.max' => 'El presupuesto supera el máximo permitido.',
        ]);

        $campaign = $this->campaignForKey($this->selectedCampaignKey);
        $changed = $this->persistLeadsQualityBudget($campaign, (float) $this->newLeadsQualityBudget);
        $this->leadsQualityBudgetInputs[$campaign['key']] = number_format((float) $this->newLeadsQualityBudget, 2, '.', '');
        $this->showAddCampaignModal = false;
        $this->resetPage();
        $this->campaignActionMessage = $changed
            ? 'Campaña agregada con su presupuesto diario de LeadsQuality (solo informativo).'
            : 'La campaña ya tenía ese valor para el mes seleccionado; se conserva su historial.';
        $this->campaignActionError = false;
        $this->resetValidation();
    }

    private function validateBudgetAmount(string $field): void
    {
        $this->validate([
            $field => ['required', 'numeric', 'min:0.01', 'max:999999999999'],
        ], [
            $field.'.required' => 'Indica el presupuesto diario de LeadsQuality.',
            $field.'.numeric' => 'El presupuesto debe ser un monto válido.',
            $field.'.min' => 'El presupuesto diario debe ser mayor que cero.',
            $field.'.max' => 'El presupuesto supera el máximo permitido.',
        ]);
    }

    private function persistLeadsQualityBudget(array $campaign, float $amount): bool
    {
        $customer = $this->authorizedCampaignCustomer();
        $userId = Auth::id();
        $budgetMonth = Carbon::createFromFormat('!Y-m', $this->campaignBudgetMonth)->startOfMonth()->toDateString();
        $changed = DB::transaction(function () use ($customer, $campaign, $userId, $amount, $budgetMonth): bool {
            $budget = CampaignDailyBudget::query()->firstOrNew([
                'customer_id' => $customer->id,
                'platform' => $campaign['platform'],
                'account_id' => $campaign['account_id'],
                'campaign_id' => $campaign['campaign_id'],
                'budget_month' => $budgetMonth,
            ]);
            $isNew = ! $budget->exists;
            $oldAmount = $isNew ? null : (float) $budget->amount;
            if (! $isNew && round($oldAmount, 2) === round($amount, 2)) {
                return false;
            }
            $budget->fill([
                'campaign_name' => $campaign['name'],
                'currency_code' => $campaign['currency'] ?: 'N/D',
                'amount' => $amount,
                'created_by' => $isNew ? $userId : $budget->created_by,
                'updated_by' => $userId,
            ])->save();

            CampaignDailyBudgetHistory::create([
                'campaign_daily_budget_id' => $budget->id,
                'user_id' => $userId,
                'action' => $isNew ? 'created' : 'updated',
                'old_amount' => $oldAmount,
                'new_amount' => $amount,
            ]);
            return true;
        });
        $key = $campaign['key'];
        $this->leadsQualityBudgetInputs[$key] = number_format($amount, 2, '.', '');

        return $changed;
    }

    private function authorizeCampaignBudgetMonth(): void
    {
        $this->validate(['campaignBudgetMonth' => ['required', 'date_format:Y-m']]);
        $month = Carbon::createFromFormat('!Y-m', $this->campaignBudgetMonth)->startOfMonth();
        if ($month->lt(now()->startOfMonth())) {
            abort_unless(Auth::user()->hasPermission(PermissionCatalog::PREFIX.'.presupuestos.modificar_meses_anteriores'), 403);
        }
    }

    public function showCampaignBudgetHistory(int $budgetId): void
    {
        $this->authorizedCampaignCustomer();
        $budget = CampaignDailyBudget::query()->where('customer_id', $this->clientId)->findOrFail($budgetId);
        $this->campaignHistoryBudgetId = $budget->id;
    }

    public function closeCampaignBudgetHistory(): void
    {
        $this->campaignHistoryBudgetId = null;
    }

    private function loadCampaignBudgetInputs(Customer $customer): void
    {
        $this->leadsQualityBudgetInputs = CampaignDailyBudget::query()
            ->where('customer_id', $customer->id)
            ->whereDate('budget_month', Carbon::createFromFormat('!Y-m', $this->campaignBudgetMonth)->startOfMonth())
            ->get()
            ->mapWithKeys(fn (CampaignDailyBudget $budget) => [
                'campaign_'.md5($budget->platform.'|'.$budget->account_id.'|'.$budget->campaign_id) => (string) $budget->amount,
            ])
            ->all();
    }

    private function campaignForKey(string $key): array
    {
        $campaign = collect($this->campaignData['campaigns'] ?? [])->firstWhere('key', $key);
        abort_unless(is_array($campaign), 404);

        return $campaign;
    }

    private function authorizedCampaignCustomer(): Customer
    {
        $this->checkPermission();
        abort_unless($this->clientMode, 404);
        abort_unless(in_array($this->clientId, array_map('intval', Auth::user()->accessibleCustomerIds()), true), 403);

        return Customer::query()->whereKey($this->clientId)->firstOrFail();
    }

    private function assertCanEditCampaignBudgets(): void
    {
        $this->authorizedCampaignCustomer();
        abort_unless(Auth::user()->hasPermission(PermissionCatalog::PREFIX.'.presupuestos.editar'), 403);
    }

    public function render()
    {
        $customers = Customer::query()->whereKey(Auth::user()->accessibleCustomerIds())->orderBy('name')->get(['id', 'name']);
        $selectedCustomer = $this->clientMode
            ? Customer::query()->whereKey($this->clientId)->whereKey(Auth::user()->accessibleCustomerIds())->firstOrFail()
            : null;
        $customerIds = $this->appliedCustomerIds;
        $months = $this->monthsInRange();
        $report = $this->reportState === 'ready' && $this->reportResultKey !== ''
            ? Cache::get($this->reportResultKey)
            : null;

        $budgetQuery = MonthlyBudget::query()->with('customer')->whereIn('customer_id', $customerIds);
        if ($months !== []) $budgetQuery->whereIn('budget_month', array_map(fn ($month) => $month.'-01', $months));
        else $budgetQuery->whereRaw('1 = 0');
        if ($this->platform !== '') $budgetQuery->where('platform', $this->platform);
        $budgets = $budgetQuery->orderByDesc('budget_month')->orderBy('customer_id')->orderBy('platform')->get();

        $spendRows = [];
        $spendByCurrencyMonth = [];
        $spendByPlatformCurrencyMonth = [];
        foreach (($report['accounts'] ?? []) as $account) {
            $platform = $account['platform'];
            if ($this->platform !== '' && $platform !== $this->platform) continue;
            if (! empty($account['error'])) {
                foreach ($account['selected_customer_ids'] ?? [] as $selectedCustomerId) {
                    foreach ($months as $month) {
                        $key = $selectedCustomerId.'|'.$month.'|'.$platform;
                        $spendRows[$key] ??= ['spend' => [], 'shared' => [], 'error' => false];
                        $spendRows[$key]['error'] = true;
                    }
                }
                continue;
            }
            $currency = $account['currency'] ?: 'N/D';
            foreach (($account['monthly_spend'] ?? []) as $month => $amount) {
                if (! in_array($month, $months, true)) continue;
                $spendByCurrencyMonth[$currency][$month] = ($spendByCurrencyMonth[$currency][$month] ?? 0) + (float) $amount;
                $spendByPlatformCurrencyMonth[$platform][$currency][$month] = ($spendByPlatformCurrencyMonth[$platform][$currency][$month] ?? 0) + (float) $amount;
                foreach ($account['selected_customer_ids'] ?? [] as $selectedCustomerId) {
                    $key = $selectedCustomerId.'|'.$month.'|'.$platform;
                    $spendRows[$key] ??= ['spend' => [], 'shared' => [], 'error' => false];
                    $bucket = ! empty($account['shared']) ? 'shared' : 'spend';
                    $spendRows[$key][$bucket][$currency] = ($spendRows[$key][$bucket][$currency] ?? 0) + (float) $amount;
                }
            }
        }

        $budgetByCurrencyMonth = [];
        $budgetByPlatformCurrencyMonth = [];
        $tableRows = [];
        foreach ($budgets as $budget) {
            $month = $budget->budget_month->format('Y-m');
            $currency = $budget->currency_code;
            $budgetByCurrencyMonth[$currency][$month] = ($budgetByCurrencyMonth[$currency][$month] ?? 0) + (float) $budget->amount;
            $budgetByPlatformCurrencyMonth[$budget->platform][$currency][$month] = ($budgetByPlatformCurrencyMonth[$budget->platform][$currency][$month] ?? 0) + (float) $budget->amount;
            $key = $budget->customer_id.'|'.$month.'|'.$budget->platform;
            $tableRows[$key] = [
                'customer_id' => (int) $budget->customer_id,
                'customer' => $budget->customer->name,
                'month' => $month,
                'platform' => $budget->platform,
                'budget' => (float) $budget->amount,
                'budget_currency' => $currency,
                'spend' => [],
                'shared' => [],
                'error' => false,
                'has_budget' => true,
            ];
        }

        foreach ($spendRows as $key => $values) {
            [$customerId, $month, $platform] = explode('|', $key, 3);
            $tableRows[$key] ??= [
                'customer_id' => (int) $customerId,
                'customer' => $customers->firstWhere('id', (int) $customerId)?->name ?? 'Cliente',
                'month' => $month,
                'platform' => $platform,
                'budget' => null,
                'budget_currency' => null,
                'spend' => [],
                'shared' => [],
                'error' => false,
                'has_budget' => false,
            ];
            $tableRows[$key]['spend'] = $values['spend'];
            $tableRows[$key]['shared'] = $values['shared'];
            $tableRows[$key]['error'] = $values['error'];
        }
        $allTableRows = collect($tableRows)->sortByDesc(fn ($row) => $row['month'].'|'.$row['customer'].'|'.$row['platform'])->values();
        $perPage = 25;
        $currentPage = LengthAwarePaginator::resolveCurrentPage();
        $tableRows = new LengthAwarePaginator(
            $allTableRows->forPage($currentPage, $perPage)->values(),
            $allTableRows->count(),
            $perPage,
            $currentPage,
            ['path' => request()->url(), 'pageName' => 'page']
        );

        $sourceNames = Source::query()->pluck('name', 'code')->all();
        $hasAccountErrors = collect($report['accounts'] ?? [])->contains(fn ($account) => ! empty($account['error']));
        $campaignBudgetHistoryRecords = $this->clientMode
            ? CampaignDailyBudget::query()->where('customer_id', $this->clientId)->get()
            : collect();
        $campaignBudgetHistoryRecordsByKey = $campaignBudgetHistoryRecords->groupBy(
            fn (CampaignDailyBudget $budget) => 'campaign_'.md5($budget->platform.'|'.$budget->account_id.'|'.$budget->campaign_id)
        );
        $selectedBudgetMonth = preg_match('/^\d{4}-\d{2}$/', $this->campaignBudgetMonth)
            ? Carbon::createFromFormat('!Y-m', $this->campaignBudgetMonth)->startOfMonth()->toDateString()
            : now()->startOfMonth()->toDateString();
        $campaignBudgetRecords = $campaignBudgetHistoryRecords
            ->filter(fn (CampaignDailyBudget $budget) => $budget->budget_month?->toDateString() === $selectedBudgetMonth)
            ->keyBy(fn (CampaignDailyBudget $budget) => 'campaign_'.md5($budget->platform.'|'.$budget->account_id.'|'.$budget->campaign_id));
        $apiCampaigns = collect($this->campaignData['campaigns'] ?? []);
        $knownCampaignKeys = $apiCampaigns->pluck('key')->flip();
        $storedCampaigns = $campaignBudgetHistoryRecordsByKey
            ->filter(fn ($records, $key) => ! $knownCampaignKeys->has($key))
            ->map(function ($records, $key) use ($sourceNames): array {
                /** @var CampaignDailyBudget $budget */
                $budget = $records->first();
                return [
                    'platform' => $budget->platform,
                    'platform_name' => $sourceNames[$budget->platform] ?? ucfirst($budget->platform),
                    'account' => $budget->account_id,
                    'account_id' => $budget->account_id,
                    'campaign_id' => $budget->campaign_id,
                    'name' => $budget->campaign_name,
                    'status' => 'INACTIVE',
                    'is_active' => false,
                    'type' => '—',
                    'budget' => null,
                    'budget_period' => null,
                    'currency' => $budget->currency_code,
                    'key' => $key,
                    'from_leadsquality_history' => true,
                ];
            })
            ->values();
        $campaignRows = $apiCampaigns->concat($storedCampaigns)
            ->map(function (array $campaign) use ($campaignBudgetRecords): array {
                $leadsQualityBudget = $campaignBudgetRecords->get($campaign['key'] ?? '');
                $campaign['leadsquality_budget'] = $leadsQualityBudget ? (float) $leadsQualityBudget->amount : null;
                $campaign['leadsquality_currency'] = $leadsQualityBudget?->currency_code;
                return $campaign;
            })
            ->map(function (array $campaign) use ($campaignBudgetHistoryRecordsByKey): array {
                $historyRecords = $campaignBudgetHistoryRecordsByKey->get($campaign['key'], collect());
                $campaign['has_leadsquality_history'] = $historyRecords->isNotEmpty();
                $campaign['campaign_history_budget_id'] = $historyRecords->first()?->id;
                return $campaign;
            })
            ->filter(fn ($campaign) => $campaign['is_active'] || $campaign['has_leadsquality_history'])
            ->when($this->campaignStatus === 'active', fn ($rows) => $rows->where('is_active', true))
            ->when($this->campaignStatus === 'inactive', fn ($rows) => $rows->where('is_active', false))
            ->when(trim($this->campaignSearch) !== '', function ($rows) {
                $term = mb_strtolower(trim($this->campaignSearch));
                return $rows->filter(fn ($row) => str_contains(mb_strtolower(implode(' ', [
                    $row['name'] ?? '', $row['account'] ?? '', $row['type'] ?? '', $row['campaign_id'] ?? '',
                ])), $term));
            })
            ->sortBy(fn ($row) => mb_strtolower(($row['platform_name'] ?? '').'|'.($row['name'] ?? '')))
            ->values();
        $campaignRows = new LengthAwarePaginator(
            $campaignRows->forPage(LengthAwarePaginator::resolveCurrentPage(), 25)->values(),
            $campaignRows->count(),
            25,
            LengthAwarePaginator::resolveCurrentPage(),
            ['path' => request()->url(), 'pageName' => 'page']
        );
        $campaignRowsByPlatform = $campaignRows->getCollection()->groupBy('platform');
        $allCampaignPickerRows = collect($this->campaignData['campaigns'] ?? [])
            ->when(trim($this->campaignPickerSearch) !== '', function ($rows) {
                $term = mb_strtolower(trim($this->campaignPickerSearch));
                return $rows->filter(fn ($row) => str_contains(mb_strtolower(implode(' ', [
                    $row['name'] ?? '', $row['account'] ?? '', $row['type'] ?? '', $row['campaign_id'] ?? '', $row['platform_name'] ?? '',
                ])), $term));
            })
            ->sortBy(fn ($row) => mb_strtolower(($row['platform_name'] ?? '').'|'.($row['name'] ?? '')))
            ->values();
        $selectedCampaign = collect($this->campaignData['campaigns'] ?? [])->firstWhere('key', $this->selectedCampaignKey);
        $campaignHistoryAnchor = $this->campaignHistoryBudgetId && $this->clientMode
            ? CampaignDailyBudget::query()->where('customer_id', $this->clientId)->find($this->campaignHistoryBudgetId)
            : null;
        $campaignHistoryCampaign = null;
        $campaignHistoryRows = collect();
        if ($campaignHistoryAnchor) {
            $campaignHistoryCampaign = collect($this->campaignData['campaigns'] ?? [])->first(fn ($campaign) =>
                $campaign['platform'] === $campaignHistoryAnchor->platform
                && $campaign['account_id'] === $campaignHistoryAnchor->account_id
                && $campaign['campaign_id'] === $campaignHistoryAnchor->campaign_id
            ) ?? [
                'platform_name' => $sourceNames[$campaignHistoryAnchor->platform] ?? ucfirst($campaignHistoryAnchor->platform),
                'name' => $campaignHistoryAnchor->campaign_name,
            ];
            $campaignHistoryRows = CampaignDailyBudget::query()
                ->with(['updater', 'histories.user'])
                ->where('customer_id', $this->clientId)
                ->where('platform', $campaignHistoryAnchor->platform)
                ->where('account_id', $campaignHistoryAnchor->account_id)
                ->where('campaign_id', $campaignHistoryAnchor->campaign_id)
                ->orderByDesc('budget_month')
                ->get();
        }
        $canEditCampaignBudgets = Auth::user()?->hasPermission(PermissionCatalog::PREFIX.'.presupuestos.editar') ?? false;
        $canEditCampaignBudgetMonth = $canEditCampaignBudgets && (
            Carbon::parse($selectedBudgetMonth)->gte(now()->startOfMonth())
            || (Auth::user()?->hasPermission(PermissionCatalog::PREFIX.'.presupuestos.modificar_meses_anteriores') ?? false)
        );
        $closedMonth = $this->isClosedControlMonth();
        $canEditPeriod = ! $closedMonth || Auth::user()->hasPermission(PermissionCatalog::PREFIX.'.presupuestos.modificar_meses_anteriores');
        $canEditControlSchedule = $this->clientMode && $canEditCampaignBudgets && $canEditPeriod;
        $canEditMonthlyPlan = $canEditPeriod && (
            Auth::user()->hasPermission(PermissionCatalog::PREFIX.'.presupuestos.crear')
            || ($canEditCampaignBudgets && ($closedMonth || Auth::user()->hasPermission(PermissionCatalog::PREFIX.'.presupuestos.modificar_mes')))
        );
        $planBudgets = $this->activeTab === 'plan' ? $this->planBudgetQuery()->get()->keyBy('platform') : collect();
        $controlMonthlyBudget = null;
        $controlSummary = [
            'spend' => null, 'spend_percent' => null, 'spend_by_currency' => [],
            'projected_spend' => null, 'projected_percent' => null, 'projected_by_currency' => [],
            'incomplete_campaigns' => 0, 'incomplete_projections' => 0, 'comparison_available' => false,
        ];
        if ($this->clientMode && $this->isControlTab()) {
            $controlMonthlyBudget = MonthlyBudget::query()->where('customer_id', $this->clientId)
                ->where('platform', $this->controlPlatform)
                ->whereDate('budget_month', Carbon::createFromFormat('!Y-m', $this->controlMonth)->startOfMonth()->toDateString())
                ->first();
            $visibleCampaigns = collect($this->controlCampaignData)->where('platform', $this->controlPlatform);
            $controlSummary['incomplete_campaigns'] = $visibleCampaigns->filter(fn ($campaign) => empty($campaign['has_daily_metrics']))->count();
            $completeSpendCampaigns = $visibleCampaigns->filter(fn ($campaign) => ! empty($campaign['has_daily_metrics']));
            $controlSummary['spend_by_currency'] = $completeSpendCampaigns->groupBy('currency')
                ->map(fn ($rows) => (float) $rows->sum('spend'))->all();
            $projectedCampaigns = $visibleCampaigns->pluck('projected_spend');
            $controlSummary['incomplete_projections'] = $projectedCampaigns->filter(fn ($amount) => $amount === null)->count();
            $controlSummary['projected_by_currency'] = $visibleCampaigns->filter(fn ($campaign) => $campaign['projected_spend'] !== null)
                ->groupBy('currency')->map(fn ($rows) => (float) $rows->sum('projected_spend'))->all();
            $budgetCurrency = $controlMonthlyBudget?->currency_code;
            $spendCurrencyCodes = array_keys($controlSummary['spend_by_currency']);
            $allCampaignsHaveSpend = $visibleCampaigns->isNotEmpty() && $controlSummary['incomplete_campaigns'] === 0;
            $oneMatchingSpendCurrency = $allCampaignsHaveSpend && count($spendCurrencyCodes) === 1 && $spendCurrencyCodes[0] === $budgetCurrency;
            $projectionCurrencyCodes = array_keys($controlSummary['projected_by_currency']);
            $oneMatchingProjectionCurrency = $visibleCampaigns->isNotEmpty() && $projectedCampaigns->every(fn ($amount) => $amount !== null)
                && count($projectionCurrencyCodes) === 1 && $projectionCurrencyCodes[0] === $budgetCurrency;
            if ($oneMatchingSpendCurrency && $controlMonthlyBudget && (float) $controlMonthlyBudget->amount > 0) {
                $controlSummary['spend'] = (float) $controlSummary['spend_by_currency'][$budgetCurrency];
                $controlSummary['spend_percent'] = $controlSummary['spend'] / (float) $controlMonthlyBudget->amount * 100;
            }
            if ($oneMatchingProjectionCurrency && $controlMonthlyBudget && (float) $controlMonthlyBudget->amount > 0) {
                $controlSummary['projected_spend'] = (float) $controlSummary['projected_by_currency'][$budgetCurrency];
                $controlSummary['projected_percent'] = $controlSummary['projected_spend'] / (float) $controlMonthlyBudget->amount * 100;
            }
            $controlSummary['comparison_available'] = $oneMatchingSpendCurrency && $oneMatchingProjectionCurrency;
        }
        $currencyCodes = array_values(array_unique(array_merge(array_keys($budgetByCurrencyMonth), array_keys($spendByCurrencyMonth))));
        sort($currencyCodes);
        $generalCharts = [];
        foreach ($currencyCodes as $currency) {
            $generalCharts[] = [
                'title' => 'Total general · '.$currency,
                'currency' => $currency,
                'months' => $months,
                'budget' => array_map(fn ($month) => round((float) ($budgetByCurrencyMonth[$currency][$month] ?? 0), 2), $months),
                'spend' => array_map(fn ($month) => round((float) ($spendByCurrencyMonth[$currency][$month] ?? 0), 2), $months),
            ];
        }

        $platformCharts = [];
        $platformCodes = array_values(array_unique(array_merge(array_keys($budgetByPlatformCurrencyMonth), array_keys($spendByPlatformCurrencyMonth))));
        sort($platformCodes);
        foreach ($platformCodes as $platformCode) {
            $platformCurrencies = array_values(array_unique(array_merge(
                array_keys($budgetByPlatformCurrencyMonth[$platformCode] ?? []),
                array_keys($spendByPlatformCurrencyMonth[$platformCode] ?? [])
            )));
            sort($platformCurrencies);
            foreach ($platformCurrencies as $currency) {
                $platformCharts[] = [
                    'title' => ($sourceNames[$platformCode] ?? ucfirst($platformCode)).' · '.$currency,
                    'platform' => $platformCode,
                    'currency' => $currency,
                    'months' => $months,
                    'budget' => array_map(fn ($month) => round((float) ($budgetByPlatformCurrencyMonth[$platformCode][$currency][$month] ?? 0), 2), $months),
                    'spend' => array_map(fn ($month) => round((float) ($spendByPlatformCurrencyMonth[$platformCode][$currency][$month] ?? 0), 2), $months),
                ];
            }
        }

        return view('livewire.budgets.overview', [
            'customers' => $customers,
            'sources' => Source::query()->where('is_active', true)->orderBy('name')->get(),
            'tableRows' => $tableRows,
            'generalCharts' => $generalCharts,
            'platformCharts' => $platformCharts,
            'sourceNames' => $sourceNames,
            'hasAccountErrors' => $hasAccountErrors,
            'clientMode' => $this->clientMode,
            'selectedCustomer' => $selectedCustomer,
            'activeTab' => $this->activeTab,
            'controlCampaignData' => $this->controlCampaignData,
            'visibleControlCampaigns' => collect($this->controlCampaignData)->where('platform', $this->controlPlatform)->values(),
            'controlCampaignCounts' => collect($this->controlCampaignData)->countBy('platform'),
            'controlPlatform' => $this->controlPlatform,
            'controlMonthlyBudget' => $controlMonthlyBudget,
            'controlSummary' => $controlSummary,
            'canEditControlSchedule' => $canEditControlSchedule,
            'canEditMonthlyPlan' => $canEditMonthlyPlan,
            'closedControlMonth' => $closedMonth,
            'canEditControlPeriod' => $canEditPeriod,
            'planBudgets' => $planBudgets,
            'controlMonthLabel' => Carbon::parse($this->controlMonth.'-01')->format('m/Y'),
            'campaignRows' => $campaignRows,
            'campaignRowsByPlatform' => $campaignRowsByPlatform,
            'allCampaignPickerRows' => $allCampaignPickerRows,
            'selectedCampaign' => $selectedCampaign,
            'campaignHistoryCampaign' => $campaignHistoryCampaign,
            'campaignHistoryRows' => $campaignHistoryRows,
            'campaignBudgetMonthLabel' => Carbon::parse($selectedBudgetMonth)->format('m/Y'),
            'canEditCampaignBudgets' => $canEditCampaignBudgets,
            'canEditCampaignBudgetMonth' => $canEditCampaignBudgetMonth,
            'campaignErrors' => $this->campaignData['errors'] ?? [],
            'campaignQueriedAt' => $this->campaignData['queried_at'] ?? null,
            'rangeLabel' => $this->dateFrom.' — '.$this->dateTo,
            'hasReport' => $report !== null,
        ]);
    }

    private function monthsInRange(): array
    {
        if (! preg_match('/^\d{4}-\d{2}$/', $this->dateFrom) || ! preg_match('/^\d{4}-\d{2}$/', $this->dateTo)) return [];
        try {
            $cursor = Carbon::createFromFormat('!Y-m', $this->dateFrom);
            $last = Carbon::createFromFormat('!Y-m', $this->dateTo);
        } catch (\Throwable) {
            return [];
        }
        if ($cursor->format('Y-m') !== $this->dateFrom || $last->format('Y-m') !== $this->dateTo) return [];
        $cursor->startOfMonth();
        $last->startOfMonth();
        $months = [];
        while ($cursor <= $last) {
            $months[] = $cursor->format('Y-m');
            $cursor->addMonth();
        }

        return $months;
    }

    private function dateRange(): array
    {
        $from = Carbon::createFromFormat('!Y-m', $this->dateFrom)->startOfMonth();
        $to = Carbon::createFromFormat('!Y-m', $this->dateTo)->endOfMonth()->min(now()->subDay()->startOfDay());
        return [$from, $to];
    }

    private function checkPermission(): void
    {
        abort_unless(Auth::user()?->hasPermission(PermissionCatalog::PREFIX.'.presupuestos.ver'), 403);
    }
}
