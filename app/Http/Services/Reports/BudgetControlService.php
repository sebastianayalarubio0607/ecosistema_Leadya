<?php

namespace App\Http\Services\Reports;

use App\Models\Customer;
use App\Models\CampaignDailyBudget;
use App\Models\CampaignEntityDailyBudget;
use App\Models\CampaignOperatingSchedule;
use App\Models\GoogleAdsAd;
use App\Models\GoogleAdsAdGroup;
use App\Models\GoogleAdsCampaign;
use App\Models\MetaCampaign;
use App\Models\MetaAdInsight;
use App\Models\MonthlyBudget;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Builds the campaign > group > ad tree from the platform sync tables. */
class BudgetControlService
{
    public function forCustomer(Customer $customer, Carbon $from, Carbon $to, array $platformCampaigns = [], ?string $budgetMonth = null): array
    {
        $budgetIndex = collect($platformCampaigns)->keyBy(fn (array $row) => $this->key(
            (string) ($row['platform'] ?? ''),
            (string) ($row['account_id'] ?? ''),
            (string) ($row['campaign_id'] ?? '')
        ));
        $leadsQualityBudgets = CampaignDailyBudget::query()->where('customer_id', $customer->id)
            ->when($budgetMonth, fn ($query) => $query->whereDate('budget_month', Carbon::createFromFormat('!Y-m', $budgetMonth)->startOfMonth()->toDateString()))
            ->get()->keyBy(fn ($row) => $this->key($row->platform, $row->account_id, $row->campaign_id));
        $schedules = CampaignOperatingSchedule::query()->where('customer_id', $customer->id)
            ->when($budgetMonth, fn ($query) => $query->whereDate('budget_month', Carbon::createFromFormat('!Y-m', $budgetMonth)->startOfMonth()->toDateString()))
            ->get()->keyBy(fn ($row) => $this->key($row->platform, $row->account_id, $row->campaign_id));
        $platformBudgets = MonthlyBudget::query()->where('customer_id', $customer->id)
            ->whereDate('budget_month', Carbon::createFromFormat('!Y-m', $budgetMonth ?? $from->format('Y-m'))->startOfMonth()->toDateString())
            ->get()->keyBy('platform');
        $entityBudgets = CampaignEntityDailyBudget::query()->where('customer_id', $customer->id)
            ->when($budgetMonth, fn ($query) => $query->whereDate('budget_month', Carbon::createFromFormat('!Y-m', $budgetMonth)->startOfMonth()->toDateString()))
            ->get()->keyBy(fn ($row) => $this->key($row->platform, $row->account_id, $row->campaign_id).'|'.$row->entity_type.'|'.$row->entity_id);

        $tree = array_merge(
            $this->googleTree($customer, $from, $to, $budgetIndex, $leadsQualityBudgets),
            $this->metaTree($customer, $from, $to, $budgetIndex, $leadsQualityBudgets)
        );

        $known = collect($tree)->keyBy(fn (array $row) => $this->key($row['platform'], $row['account_id'], $row['id']));
        foreach ($platformCampaigns as $platformCampaign) {
            $key = $this->key((string) ($platformCampaign['platform'] ?? ''), (string) ($platformCampaign['account_id'] ?? ''), (string) ($platformCampaign['campaign_id'] ?? ''));
            if ($known->has($key)) continue;
            $savedBudget = $leadsQualityBudgets->get($key);
            $tree[] = [
                'platform' => $platformCampaign['platform'], 'platform_name' => $platformCampaign['platform_name'],
                'account_id' => $platformCampaign['account_id'], 'account_name' => $platformCampaign['account'] ?? '',
                'id' => $platformCampaign['campaign_id'], 'name' => $platformCampaign['name'],
                'status' => $platformCampaign['status'] ?? '—',
                'is_active' => (bool) ($platformCampaign['is_active'] ?? $this->isActiveStatus((string) ($platformCampaign['status'] ?? ''))),
                'is_paused' => $this->isPausedStatus((string) ($platformCampaign['status'] ?? '')),
                'is_inactive' => $this->isInactiveStatus((string) ($platformCampaign['status'] ?? '')),
                'group_label' => $platformCampaign['platform'] === 'meta' ? 'Conjuntos de anuncios' : 'Grupos de anuncios',
                'groups' => [], 'spend' => 0, 'impressions' => 0, 'clicks' => 0, 'conversions' => 0, 'daily_spend' => [],
                'platform_budget' => $platformCampaign['budget'] ?? null,
                'budget_period' => $platformCampaign['budget_period'] ?? null,
                'currency' => $platformCampaign['currency'] ?? '—',
                'leadsquality_budget' => $savedBudget ? (float) $savedBudget->amount : null,
                'leadsquality_currency' => $savedBudget?->currency_code,
            ];
        }
        $knownCampaignKeys = collect($tree)->mapWithKeys(fn (array $row) => [
            $this->key($row['platform'], $row['account_id'], $row['id']) => true,
        ]);
        foreach ($leadsQualityBudgets->merge($schedules) as $campaignKey => $savedCampaign) {
            if ($knownCampaignKeys->has($campaignKey)) continue;
            $platformBudget = $budgetIndex->get($campaignKey, []);
            $leadsQualityBudget = $leadsQualityBudgets->get($campaignKey);
            $tree[] = [
                'platform' => $savedCampaign->platform,
                'platform_name' => $savedCampaign->platform === 'meta' ? 'Meta Ads' : 'Google Ads',
                'account_id' => $savedCampaign->account_id,
                'account_name' => $savedCampaign->account_id,
                'id' => $savedCampaign->campaign_id,
                'name' => $savedCampaign->campaign_name ?: 'Campaña '.$savedCampaign->campaign_id,
                'status' => 'INACTIVE', 'is_active' => false, 'is_paused' => false, 'is_inactive' => true,
                'group_label' => $savedCampaign->platform === 'meta' ? 'Conjuntos de anuncios' : 'Grupos de anuncios',
                'groups' => [], 'spend' => 0, 'impressions' => 0, 'clicks' => 0, 'conversions' => 0, 'daily_spend' => [],
                'platform_budget' => $platformBudget['budget'] ?? null,
                'budget_period' => $platformBudget['budget_period'] ?? null,
                'currency' => $platformBudget['currency'] ?? $leadsQualityBudget?->currency_code ?? '—',
                'leadsquality_budget' => $leadsQualityBudget ? (float) $leadsQualityBudget->amount : null,
                'leadsquality_currency' => $leadsQualityBudget?->currency_code,
            ];
        }
        usort($tree, fn (array $a, array $b) => strcmp($a['platform_name'].'|'.$a['name'], $b['platform_name'].'|'.$b['name']));

        foreach ($tree as &$campaign) {
            $campaignKey = $this->key($campaign['platform'], $campaign['account_id'], $campaign['id']);
            $campaign['key'] = 'budget_control_'.md5($campaignKey);
            $campaign['leadsquality_input_key'] = 'campaign_'.md5($campaignKey);
            $schedule = $schedules->get($campaignKey);
            $campaign['weekdays'] = array_values(array_map('intval', $schedule?->weekdays ?? [1, 2, 3, 4, 5, 6, 7]));
            $campaign['allocation_percent'] = (float) ($schedule?->allocation_percent ?? 0);
            $campaign['group_allocation_percent'] = array_sum($schedule?->group_allocations ?? []);
            $campaign['start_date'] = $schedule?->start_date?->toDateString();
            $campaign['end_date'] = $schedule?->end_date?->toDateString();
            $platformBudget = $platformBudgets->get($campaign['platform']);
            $campaign['platform_monthly_budget'] = $platformBudget ? (float) $platformBudget->amount : null;
            $campaign['allocated_budget'] = $platformBudget ? round((float) $platformBudget->amount * $campaign['allocation_percent'] / 100, 2) : null;
            $campaign['allocated_budget_currency'] = $platformBudget?->currency_code;
            foreach ($campaign['groups'] as &$group) {
                $this->attachEntityBudget($group, $campaign, 'group', $entityBudgets);
                $group['allocation_percent'] = (float) ($schedule?->group_allocations[$group['id']] ?? 0);
                $group['allocated_budget'] = $campaign['allocated_budget'] === null
                    ? null : round($campaign['allocated_budget'] * $group['allocation_percent'] / 100, 2);
                $group['allocated_budget_currency'] = $campaign['allocated_budget_currency'];
                foreach ($group['ads'] as &$ad) $this->attachEntityBudget($ad, $campaign, 'ad', $entityBudgets);
                unset($ad);
            }
            unset($group);
            $this->addForecast($campaign, $from, $to);
        }
        unset($campaign);

        return $tree;
    }

