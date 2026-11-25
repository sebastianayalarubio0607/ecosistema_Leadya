<?php

namespace App\Http\Services\Reports;

use App\Models\Customer;
use App\Services\Advertising\AdvertisingAccount;
use App\Services\Advertising\AdvertisingAccounts;
use App\Services\Advertising\AdvertisingApiException;
use App\Services\Advertising\AdvertisingTransport;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class PlatformBudgetConfiguration
{
    public function __construct(
        private AdvertisingAccounts $accounts,
        private AdvertisingTransport $transport,
    ) {}

    public function forRows(Customer $customer, string $platform, Collection $rows): array
    {
        $rowsByAccount = $rows->groupBy('account_id');
        $settings = [];
        foreach ($this->accounts->accounts($customer) as $account) {
            if ($account->platform !== $platform || ! $rowsByAccount->has($account->id)) {
                continue;
            }

            $accountRows = $rowsByAccount->get($account->id);
            $campaigns = $this->ids($accountRows, 'campaign_id');
            $settings[$account->id] = $platform === 'google'
                ? [
                    'campaigns' => $this->googleCampaigns($account, $campaigns),
                    'objectives' => $this->googleObjectives($account, $campaigns),
                ]
                : $this->metaSettings($account, $campaigns);
        }

        return $settings;
    }

    public function spendForRows(Customer $customer, string $platform, string $type, string $from, string $to, Collection $rows): array
    {
        if ($from > $to || $rows->isEmpty()) {
            return [];
        }

        $rowsByAccount = $rows->groupBy('account_id');
        $reported = [];
        foreach ($this->accounts->accounts($customer) as $account) {
            if ($account->platform !== $platform || ! $rowsByAccount->has($account->id)) {
                continue;
            }

            $ids = $this->ids($rowsByAccount->get($account->id), 'id');
            if ($ids === []) {
                continue;
            }

            $reported[$account->id] = $this->cached($account, "spend:{$type}:{$from}:{$to}", $ids, fn () => $platform === 'google'
                ? $this->googleSpend($account, $type, $from, $to, $ids)
                : $this->metaSpend($account, $type, $from, $to, $ids));
        }

        return $reported;
    }

    private function googleSpend(AdvertisingAccount $account, string $type, string $from, string $to, array $ids): array
    {
        [$resource, $idField, $idPath] = match ($type) {
            'campaigns' => ['campaign', 'campaign.id', 'campaign.id'],
            'groups' => ['ad_group', 'ad_group.id', 'adGroup.id'],
            'ads' => ['ad_group_ad', 'ad_group_ad.ad.id', 'adGroupAd.ad.id'],
        };

        $query = "SELECT {$idField}, customer.currency_code, metrics.cost_micros FROM {$resource}"
            ." WHERE segments.date BETWEEN '{$from}' AND '{$to}' AND {$idField} IN (".implode(', ', $ids).')';
        $response = $this->transport->google($account, 'googleAds:search', ['query' => $query])['data'];
        if (! empty($response['nextPageToken'])) {
            return [];
        }

        $rows = collect($response['results'] ?? []);
        $currency = $rows->pluck('customer.currencyCode')->filter()->first();
        $result = array_fill_keys($ids, ['amount' => 0.0, 'currency' => $currency]);
        foreach ($rows as $row) {
            $id = data_get($row, $idPath);
            if (isset($result[$id])) {
                $result[$id]['amount'] += (float) data_get($row, 'metrics.costMicros', 0) / 1_000_000;
            }
        }

        return $result;
    }

    private function metaSpend(AdvertisingAccount $account, string $type, string $from, string $to, array $ids): array
    {
        [$level, $idField] = match ($type) {
            'campaigns' => ['campaign', 'campaign_id'],
            'groups' => ['adset', 'adset_id'],
            'ads' => ['ad', 'ad_id'],
        };
        $params = [
            'level' => $level,
            'fields' => "{$idField},spend,account_currency",
            'time_range' => json_encode(['since' => $from, 'until' => $to]),
            'filtering' => json_encode([['field' => $level.'.id', 'operator' => 'IN', 'value' => $ids]]),
            'limit' => 100,
        ];
        $path = 'act_'.$account->id.'/insights';
        $response = $this->transport->meta($account, 'GET', $path, $params)['data'];
        if (! isset($response['data']) || ! empty(data_get($response, 'paging.next'))) {
            return [];
        }

        $rows = collect($response['data']);
        $currency = $rows->pluck('account_currency')->filter()->first();
        $result = array_fill_keys($ids, ['amount' => 0.0, 'currency' => $currency]);
        foreach ($rows as $row) {
            $id = $row[$idField] ?? null;
            if (isset($result[$id])) {
                $result[$id]['amount'] += (float) ($row['spend'] ?? 0);
            }
        }

        return $result;
    }

    private function ids(Collection $rows, string $column): array
    {
        return $rows->pluck($column)->map(fn ($id) => (string) $id)
            ->filter(fn (string $id) => ctype_digit($id))->unique()->sort()->values()->all();
    }

    private function googleCampaigns(AdvertisingAccount $account, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return $this->cached($account, 'campaigns', $ids, function () use ($account, $ids): array {
            $fields = 'campaign.id, campaign.bidding_strategy_type, campaign.start_date_time, campaign.end_date_time, campaign_budget.amount_micros, campaign_budget.period, customer.currency_code';
            $query = "SELECT {$fields} FROM campaign WHERE campaign.id IN (".implode(', ', $ids).')';
            $response = $this->transport->google($account, 'googleAds:search', ['query' => $query])['data'];

            return collect($response['results'] ?? [])->keyBy('campaign.id')->all();
        });
    }

    private function googleObjectives(AdvertisingAccount $account, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return $this->cached($account, 'objectives', $ids, function () use ($account, $ids): array {
            $query = 'SELECT campaign.id, campaign_conversion_goal.category FROM campaign_conversion_goal'
                .' WHERE campaign_conversion_goal.biddable = TRUE AND campaign.id IN ('.implode(', ', $ids).')';
            $response = $this->transport->google($account, 'googleAds:search', ['query' => $query])['data'];

            return collect($response['results'] ?? [])->groupBy('campaign.id')
                ->map(fn (Collection $goals) => $goals->pluck('campaignConversionGoal.category')
                    ->filter(fn ($category) => $category && ! in_array($category, ['UNKNOWN', 'UNSPECIFIED'], true))
                    ->unique()->sort()->implode(', '))
                ->all();
        });
    }

    private function metaSettings(AdvertisingAccount $account, array $campaignIds): array
    {
        $currency = $this->cached($account, 'currency', [], fn () => $this->transport->meta(
            $account, 'GET', 'act_'.$account->id, ['fields' => 'currency']
        )['data'])['currency'] ?? null;
        $campaigns = $this->metaCatalog($account, 'campaigns', 'id,objective,start_time,stop_time,daily_budget,lifetime_budget');
        $groups = collect($this->metaCatalog($account, 'adsets', 'id,campaign_id,status,effective_status,optimization_goal,start_time,end_time,daily_budget,lifetime_budget'))
            ->filter(fn (array $row) => in_array((string) ($row['campaign_id'] ?? ''), $campaignIds, true));

        return [
            'currency' => $currency,
            'campaigns' => array_intersect_key($campaigns, array_flip($campaignIds)),
            'groups' => $groups->all(),
            'groups_by_campaign' => $groups->groupBy('campaign_id')->all(),
        ];
    }

    private function metaCatalog(AdvertisingAccount $account, string $edge, string $fields): array
    {
        return $this->cached($account, 'catalog:'.$edge, [], function () use ($account, $edge, $fields): array {
            $path = 'act_'.$account->id.'/'.$edge;
            $params = ['fields' => $fields, 'limit' => 100];
            $rows = [];
            while (true) {
                $response = $this->transport->meta($account, 'GET', $path, $params)['data'];
                foreach ($response['data'] ?? [] as $row) {
                    if (! empty($row['id'])) {
                        $rows[(string) $row['id']] = $row;
                    }
                }

                if (empty(data_get($response, 'paging.next'))) {
                    return $rows;
                }
                $after = data_get($response, 'paging.cursors.after');
                if (! $after || $after === ($params['after'] ?? null)) {
                    return [];
                }
                $params['after'] = $after;
            }
        });
    }

    private function cached(AdvertisingAccount $account, string $kind, array $ids, callable $load): array
    {
        $key = 'budget-platform-settings:'.hash('sha256', implode('|', [
            $account->customer->id, $account->platform, $account->id, $kind, ...$ids,
        ]));

        return Cache::remember($key, now()->addMinutes(5), function () use ($load): array {
            try {
                return $load();
            } catch (AdvertisingApiException) {
                return [];
            }
        });
    }
}
