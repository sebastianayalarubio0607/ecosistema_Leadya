<?php

namespace App\Livewire\Budgets;

use App\Models\Customer;
use App\Models\MonthlyBudget;
use App\Models\MonthlyBudgetDistribution;
use App\Models\MonthlyBudgetHistory;
use App\Models\Source;
use App\Services\AccessControl\PermissionCatalog;
use App\Services\MonthlyEntityBudgets;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

class BudgetDistribution extends Component
{
    private const MAX_AMOUNT = '999999999999.99';
    private const MAX_TOTAL = '99999999999999.99';
    private const DEFAULT_SCHEDULE = [
        'mode' => 'weekly',
        'weekdays' => [1, 2, 3, 4, 5],
        'month_days' => [],
    ];

    #[Locked]
    public int $customerId;
    #[Locked]
    public string $month;
    #[Locked]
    public array $savedBudgets = [];
    #[Locked]
    public array $savedDistribution = [];
    #[Locked]
    public int $draftTotal = 0;
    #[Locked]
    public array $draftSchedule = self::DEFAULT_SCHEDULE;
    /** @var array<string, int> Monthly amounts in cents, by platform. */
    #[Locked]
    public array $draftAmounts = [];
    #[Locked]
    public ?string $activePlatform = null;

    public string $selectedMonth = '';
    public string $pendingPlatform = '';
    public string $budgetTotal = '';
    public array $platformAmounts = [];
    public array $platformPercentages = [];

    public function mount(int $customerId): void
    {
        $this->customerId = $customerId;
        $this->month = $this->selectedMonth = now()->format('Y-m');
        $this->reloadDistribution();
    }

    public function updatedSelectedMonth(string $value): void
    {
        $this->customer();
        $validator = Validator::make(['selectedMonth' => $value], ['selectedMonth' => ['required', 'date_format:Y-m']]);
        if ($validator->fails()) {
            $this->selectedMonth = $this->month;
            throw new ValidationException($validator);
        }

        $this->month = $value;
        $this->reloadDistribution();
    }

    public function reloadDistribution(): void
    {
        $customer = $this->customer();
        $this->resetValidation();
        $this->savedBudgets = $this->snapshot($this->budgetQuery()->get());
        $this->savedDistribution = $this->distributionSnapshot($this->distributionQuery()->first());
        $this->draftAmounts = $this->savedAmounts();
        $this->draftTotal = $this->referenceTotal($customer);
        $this->draftSchedule = $this->savedSchedule();
        $this->pendingPlatform = '';
        $this->syncInputs();
    }

    public function addPlatform(): void
    {
        $customer = $this->customer();
        $available = $this->availablePlatforms($this->editablePlatforms($customer));
        if (! isset($available[$this->pendingPlatform])) {
            $this->addError('pendingPlatform', 'Selecciona una plataforma disponible.');
            return;
        }

        $this->resetValidation();
        $platform = $this->pendingPlatform;
        $this->draftAmounts[$platform] = $this->toCents($this->savedBudgets[$platform]['amount'] ?? '0.00');
        $this->activePlatform = $platform;
        $this->pendingPlatform = '';
        $this->syncInputs();
    }

    public function removePlatform(string $platform): void
    {
        $editable = $this->editablePlatforms($this->customer());
        abort_unless(isset($editable[$platform], $this->draftAmounts[$platform]), 403);
        $this->resetValidation();
        unset($this->draftAmounts[$platform]);
        $this->syncInputs();
    }

    public function selectPlatformTab(string $platform): void
    {
        $this->customer();
        abort_unless(array_key_exists($platform, $this->draftAmounts), 404);
        $this->activePlatform = $platform;
    }

    public function setScheduleMode(string $mode): void
    {
        abort_if($this->editablePlatforms($this->customer()) === [], 403);
        abort_unless(in_array($mode, ['weekly', 'monthly'], true), 422);
        $this->draftSchedule['mode'] = $mode;
    }