    private function googleTree(Customer $customer, Carbon $from, Carbon $to, Collection $budgetIndex, Collection $leadsQualityBudgets): array
    {
        $campaignRows = GoogleAdsCampaign::query()
            ->where('customer_id', $customer->id)
            ->whereBetween('report_date', [$from->toDateString(), $to->toDateString()])
            ->orderBy('campaign_name')
            ->get();
        $groups = GoogleAdsAdGroup::query()->where('customer_id', $customer->id)
            ->whereBetween('report_date', [$from->toDateString(), $to->toDateString()])->get()
            ->groupBy(fn ($row) => $row->google_ads_customer_id.'|'.$row->google_campaign_id.'|'.$row->google_ad_group_id);
        $ads = GoogleAdsAd::query()->where('customer_id', $customer->id)
            ->whereBetween('report_date', [$from->toDateString(), $to->toDateString()])->get()
            ->groupBy(fn ($row) => $row->google_ads_customer_id.'|'.$row->google_campaign_id.'|'.$row->google_ad_group_id.'|'.$row->google_ad_id);

        $tree = [];
        foreach ($campaignRows->groupBy(fn ($row) => $row->google_ads_customer_id.'|'.$row->google_campaign_id) as $key => $rows) {
            [$accountId, $campaignId] = explode('|', $key, 2);
            $campaign = $this->googleMetrics($rows);
            $campaign['platform'] = 'google';
            $campaign['platform_name'] = 'Google Ads';
            $campaign['account_id'] = $accountId;
            $campaign['name'] = $rows->last()->campaign_name ?: 'Campaña '.$campaignId;
            $campaign['id'] = $campaignId;
            $campaign['status'] = $rows->last()->campaign_status ?: '—';
            $campaign['is_active'] = $this->isActiveStatus($campaign['status']);
            $campaign['is_paused'] = $this->isPausedStatus($campaign['status']);
            $campaign['is_inactive'] = $this->isInactiveStatus($campaign['status']);
            $campaign['daily_spend'] = $rows->groupBy(fn ($row) => $row->report_date->toDateString())
                ->map(fn ($dayRows) => round((float) $dayRows->sum('cost'), 2))->all();
            $campaign['group_label'] = 'Grupos de anuncios';
            $campaign['groups'] = [];

            foreach ($groups->filter(fn ($items, $groupKey) => str_starts_with($groupKey, $accountId.'|'.$campaignId.'|')) as $groupKey => $groupRows) {
                [, , $groupId] = explode('|', $groupKey, 3);
                $group = $this->googleMetrics($groupRows);
                $group['id'] = $groupId;
                $group['name'] = $groupRows->last()->ad_group_name ?: 'Grupo '.$groupId;
                $group['status'] = $groupRows->last()->ad_group_status ?: '—';
                $group['ads'] = [];
                foreach ($ads->filter(fn ($items, $adKey) => str_starts_with($adKey, $groupKey.'|')) as $adKey => $adRows) {
                    $adId = substr($adKey, strlen($groupKey) + 1);
                    $ad = $this->googleMetrics($adRows);
                    $ad['id'] = $adId;
                    $ad['name'] = 'Anuncio '.$adId;
                    $ad['status'] = $adRows->last()->ad_status ?: '—';
                    $group['ads'][] = $ad;
                }
                $group['ads'] = $this->sortBySpend($group['ads']);
                $campaign['groups'][] = $group;
            }
            $campaign['groups'] = $this->sortBySpend($campaign['groups']);
            $platformBudget = $budgetIndex->get($this->key('google', $accountId, $campaignId), []);
            $tree[] = array_merge($campaign, $this->budgetFields($platformBudget, $leadsQualityBudgets->get($this->key('google', $accountId, $campaignId))));
        }

        return $tree;
    }

