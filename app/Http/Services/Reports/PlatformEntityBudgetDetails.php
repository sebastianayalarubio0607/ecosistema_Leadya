<?php

namespace App\Http\Services\Reports;

use App\Models\CampaignDailyBudget;
use App\Models\CampaignEntityDailyBudget;
use App\Models\CampaignOperatingSchedule;
use App\Models\Customer;
use App\Models\GoogleAdsAd;
use App\Models\GoogleAdsAdGroup;
use App\Models\GoogleAdsCampaign;
use App\Models\MetaAdInsight;
use App\Models\MonthlyEntityBudget;
use App\Support\MetaAdAccountId;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class PlatformEntityBudgetDetails
{
    public function __construct(private PlatformBudgetConfiguration $configuration) {}

    public function forRows(Customer $customer, string $platform, string $type, array $plan, Collection $rows): Collection
    {
        if ($rows->isEmpty()) {
            return $rows;
        }

        $month = Carbon::createFromFormat('!Y-m', $plan['month']);
        $start = $month->toDateString();
        $end = $month->copy()->endOfMonth()->toDateString();
        $today = now()->toDateString();
        $through = min($end, now()->subDay()->toDateString());
        $campaignIds = $rows->pluck('campaign_id')->unique();
        $entityIds = $rows->flatMap(fn (array $row) => [$row['id'], $row['campaign_id'], $row['group_id']])->filter()->unique();
        $monthlyBudgets = MonthlyEntityBudget::storageReady()
            ? MonthlyEntityBudget::query()->forMonth($customer->id, $platform, $start)
                ->whereIn('entity_id', $entityIds)->get()->keyBy(fn (MonthlyEntityBudget $row) => $row->account_id.'|'.$row->entity_type.'|'.$row->entity_id)
            : collect();
        $monthScope = fn ($query) => $query->where('customer_id', $customer->id)
            ->where('platform', $platform)->where('budget_month', $start)->whereIn('campaign_id', $campaignIds);
        $schedules = $monthScope(CampaignOperatingSchedule::query())->get()
            ->keyBy(fn ($row) => $this->key($platform, $row->account_id, $row->campaign_id));
        $campaignBudgets = $monthScope(CampaignDailyBudget::query())->get()
            ->keyBy(fn ($row) => $this->key($platform, $row->account_id, $row->campaign_id));
        $entityBudgets = $type === 'campaigns' ? collect() : $monthScope(CampaignEntityDailyBudget::query())
            ->where(function ($query) use ($type, $rows): void {
                $query->where(fn ($groups) => $groups->where('entity_type', 'group')->whereIn('entity_id', $rows->pluck('group_id')));
                if ($type === 'ads') {
                    $query->orWhere(fn ($ads) => $ads->where('entity_type', 'ad')->whereIn('entity_id', $rows->pluck('id')));
                }
            })->get()
            ->keyBy(fn ($row) => $this->key($platform, $row->account_id, $row->campaign_id).'|'.$row->entity_type.'|'.$row->entity_id);
        $spendRows = $this->spend($customer, $platform, $type, $start, $through, $rows);
        $missingSpend = $rows->reject(fn (array $row) => $spendRows->has($this->key($platform, $row['account_id'], $row['id'])));
        $liveSpend = $this->configuration->spendForRows($customer, $platform, $type, $start, $through, $missingSpend);
        $settings = $this->configuration->forRows($customer, $platform, $rows);

        return $rows->map(function (array $row) use ($platform, $type, $plan, $start, $end, $today, $through, $schedules, $campaignBudgets, $entityBudgets, $monthlyBudgets, $spendRows, $liveSpend, $settings): array {
            $account = $row['account_id'];
            $campaignKey = $this->key($platform, $account, $row['campaign_id']);
            $schedule = $schedules->get($campaignKey);
            $dailyBudgets = [
                'campaigns' => $campaignBudgets->get($campaignKey),
                'groups' => $entityBudgets->get($campaignKey.'|group|'.$row['group_id']),
                'ads' => $entityBudgets->get($campaignKey.'|ad|'.$row['id']),
            ];
            $daily = $dailyBudgets[$type];
            $monthly = [
                'campaigns' => $monthlyBudgets->get($account.'|campaigns|'.$row['campaign_id']),
                'groups' => $monthlyBudgets->get($account.'|groups|'.$row['group_id']),
                'ads' => $monthlyBudgets->get($account.'|ads|'.$row['id']),
            ];
            $actual = $spendRows->get($this->key($platform, $account, $row['id']));
            $reported = $liveSpend[$account][$row['id']] ?? null;
            $accountSettings = $settings[$account] ?? [];
            $accountSettings['currency'] ??= $reported['currency'] ?? null;
            $configuration = $this->metadata($platform, $type, $row, $accountSettings, $actual);

            $first = max($configuration['start_date'] ?? '', $schedule?->start_date?->toDateString() ?? '') ?: $start;
            $last = min($configuration['end_date'] ?? '9999-12-31', $schedule?->end_date?->toDateString() ?? '9999-12-31');
            $last = $last === '9999-12-31' ? $end : $last;
            $campaignFirst = max($configuration['campaign_start_date'] ?? '', $schedule?->start_date?->toDateString() ?? '') ?: $start;
            $campaignLast = min($configuration['campaign_end_date'] ?? $end, $schedule?->end_date?->toDateString() ?? $end);
            $campaignDates = $this->pacingDates($plan['days'], $start, $campaignFirst, $campaignLast, $schedule?->weekdays);
            $dates = array_filter($campaignDates, fn (string $date) => $date >= $first && $date <= $last);
            $remainingDays = count(array_filter($dates, fn (string $date) => $date >= $today));
            $estimates = $this->platformEstimates($configuration, $campaignDates, $dates, $start, $end);
            if ($type === 'campaigns' && $configuration['platform_daily'] === null && $estimates['daily_from_groups'] !== null) {
                $configuration['platform_daily'] = $estimates['daily_from_groups'];
                $configuration['platform_daily_from_groups'] = true;
            }
            $budget = $this->allocation($type, $row['group_id'], $schedule, $dailyBudgets, $monthly, count($campaignDates), count($dates), $plan, $estimates, $configuration['currency']);
            $spend = $actual !== null ? (float) $actual->total_spend : ($reported['amount'] ?? ($start > $through ? 0.0 : null));
            $actualCurrency = $configuration['currency'];
            $comparable = $budget['currency'] !== null && ($spend === 0.0 || $budget['currency'] === $actualCurrency);
            $spendForBalance = $comparable ? $spend : null;
            if ($spend === null && $dates !== [] && $remainingDays === count($dates) && $start >= substr($today, 0, 7).'-01') {
                $spendForBalance = 0.0;
            }
            $balance = $budget['amount'] !== null && $spendForBalance !== null
                ? round($budget['amount'] - $spendForBalance, 2) : null;

            return array_merge($row, $configuration, [
                'start_date' => $first,
                'end_date' => $last,
                'pacing_days' => count($dates),
                'remaining_days' => $remainingDays,
                'allocation_percent' => $budget['percent'],
                'budget' => $budget['amount'],
                'assigned_budget' => $monthly[$type] ? $monthly[$type]->amount_cents / 100 : null,
                'budget_currency' => $budget['currency'],
                'budget_estimated' => $budget['estimated'],
                'spend' => $spend,
                'spend_percent' => $comparable && $spend !== null && $budget['amount'] > 0
                    ? $spend / $budget['amount'] * 100 : null,
                'balance' => $balance,
                'leadsquality_daily' => $daily?->amount,
                'leadsquality_currency' => $daily?->currency_code,
                'suggested_daily' => $balance !== null && $remainingDays > 0
                    ? max(0, $balance) / $remainingDays : null,
            ]);
        });
    }

    private function spend(Customer $customer, string $platform, string $type, string $start, string $end, Collection $rows): Collection
    {
        if ($start > $end) {
            return collect();
        }

        $ids = $rows->pluck('id')->unique();
        $accounts = $rows->pluck('account_id')->unique();
        if ($platform === 'meta') {
            $id = ['campaigns' => 'campaign_id', 'groups' => 'adset_id', 'ads' => 'ad_id'][$type];
            return MetaAdInsight::query()
                ->whereHas('ad.adSet.campaign.account.customers', fn ($query) => $query->where('customers.id', $customer->id))
                ->whereBetween('date_start', [$start, $end])->whereIn($id, $ids)
                ->whereIn('account_id', $accounts->flatMap(fn ($account) => MetaAdAccountId::candidates($account)))
                ->selectRaw("REPLACE(account_id, 'act_', '') AS external_account, {$id} AS external_id")
                ->selectRaw('SUM(spend) AS total_spend, MAX(objective) AS objective, MAX(optimization_goal) AS optimization_goal, COUNT(DISTINCT optimization_goal) AS optimization_count')
                ->groupByRaw("REPLACE(account_id, 'act_', ''), {$id}")->get()
                ->keyBy(fn ($row) => $this->key($platform, $row->external_account, $row->external_id));
        }

        [$model, $id] = match ($type) {
            'campaigns' => [GoogleAdsCampaign::class, 'google_campaign_id'],
            'groups' => [GoogleAdsAdGroup::class, 'google_ad_group_id'],
            'ads' => [GoogleAdsAd::class, 'google_ad_id'],
        };

        return $model::query()->where('customer_id', $customer->id)
            ->whereBetween('report_date', [$start, $end])->whereIn($id, $ids)
            ->whereIn('google_ads_customer_id', $accounts)
            ->selectRaw("google_ads_customer_id, {$id} AS external_id, SUM(cost) AS total_spend")
            ->groupBy('google_ads_customer_id', $id)->get()
            ->keyBy(fn ($row) => $this->key($platform, $row->google_ads_customer_id, $row->external_id));
    }

    private function metadata(string $platform, string $type, array $row, array $settings, mixed $actual): array
    {
        $campaign = $settings['campaigns'][$row['campaign_id']] ?? [];
        if ($platform === 'google') {
            $daily = data_get($campaign, 'campaignBudget.amountMicros');
            $campaignDaily = is_numeric($daily) && data_get($campaign, 'campaignBudget.period') === 'DAILY'
                ? (float) $daily / 1_000_000 : null;
            $first = $this->date(data_get($campaign, 'campaign.startDateTime'));
            $last = $this->date(data_get($campaign, 'campaign.endDateTime'));
            return [
                'objective' => $settings['objectives'][$row['campaign_id']] ?? null,
                'optimization' => data_get($campaign, 'campaign.biddingStrategyType'),
                'campaign_start_date' => $first,
                'campaign_end_date' => $last,
                'start_date' => $first,
                'end_date' => $last,
                'platform_daily' => $type === 'campaigns' ? $campaignDaily : null,
                'campaign_daily' => $campaignDaily,
                'group_daily' => null,
                'currency' => data_get($campaign, 'customer.currencyCode')
                    ?? collect($settings['campaigns'] ?? [])->pluck('customer.currencyCode')->filter()->first()
                    ?? $settings['currency'] ?? null,
            ];
        }

        $group = $settings['groups'][$row['group_id']] ?? [];
        $adSets = $settings['groups_by_campaign'][$row['campaign_id']] ?? collect();
        $currency = $settings['currency'] ?? null;
        $campaignFirst = $this->date($campaign['start_time'] ?? null);
        $campaignLast = $this->date($campaign['stop_time'] ?? null);
        $minorUnit = in_array($currency, ['JPY', 'KRW', 'VND', 'CLP'], true) ? 1 : 100;
        $campaignDaily = $currency ? $this->metaAmount($campaign['daily_budget'] ?? null, $minorUnit) : null;
        $groupDaily = $currency ? $this->metaAmount($group['daily_budget'] ?? null, $minorUnit) : null;
        $optimizationGoals = $adSets->pluck('optimization_goal')->filter()->unique();

        return [
            'objective' => $campaign['objective'] ?? $row['objective'] ?? $actual?->objective,
            'optimization' => $group['optimization_goal'] ?? $row['optimization']
                ?? (($actual?->optimization_count ?? 0) > 1 ? 'Varios' : $actual?->optimization_goal)
                ?? ($type === 'campaigns' ? ($optimizationGoals->count() > 1 ? 'Varios' : $optimizationGoals->first()) : null),
            'campaign_start_date' => $campaignFirst,
            'campaign_end_date' => $campaignLast,
            'start_date' => max($campaignFirst ?? '', $this->date($group['start_time'] ?? null) ?? '') ?: null,
            'end_date' => collect([$campaignLast, $this->date($group['end_time'] ?? null)])->filter()->min(),
            'platform_daily' => match ($type) {
                'campaigns' => $campaignDaily,
                'groups' => $groupDaily,
                'ads' => null,
            },
            'campaign_daily' => $campaignDaily,
            'group_daily' => $groupDaily,
            'campaign_lifetime' => $currency ? $this->metaAmount($campaign['lifetime_budget'] ?? null, $minorUnit) : null,
            'group_lifetime' => $currency ? $this->metaAmount($group['lifetime_budget'] ?? null, $minorUnit) : null,
            'group_start_date' => $this->date($group['start_time'] ?? null),
            'group_end_date' => $this->date($group['end_time'] ?? null),
            'ad_sets' => $adSets,
            'minor_unit' => $minorUnit,
            'currency' => $currency,
        ];
    }

    private function metaAmount(mixed $value, int $minorUnit): ?float
    {
        return is_numeric($value) && (float) $value > 0 ? (float) $value / $minorUnit : null;
    }

    private function platformEstimates(array $configuration, array $campaignDates, array $dates, string $monthStart, string $monthEnd): array
    {
        $campaign = $this->estimate(
            $configuration['campaign_daily'], $configuration['campaign_lifetime'] ?? null,
            $configuration['campaign_start_date'], $configuration['campaign_end_date'], $campaignDates, $monthStart, $monthEnd,
        );
        $group = $this->estimate(
            $configuration['group_daily'], $configuration['group_lifetime'] ?? null,
            $configuration['group_start_date'] ?? null, $configuration['group_end_date'] ?? null, $dates, $monthStart, $monthEnd,
        );
        $dailyFromGroups = null;
        if ($campaign === null && $configuration['currency'] && empty($configuration['campaign_lifetime'])) {
            foreach ($configuration['ad_sets'] ?? [] as $set) {
                if (in_array($set['effective_status'] ?? $set['status'] ?? null, ['ARCHIVED', 'DELETED'], true)) {
                    continue;
                }
                $first = $this->date($set['start_time'] ?? null);
                $last = $this->date($set['end_time'] ?? null);
                $setDates = array_filter($campaignDates, fn (string $date) => (! $first || $date >= $first) && (! $last || $date <= $last));
                if ($setDates === []) {
                    continue;
                }
                $daily = $this->metaAmount($set['daily_budget'] ?? null, $configuration['minor_unit']);
                $lifetime = $this->metaAmount($set['lifetime_budget'] ?? null, $configuration['minor_unit']);
                $amount = $this->estimate($daily, $lifetime, $first, $last, $setDates, $monthStart, $monthEnd);
                if ($amount !== null) {
                    $campaign = ($campaign ?? 0.0) + $amount;
                }
                if ($daily !== null) {
                    $dailyFromGroups = ($dailyFromGroups ?? 0.0) + $daily;
                }
            }
        }

        return ['campaigns' => $campaign, 'groups' => $group, 'daily_from_groups' => $dailyFromGroups];
    }

    private function estimate(?float $daily, ?float $lifetime, ?string $first, ?string $last, array $dates, string $monthStart, string $monthEnd): ?float
    {
        if ($daily !== null) {
            return round($daily * count($dates), 2);
        }
        if ($lifetime === null || ! $first || ! $last || $first > $last) {
            return null;
        }
        if ($dates === []) {
            return 0.0;
        }

        $totalDays = Carbon::parse($first)->diffInDays($last) + 1;
        $monthDays = Carbon::parse(max($first, $monthStart))->diffInDays(min($last, $monthEnd)) + 1;

        return round($lifetime * $monthDays / $totalDays, 2);
    }

    private function date(?string $value): ?string
    {
        return $value && preg_match('/^\d{4}-\d{2}-\d{2}/', $value, $match) ? $match[0] : null;
    }

    private function pacingDates(array $days, string $monthStart, string $first, string $last, ?array $weekdays): array
    {
        $month = substr($monthStart, 0, 7);
        $weekdays = $weekdays === null ? null : array_map('intval', $weekdays);
        $dates = [];
        foreach ($days as $day) {
            $date = sprintf('%s-%02d', $month, $day);
            if ($date >= $first && $date <= $last && ($weekdays === null
                || in_array(Carbon::parse($date)->isoWeekday(), $weekdays, true))) {
                $dates[] = $date;
            }
        }

        return $dates;
    }

    private function allocation(string $type, ?string $groupId, ?CampaignOperatingSchedule $schedule, array $dailyBudgets, array $monthly, int $campaignDays, int $days, array $plan, array $estimates, ?string $currency): array
    {
        $campaignPercent = $schedule ? (float) $schedule->allocation_percent : null;
        $campaign = $this->assignedBudget($plan, $campaignPercent, $dailyBudgets['campaigns'], $campaignDays, $monthly['campaigns'], $plan['currency'], $estimates['campaigns'], $currency);
        if ($type === 'campaigns') {
            return $campaign;
        }

        $groupShare = $schedule?->group_allocations[$groupId] ?? null;
        $group = $this->assignedBudget($campaign, $groupShare === null ? null : (float) $groupShare, $dailyBudgets['groups'], $days, $monthly['groups'], $plan['currency'], $estimates['groups'], $currency);

        return $type === 'groups' ? $group : $this->assignedBudget($group, null, $dailyBudgets['ads'], $days, $monthly['ads'], $plan['currency']);
    }

    private function assignedBudget(array $parent, ?float $percent, CampaignDailyBudget|CampaignEntityDailyBudget|null $daily, int $days, ?MonthlyEntityBudget $monthly, ?string $assignedCurrency, ?float $estimate = null, ?string $platformCurrency = null): array
    {
        $amount = null;
        $currency = null;
        $estimated = false;
        if ($monthly) {
            $amount = $monthly->amount_cents / 100;
            $currency = $assignedCurrency;
            $percent = $parent['amount'] > 0 && $currency && $currency === $parent['currency'] ? $amount / $parent['amount'] * 100 : null;
        } elseif ($percent !== null && $parent['amount'] !== null && $parent['currency'] && ($percent > 0 || ! $daily)) {
            $amount = round($parent['amount'] * $percent / 100, 2);
            $currency = $parent['currency'];
            $estimated = $parent['estimated'] ?? false;
        } elseif ($daily || ($estimate !== null && $platformCurrency !== null)) {
            $amount = $daily ? round((float) $daily->amount * $days, 2) : $estimate;
            $currency = $daily?->currency_code ?? $platformCurrency;
            $estimated = $daily === null;
            $percent = $parent['amount'] > 0 && $currency === $parent['currency'] ? $amount / $parent['amount'] * 100 : null;
        }

        return ['percent' => $percent, 'amount' => $amount, 'currency' => $currency, 'estimated' => $estimated];
    }

    private function key(string $platform, string $account, string $id): string
    {
        return ($platform === 'meta' ? MetaAdAccountId::normalize($account) : $account).'|'.$id;
    }
}