    public function toggleScheduleDay(int $day): void
    {
        abort_if($this->editablePlatforms($this->customer()) === [], 403);
        $weekly = $this->draftSchedule['mode'] === 'weekly';
        $limit = $weekly ? 7 : Carbon::createFromFormat('!Y-m', $this->month)->daysInMonth;
        abort_unless($day >= 1 && $day <= $limit, 422);

        $key = $weekly ? 'weekdays' : 'month_days';
        $days = $this->draftSchedule[$key];
        $days = in_array($day, $days, true) ? array_diff($days, [$day]) : [...$days, $day];
        sort($days, SORT_NUMERIC);
        $this->draftSchedule[$key] = $days;
    }

    public function updateTotalFromDistribution(): void
    {
        abort_if($this->editablePlatforms($this->customer()) === [], 403);
        $distributed = array_sum($this->draftAmounts);
        if ($distributed <= $this->draftTotal) {
            return;
        }
        if ($distributed > $this->toCents(self::MAX_TOTAL)) {
            throw ValidationException::withMessages(['budgetTotal' => 'El total distribuido supera el límite del presupuesto mensual.']);
        }

        $this->resetValidation('budgetTotal');
        $this->draftTotal = $distributed;
        $this->syncInputs();
    }

    public function updatedBudgetTotal(string $value): void
    {
        $editable = $this->editablePlatforms($this->customer());
        abort_if($editable === [], 403);
        $this->resetValidation();
        $validated = Validator::make(['budgetTotal' => $value], [
            'budgetTotal' => ['required', 'numeric', 'decimal:0,2', 'between:0,'.self::MAX_TOTAL],
        ])->validate();
        $total = $this->toCents($validated['budgetTotal']);
        if ($this->draftTotal > 0 && $total > 0 && $total !== $this->draftTotal) {
            $amounts = array_intersect_key($this->draftAmounts, $editable);
            foreach ($amounts as $platform => $amount) {
                $amounts[$platform] = $this->checkedCents($amount * ($total / $this->draftTotal), 'budgetTotal');
            }
            $this->draftAmounts = array_replace($this->draftAmounts, $amounts);
        }

        $this->draftTotal = $total;
        $this->syncInputs();
    }

    public function updatedPlatformAmounts(mixed $value, ?string $platform): void
    {
        $editable = $this->editablePlatforms($this->customer());
        abort_unless($platform !== null && isset($editable[$platform], $this->draftAmounts[$platform]), 403);
        $this->resetValidation();
        $validated = Validator::make(['platformAmounts' => [$platform => $value]], [
            'platformAmounts.*' => ['required', 'numeric', 'decimal:0,2', 'between:0,'.self::MAX_AMOUNT],
        ])->validate();

        $this->draftAmounts[$platform] = $this->toCents($validated['platformAmounts'][$platform]);
        $this->syncInputs();
    }

    public function updatedPlatformPercentages(mixed $value, ?string $platform): void
    {
        $editable = $this->editablePlatforms($this->customer());
        abort_unless($platform !== null && isset($editable[$platform], $this->draftAmounts[$platform]) && $this->draftTotal > 0, 403);
        $this->resetValidation();
        $value = is_string($value) ? str_replace(',', '.', trim($value)) : $value;
        $validated = Validator::make(['platformPercentages' => [$platform => $value]], [
            'platformPercentages.*' => ['required', 'numeric', 'min:0'],
        ])->validate();
        $share = (float) $validated['platformPercentages'][$platform] / 100;
        $this->draftAmounts[$platform] = $this->checkedCents($this->draftTotal * $share, 'platformPercentages.'.$platform);
        $this->syncInputs();
    }

    private function checkedCents(float $amount, string $field): int
    {
        $rounded = round($amount);
        if ($rounded > $this->toCents(self::MAX_AMOUNT)) {
            throw ValidationException::withMessages([$field => 'El importe supera el límite de 999.999.999.999,99 por plataforma.']);
        }

        return (int) $rounded;
    }