    private function metaTree(Customer $customer, Carbon $from, Carbon $to, Collection $budgetIndex, Collection $leadsQualityBudgets): array
    {
        $campaigns = MetaCampaign::query()->with(['account', 'adSets.ads'])
            ->whereHas('account.customers', fn ($query) => $query->where('customers.id', $customer->id))
            ->orderBy('name')->get();
        $insights = MetaAdInsight::query()->whereBetween('date_start', [$from->toDateString(), $to->toDateString()])
            ->whereHas('ad.adSet.campaign.account.customers', fn ($query) => $query->where('customers.id', $customer->id))
            ->get()->groupBy(fn ($row) => $this->key('meta', $this->normalizeAccountId((string) $row->account_id), (string) $row->campaign_id));

        $tree = [];
        foreach ($campaigns as $record) {
            $accountId = $this->normalizeAccountId((string) ($record->account?->meta_account_id ?? ''));
            $campaignId = (string) $record->meta_campaign_id;
            $key = $this->key('meta', $accountId, $campaignId);
            $campaignMetrics = $this->metaMetrics($insights->get($key, collect()));
            $campaign = [
                'platform' => 'meta', 'platform_name' => 'Meta Ads', 'account_id' => $accountId,
                'account_name' => $record->account?->name ?: $accountId,
                'id' => $campaignId, 'name' => $record->name ?: 'Campaña '.$campaignId,
                'status' => $record->status ?: '—', 'group_label' => 'Conjuntos de anuncios',
                'is_active' => $this->isActiveStatus((string) $record->status),
                'is_paused' => $this->isPausedStatus((string) $record->status),
                'is_inactive' => $this->isInactiveStatus((string) $record->status),
                'groups' => [],
            ] + $campaignMetrics;

            foreach ($record->adSets as $adSet) {
                $adSetRows = $insights->get($key, collect())->where('adset_id', (string) $adSet->meta_ad_set_id);
                $group = [
                    'id' => (string) $adSet->meta_ad_set_id,
                    'name' => $adSet->name ?: 'Conjunto '.$adSet->meta_ad_set_id,
                    'status' => $adSet->status ?: '—', 'ads' => [],
                ] + $this->metaMetrics($adSetRows);
                foreach ($adSet->ads as $adRecord) {
                    $adRows = $adSetRows->where('ad_id', (string) $adRecord->meta_ad_id);
                    $group['ads'][] = [
                        'id' => (string) $adRecord->meta_ad_id,
                        'name' => $adRecord->name ?: 'Anuncio '.$adRecord->meta_ad_id,
                        'status' => $adRecord->status ?: '—',
                    ] + $this->metaMetrics($adRows);
                }
                $group['ads'] = $this->sortBySpend($group['ads']);
                $campaign['groups'][] = $group;
            }
            $campaign['groups'] = $this->sortBySpend($campaign['groups']);
            $platformBudget = $budgetIndex->get($this->key('meta', $accountId, $campaignId), []);
            $tree[] = array_merge($campaign, $this->budgetFields($platformBudget, $leadsQualityBudgets->get($key)));
        }

        return $tree;
    }

