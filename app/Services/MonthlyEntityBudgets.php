<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\MonthlyBudget;
use App\Models\MonthlyEntityBudget;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MonthlyEntityBudgets
{
    public function save(int $customerId, string $platform, string $date, string $type, array $row, int $amountCents, string $field): void
    {
        if (! MonthlyEntityBudget::storageReady()) {
            throw ValidationException::withMessages([$field => 'La asignación de presupuestos por fila todavía no está disponible.']);
        }

        DB::transaction(function () use ($customerId, $platform, $date, $type, $row, $amountCents, $field): void {
            Customer::query()->whereKey($customerId)->lockForUpdate()->firstOrFail();
            $budget = MonthlyBudget::query()->where('customer_id', $customerId)->where('platform', $platform)
                ->where('budget_month', $date)->first();
            if (! $budget) {
                throw ValidationException::withMessages([$field => 'Guarda primero el presupuesto mensual de la plataforma.']);
            }

            MonthlyEntityBudget::query()->updateOrCreate([
                'customer_id' => $customerId,
                'platform' => $platform,
                'budget_month' => $date,
                'account_id' => $row['account_id'],
                'entity_type' => $type,
                'entity_id' => $row['id'],
            ], [
                'campaign_id' => $row['campaign_id'],
                'group_id' => $row['group_id'],
                'amount_cents' => $amountCents,
            ]);

            self::assertPlatformLimit($customerId, $platform, $date, (int) round((float) $budget->amount * 100), $field);
            $this->assertParentLimits($customerId, $platform, $date, $row, $field);
        });
    }

    public static function assertPlatformLimit(int $customerId, string $platform, string $date, int $limitCents, string $field): void
    {
        if (! MonthlyEntityBudget::storageReady()) {
            return;
        }

        $largestTotal = MonthlyEntityBudget::query()->forMonth($customerId, $platform, $date)
            ->selectRaw('SUM(amount_cents) AS assigned_total')->groupBy('entity_type')
            ->orderByDesc('assigned_total')->first()?->assigned_total;
        if ($largestTotal > $limitCents) {
            $limit = number_format($limitCents / 100, 0, ',', '.');
            throw ValidationException::withMessages([
                $field => "La suma de los presupuestos asignados en este nivel supera el límite de la plataforma ({$limit}).",
            ]);
        }
    }

    private function assertParentLimits(int $customerId, string $platform, string $date, array $row, string $field): void
    {
        $budgets = MonthlyEntityBudget::query()->forMonth($customerId, $platform, $date)
            ->where('account_id', $row['account_id'])->where('campaign_id', $row['campaign_id'])->get();
        $campaign = $budgets->firstWhere('entity_type', 'campaigns');
        $groups = $budgets->where('entity_type', 'groups');
        $ads = $budgets->where('entity_type', 'ads');

        if ($campaign && max($groups->sum('amount_cents'), $ads->sum('amount_cents')) > $campaign->amount_cents) {
            throw ValidationException::withMessages([$field => 'Las asignaciones superan el presupuesto de la campaña.']);
        }

        $adsByGroup = $ads->groupBy('group_id');
        foreach ($groups as $group) {
            if (($adsByGroup->get($group->entity_id)?->sum('amount_cents') ?? 0) > $group->amount_cents) {
                throw ValidationException::withMessages([$field => 'Las asignaciones superan el presupuesto del grupo de anuncios.']);
            }
        }
    }
}