    private function syncInputs(): void
    {
        $this->budgetTotal = $this->formatCents($this->draftTotal);
        $this->platformAmounts = array_map($this->formatCents(...), $this->draftAmounts);
        $this->platformPercentages = $this->platformPercentageLabels('');
        if (! isset($this->draftAmounts[$this->activePlatform])) {
            $this->activePlatform = array_key_first($this->draftAmounts);
        }
    }

    public function saveDistribution(): void
    {
        $customer = $this->customer();
        if ($this->getErrorBag()->isNotEmpty()) {
            return;
        }
        DB::transaction(function () use ($customer): void {
            $customer = Customer::query()->whereKey($customer->id)->lockForUpdate()->firstOrFail();
            $budgets = $this->budgetQuery()->lockForUpdate()->get()->keyBy('platform');
            $distribution = $this->distributionQuery()->lockForUpdate()->first();
            if ($this->savedBudgets !== $this->snapshot($budgets) || $this->savedDistribution !== $this->distributionSnapshot($distribution)) {
                throw ValidationException::withMessages(['distribution' => 'El presupuesto cambió en otra sesión. Recarga los datos para continuar.']);
            }

            $editable = $this->editablePlatforms($customer);
            abort_if($editable === [], 403);
            $currency = $this->currency($customer);
            $fields = ['customer_id', 'platform', 'budget_month', 'amount', 'currency_code'];
            $user = Auth::user();
            $savedAmounts = $this->savedAmounts();
            $amounts = $this->draftAmounts + array_fill_keys(array_keys($this->savedBudgets), 0);
            foreach ($amounts as $platform => $amount) {
                $budget = $budgets->get($platform);
                $membershipChanged = isset($savedAmounts[$platform]) !== isset($this->draftAmounts[$platform]);
                $amountChanged = ! $budget || $amount !== $this->toCents($budget->amount);
                if ($amountChanged || $membershipChanged) {
                    abort_unless(isset($editable[$platform]), 403);
                }
                if (! $amountChanged) {
                    continue;
                }
                if ($amount > $this->toCents(self::MAX_AMOUNT)) {
                    throw ValidationException::withMessages([
                        'platformAmounts.'.$platform => 'El importe supera el límite de 999.999.999.999,99 por plataforma.',
                    ]);
                }

                $errorField = isset($this->draftAmounts[$platform]) ? 'platformAmounts.'.$platform : 'distribution';
                MonthlyEntityBudgets::assertPlatformLimit($customer->id, $platform, $this->month.'-01', $amount, $errorField);
                $old = $budget?->only($fields);
                $budget ??= new MonthlyBudget([
                    'customer_id' => $customer->id,
                    'platform' => $platform,
                    'budget_month' => $this->month.'-01',
                    'currency_code' => $currency,
                    'created_by' => $user->id,
                ]);
                $budget->fill(['amount' => $this->formatCents($amount), 'updated_by' => $user->id])->save();

                MonthlyBudgetHistory::create([
                    'monthly_budget_id' => $budget->id,
                    'user_id' => $user->id,
                    'action' => $old ? 'updated' : 'created',
                    'old_values' => $old,
                    'new_values' => $budget->only($fields),
                ]);
            }

            $distribution ??= new MonthlyBudgetDistribution([
                'customer_id' => $customer->id,
                'budget_month' => $this->month.'-01',
            ]);
            $distribution->fill([
                'total_amount' => $this->formatCents($this->draftTotal),
                'currency_code' => $currency,
                'excluded_platforms' => array_keys(array_diff_key($this->savedBudgets, $this->draftAmounts)),
                'schedule' => $this->draftSchedule,
            ])->save();
        });

        $this->reloadDistribution();
        $this->dispatch('notify', message: 'Presupuesto y días de pauta guardados.');
    }