    private function googleMetrics(Collection $rows): array
    {
        return [
            'spend' => round((float) $rows->sum('cost'), 2),
            'impressions' => (int) $rows->sum('impressions'),
            'clicks' => (int) $rows->sum('clicks'),
            'conversions' => round((float) $rows->sum('conversions'), 2),
            'daily_spend' => $rows->groupBy(fn ($row) => $row->report_date->toDateString())
                ->map(fn ($dayRows) => round((float) $dayRows->sum('cost'), 2))->all(),
        ];
    }

    private function metaMetrics(Collection $rows): array
    {
        return [
            'spend' => round((float) $rows->sum(fn ($row) => (float) $row->spend), 2),
            'impressions' => (int) $rows->sum(fn ($row) => (int) $row->impressions),
            'clicks' => (int) $rows->sum(fn ($row) => (int) $row->clicks),
            'daily_spend' => $rows->groupBy(fn ($row) => $row->date_stop?->toDateString() ?? $row->date_start?->toDateString())
                ->map(fn ($dayRows) => round((float) $dayRows->sum(fn ($row) => (float) $row->spend), 2))->all(),
            'conversions' => round((float) $rows->sum(function ($row) {
                return collect($row->actions ?? [])->filter(function ($action) {
                    $name = strtolower((string) ($action['action_type'] ?? ''));
                    foreach (['conversion', 'lead', 'purchase', 'registration', 'contact', 'conversation', 'messaging', 'whatsapp', 'subscribe', 'add_to_cart', 'initiate_checkout', 'start_trial', 'schedule', 'donate', 'find_location', 'omni_'] as $signal) {
                        if (str_contains($name, $signal)) return true;
                    }
                    return false;
                })->sum(fn ($action) => (float) ($action['value'] ?? 0));
            }), 2),
        ];
    }

    private function budgetFields(array $campaign, ?CampaignDailyBudget $leadsQualityBudget): array
    {
        return [
            'platform_budget' => $campaign['budget'] ?? null,
            'budget_period' => $campaign['budget_period'] ?? null,
            'currency' => $campaign['currency'] ?? '—',
            'leadsquality_budget' => $leadsQualityBudget ? (float) $leadsQualityBudget->amount : null,
            'leadsquality_currency' => $leadsQualityBudget?->currency_code,
        ];
    }

    private function attachEntityBudget(array &$entity, array $campaign, string $type, Collection $budgets): void
    {
        $key = $this->key($campaign['platform'], $campaign['account_id'], $campaign['id']).'|'.$type.'|'.$entity['id'];
        $entity['budget_input_key'] = $type.'_'.md5($campaign['platform'].'|'.$campaign['account_id'].'|'.$campaign['id'].'|'.$entity['id']);
        $budget = $budgets->get($key);
        $entity['leadsquality_budget'] = $budget ? (float) $budget->amount : null;
        $entity['leadsquality_currency'] = $budget?->currency_code ?? $campaign['currency'];
        $entity['daily_spend_observed'] = $entity['daily_spend'] ?? [];
    }

    private function finishEntityBudget(array &$entity, int $scheduledDays, array $elapsedDays): void
    {
        $entity['daily_spend_average'] = $this->averageScheduledSpend($entity['daily_spend'], $elapsedDays);
        $entity['leadsquality_month_plan'] = $entity['leadsquality_budget'] === null
            ? null : round($entity['leadsquality_budget'] * $scheduledDays, 2);
        $entity['leadsquality_remaining'] = $entity['leadsquality_month_plan'] === null
            ? null : round($entity['leadsquality_month_plan'] - (float) $entity['spend'], 2);
        $entity['leadsquality_spend_percent'] = $entity['leadsquality_month_plan'] > 0
            ? round((float) $entity['spend'] / $entity['leadsquality_month_plan'] * 100, 2) : null;
    }