    private function editablePlatforms(Customer $customer): array
    {
        $defaultCurrency = $customer->defaultCurrency?->code;
        $currency = $this->currency($customer);
        $pastMonth = $this->month < now()->format('Y-m');
        if (! $defaultCurrency || ! $currency || ($pastMonth && ! $this->can('modificar_meses_anteriores'))) {
            return [];
        }

        $canEdit = $this->can('editar') && ($pastMonth || $this->can('modificar_mes'));
        $canCreate = $defaultCurrency === $currency && $this->can('crear');

        return $this->sourceQuery()->get()
            ->filter(function (Source $source) use ($canEdit, $canCreate, $currency): bool {
                $budget = $this->savedBudgets[$source->code] ?? null;

                return $budget
                    ? $canEdit && $budget['currency'] === $currency
                    : $source->is_active && $canCreate;
            })
            ->pluck('name', 'code')->all();
    }

    private function availablePlatforms(array $editable): array
    {
        $candidates = array_diff_key($editable, $this->draftAmounts);

        return Source::query()->where('is_active', true)->whereIn('code', array_keys($candidates))
            ->orderBy('name')->pluck('name', 'code')->all();
    }

    private function platforms(): array
    {
        $names = $this->sourceQuery()->orderBy('name')->pluck('name', 'code')->all();
        foreach ($this->savedBudgets as $platform => $budget) {
            $names[$platform] ??= ucfirst($platform);
        }

        return $names;
    }

    private function sourceQuery(): Builder
    {
        return Source::query()->whereNotNull('code')->where('code', '<>', '')
            ->where(fn (Builder $query) => $query->where('is_active', true)->orWhereIn('code', array_keys($this->savedBudgets)));
    }

    private function currency(Customer $customer): ?string
    {
        $includedBudgets = array_intersect_key($this->savedBudgets, $this->savedAmounts());
        $currencies = array_unique(array_column($includedBudgets, 'currency'));

        return match (count($currencies)) {
            0 => $this->savedDistribution['currency'] ?? $customer->defaultCurrency?->code,
            1 => reset($currencies),
            default => null,
        };
    }

    private function savedAmounts(): array
    {
        $excluded = $this->savedDistribution['excluded'] ?? [];
        $amounts = [];
        foreach ($this->savedBudgets as $platform => $budget) {
            $amount = $this->toCents($budget['amount']);
            if ($amount !== 0 || ! in_array($platform, $excluded, true)) {
                $amounts[$platform] = $amount;
            }
        }

        return $amounts;
    }

    private function referenceTotal(Customer $customer): int
    {
        $currency = $this->currency($customer);
        if (! $currency) {
            return 0;
        }
        if (($this->savedDistribution['currency'] ?? null) === $currency) {
            return $this->toCents($this->savedDistribution['total']);
        }

        return array_sum($this->savedAmounts());
    }

    private function distributionQuery(): Builder
    {
        return MonthlyBudgetDistribution::query()
            ->where('customer_id', $this->customerId)
            ->where('budget_month', $this->month.'-01');
    }

    private function distributionSnapshot(?MonthlyBudgetDistribution $distribution): array
    {
        return $distribution ? [
            'total' => $distribution->total_amount,
            'currency' => $distribution->currency_code,
            'excluded' => $distribution->excluded_platforms,
            'schedule' => $distribution->schedule ?? self::DEFAULT_SCHEDULE,
        ] : [];
    }

    private function savedSchedule(): array
    {
        return $this->savedDistribution['schedule'] ?? self::DEFAULT_SCHEDULE;
    }