    private function sortBySpend(array $rows): array
    {
        usort($rows, fn (array $a, array $b) => ($b['spend'] ?? 0) <=> ($a['spend'] ?? 0));
        return $rows;
    }

    private function normalizeAccountId(string $id): string
    {
        return preg_replace('/^act_/', '', $id) ?? $id;
    }

    private function isActiveStatus(string $status): bool
    {
        return in_array(strtoupper($status), ['ACTIVE', 'ENABLED'], true);
    }

    private function isPausedStatus(string $status): bool
    {
        return str_contains(strtoupper($status), 'PAUSED');
    }

    private function isInactiveStatus(string $status): bool
    {
        return in_array(strtoupper($status), ['INACTIVE', 'DISABLED', 'ARCHIVED'], true);
    }

    private function addForecast(array &$campaign, Carbon $from, Carbon $to): void
    {
        $monthStart = $from->copy()->startOfMonth();
        $monthEnd = $from->copy()->endOfMonth();
        $activeStart = ! empty($campaign['start_date']) ? Carbon::parse($campaign['start_date'])->max($monthStart) : $monthStart->copy();
        $activeEnd = ! empty($campaign['end_date']) ? Carbon::parse($campaign['end_date'])->min($monthEnd) : $monthEnd->copy();
        $actualThrough = $to->copy()->min(now()->subDay()->startOfDay());
        $weekdays = $campaign['weekdays'];
        $scheduledElapsed = $this->scheduledDays($activeStart, $actualThrough->min($activeEnd), $weekdays);
        $remainingStart = $actualThrough->copy()->addDay()->max(now()->startOfDay())->max($activeStart);
        $remainingScheduled = $this->scheduledDays($remainingStart, $activeEnd, $weekdays);
        $dailySpend = $campaign['daily_spend'] ?? [];
        $campaign['has_daily_metrics'] = $dailySpend !== [];
        $campaign['scheduled_days_elapsed'] = count($scheduledElapsed);
        $campaign['scheduled_days_remaining'] = count($remainingScheduled);
        $campaign['scheduled_days_month'] = count($this->scheduledDays($activeStart, $activeEnd, $weekdays));
        $dailyAverage = $this->averageScheduledSpend($dailySpend, $scheduledElapsed);
        $campaign['daily_spend_average'] = $dailyAverage === null ? null : round($dailyAverage, 2);
        $campaign['leadsquality_month_plan'] = $campaign['leadsquality_budget'] === null
            ? null
            : round((float) $campaign['leadsquality_budget'] * $campaign['scheduled_days_month'], 2);
        if ($dailySpend === []) {
            $isCurrentMonth = $monthStart->isSameMonth(now());
            $campaign['projected_spend'] = $isCurrentMonth && ($campaign['budget_period'] ?? null) === 'Diario' && $campaign['platform_budget'] !== null
                ? round((float) $campaign['platform_budget'] * $campaign['scheduled_days_month'], 2)
                : null;
            $campaign['projection_method'] = $campaign['projected_spend'] === null ? null : 'daily_budget';
        } elseif ($remainingScheduled === []) {
            $campaign['projected_spend'] = (float) $campaign['spend'];
            $campaign['projection_method'] = 'actual';
        } elseif ($dailyAverage !== null) {
            $campaign['projected_spend'] = round((float) $campaign['spend'] + $dailyAverage * count($remainingScheduled), 2);
            $campaign['projection_method'] = 'pace';
        } else {
            $campaign['projected_spend'] = null;
            $campaign['projection_method'] = null;
        }

        $this->addAllocationMetrics($campaign, $campaign['currency'], $campaign['scheduled_days_month'], $scheduledElapsed, $remainingScheduled);
        foreach ($campaign['groups'] as &$group) {
            $this->finishEntityBudget($group, $campaign['scheduled_days_month'], $scheduledElapsed);
            $group['projected_spend'] = null;
            if ($group['daily_spend'] !== []) {
                if ($remainingScheduled === []) {
                    $group['projected_spend'] = $group['spend'];
                } elseif ($group['daily_spend_average'] !== null) {
                    $group['projected_spend'] = round($group['spend'] + $group['daily_spend_average'] * count($remainingScheduled), 2);
                }
            }
            $this->addAllocationMetrics($group, $campaign['currency'], $campaign['scheduled_days_month'], $scheduledElapsed, $remainingScheduled);
            foreach ($group['ads'] as &$ad) {
                $this->finishEntityBudget($ad, $campaign['scheduled_days_month'], $scheduledElapsed);
            }
            unset($ad);
        }
        unset($group);

        $campaign['daily_rows'] = [];
        for ($day = $monthStart->copy(); $day <= $monthEnd; $day->addDay()) {
            $date = $day->toDateString();
            $scheduled = $day->betweenIncluded($activeStart, $activeEnd) && in_array($day->isoWeekday(), $weekdays, true);
            $isPastOrObserved = $day->lte($actualThrough);
            $campaign['daily_rows'][] = [
                'date' => $date,
                'weekday' => $day->isoWeekday(),
                'scheduled' => $scheduled,
                'platform_spend' => $isPastOrObserved ? (array_key_exists($date, $dailySpend) ? (float) $dailySpend[$date] : ($dailySpend === [] ? null : 0.0)) : null,
                'leadsquality_plan' => $scheduled && $campaign['leadsquality_budget'] !== null ? (float) $campaign['leadsquality_budget'] : null,
            ];
        }
    }

    private function averageScheduledSpend(array $dailySpend, array $elapsedDays): ?float
    {
        if ($dailySpend === [] || $elapsedDays === []) {
            return null;
        }

        return array_sum(array_intersect_key($dailySpend, array_flip($elapsedDays))) / count($elapsedDays);
    }

    private function addAllocationMetrics(array &$entity, string $currency, int $plannedDays, array $elapsedDays, array $remainingDays): void
    {
        $amount = $entity['allocated_budget'];
        $matchingCurrency = $entity['allocated_budget_currency'] === $currency;
        $hasActual = $matchingCurrency && $entity['daily_spend'] !== [];
        $entity['planned_daily_budget'] = $amount !== null && $plannedDays > 0 ? round($amount / $plannedDays, 2) : null;
        $entity['allocated_remaining'] = $amount !== null && ($hasActual || ($elapsedDays === [] && $entity['daily_spend'] === []))
            ? round($amount - (float) $entity['spend'], 2) : null;
        $entity['allocated_spend_percent'] = $amount > 0 && $hasActual
            ? round((float) $entity['spend'] / $amount * 100, 2) : null;
        $entity['recommended_daily_budget'] = $entity['allocated_remaining'] !== null && $remainingDays !== []
            ? round(max(0, $entity['allocated_remaining']) / count($remainingDays), 2) : null;
        $entity['projected_percent_of_allocation'] = $amount > 0 && $matchingCurrency && $entity['projected_spend'] !== null
            ? round((float) $entity['projected_spend'] / $amount * 100, 2) : null;
    }

    private function scheduledDays(Carbon $from, Carbon $to, array $weekdays): array
    {
        if ($to->lt($from)) return [];
        $dates = [];
        for ($day = $from->copy()->startOfDay(); $day <= $to->copy()->startOfDay(); $day->addDay()) {
            if (in_array($day->isoWeekday(), $weekdays, true)) $dates[] = $day->toDateString();
        }
        return $dates;
    }

    private function key(string $platform, string $accountId, string $campaignId): string
    {
        return $platform.'|'.$this->normalizeAccountId($accountId).'|'.$campaignId;
    }
}