    private function calendarDays(Carbon $start): array
    {
        $weekly = $this->draftSchedule['mode'] === 'weekly';
        $selected = $this->draftSchedule[$weekly ? 'weekdays' : 'month_days'];
        $days = [];
        $date = $start->copy()->locale('es');
        for ($day = 1; $day <= $start->daysInMonth; $day++, $date->addDay()) {
            $days[$day] = [
                'label' => $date->isoFormat('dddd D [de] MMMM'),
                'selected' => in_array($weekly ? $date->isoWeekday() : $day, $selected, true),
            ];
        }

        return $days;
    }

    private function budgetQuery(): Builder
    {
        return MonthlyBudget::query()
            ->where('customer_id', $this->customerId)
            ->where('budget_month', $this->month.'-01')
            ->orderBy('platform');
    }

    private function snapshot(Collection $budgets): array
    {
        return $budgets->mapWithKeys(fn (MonthlyBudget $budget) => [
            $budget->platform => ['id' => $budget->id, 'amount' => $budget->amount, 'currency' => $budget->currency_code],
        ])->all();
    }

    private function toCents(string $amount): int
    {
        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '');

        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
    }

    private function formatCents(int $amount): string
    {
        return intdiv($amount, 100).'.'.str_pad((string) ($amount % 100), 2, '0', STR_PAD_LEFT);
    }

    private function formatPercentage(float $percentage, string $thousandsSeparator = '.'): string
    {
        return rtrim(rtrim(number_format($percentage, 3, ',', $thousandsSeparator), '0'), ',');
    }

    private function platformPercentageLabels(string $thousandsSeparator): array
    {
        return array_map(
            fn (int $amount) => $this->draftTotal > 0
                ? $this->formatPercentage($amount / $this->draftTotal * 100, $thousandsSeparator)
                : '',
            $this->draftAmounts,
        );
    }

    private function customer(): Customer
    {
        abort_unless($this->can('ver') && in_array($this->customerId, Auth::user()->accessibleCustomerIds(), true), 403);

        return Customer::query()->with('defaultCurrency')->findOrFail($this->customerId);
    }

    private function can(string $action): bool
    {
        return Auth::user()?->hasPermission(PermissionCatalog::PREFIX.'.presupuestos.'.$action) ?? false;
    }

    public function render()
    {
        $customer = $this->customer();
        $start = Carbon::createFromFormat('!Y-m', $this->month);
        $end = $start->copy()->endOfMonth()->startOfDay();
        $editable = $this->editablePlatforms($customer);
        $distributed = array_sum($this->draftAmounts);
        $savedAmounts = $this->savedAmounts();
        $calendarDays = $this->calendarDays($start);
        $hasScheduleChanges = $this->draftSchedule !== $this->savedSchedule();

        return view('livewire.budgets.budget-distribution', [
            'start' => $start,
            'end' => $end,
            'calendarDays' => $calendarDays,
            'pacingDays' => count(array_filter(array_column($calendarDays, 'selected'))),
            'selectedPacingDays' => array_keys(array_filter($calendarDays, fn (array $day) => $day['selected'])),
            'platforms' => array_intersect_key($this->platforms(), $this->draftAmounts),
            'currency' => $this->currency($customer),
            'defaultCurrency' => $customer->defaultCurrency?->code,
            'editablePlatforms' => $editable,
            'availablePlatforms' => $this->availablePlatforms($editable),
            'distributedAmount' => $this->formatCents($distributed),
            'platformPercentageLabels' => $this->platformPercentageLabels('.'),
            'distributedPercentage' => $this->draftTotal > 0 ? $this->formatPercentage($distributed / $this->draftTotal * 100) : null,
            'difference' => $this->draftTotal - $distributed,
            'differenceAmount' => $this->formatCents(abs($this->draftTotal - $distributed)),
            'hasRemovedPlatforms' => array_diff_key($savedAmounts, $this->draftAmounts) !== [],
            'hasScheduleChanges' => $hasScheduleChanges,
            'hasChanges' => $hasScheduleChanges || $this->draftAmounts != $savedAmounts || $this->draftTotal !== $this->referenceTotal($customer),
        ]);
    }
}
