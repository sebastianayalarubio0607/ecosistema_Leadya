<?php

namespace App\Http\Services\Reports;

use App\Http\Services\Meta\MetaGraphService;
use App\Models\Customer;
use App\Models\MetaAccessToken;
use App\Support\MetaAdAccountId;

/** Builds a Meta Ads performance snapshot at ad level and rolls it up for the report tables. */
class MetaAdsPerformanceReportService
{
    public function __construct(private readonly MetaGraphService $meta) {}

    public static function reportKeys(array $customerIds, string $from, string $to): array
    {
        $ids = array_values(array_unique(array_map('intval', $customerIds)));
        sort($ids);
        $fingerprint = hash('sha256', json_encode(['v1', $ids, $from, $to], JSON_THROW_ON_ERROR));

        return [
            'result' => 'meta-ads:performance:v1:'.$fingerprint,
            'status' => 'meta-ads:performance:v1:status:'.$fingerprint,
        ];
    }

    public function build(array $customerIds, string $from, string $to): array
    {
        $customers = Customer::query()->with(['metaAdAccounts', 'legacyMetaAdAccounts'])
            ->whereKey($customerIds)->orderBy('name')->get(['id', 'name']);
        $accountRefs = [];
        foreach ($customers as $customer) {
            foreach ($customer->metaAdAccounts->concat($customer->legacyMetaAdAccounts) as $account) {
                $id = MetaAdAccountId::normalize((string) $account->meta_account_id);
                if ($id === '') continue;
                $accountRefs[$id] ??= ['id' => $id, 'name' => $account->name ?: $id, 'customer_ids' => [], 'customers' => []];
                $accountRefs[$id]['customer_ids'][] = (int) $customer->id;
                $accountRefs[$id]['customers'][(int) $customer->id] = $customer->name;
            }
        }
        foreach ($accountRefs as &$account) {
            $account['customer_ids'] = array_values(array_unique($account['customer_ids']));
            $account['customers'] = array_unique($account['customers']);
        }
        unset($account);
        if ($accountRefs === []) throw new \RuntimeException('Los clientes seleccionados no tienen cuentas de Meta Ads asociadas.');

        $token = MetaAccessToken::withoutGlobalScopes()->where('is_active', true)
            ->where(fn ($query) => $query->whereNull('purpose')->orWhere('purpose', MetaAccessToken::PURPOSE_GENERAL))
            ->whereIn('token_type', [MetaAccessToken::TYPE_SYSTEM_ACCESS_TOKEN, MetaAccessToken::TYPE_USER_ACCESS_TOKEN, MetaAccessToken::TYPE_APP_ACCESS_TOKEN])
            ->where(fn ($query) => $query->whereNotNull('long_lived_token')->where('long_lived_token', '<>', '')
                ->orWhere(fn ($inner) => $inner->whereNotNull('short_lived_token')->where('short_lived_token', '<>', '')))
            ->orderByRaw("CASE token_type WHEN 'system_access_token' THEN 1 WHEN 'user_access_token' THEN 2 ELSE 3 END")
            ->latest('id')->first()?->working_token;
        if (!$token) throw new \RuntimeException('No hay un token global activo de Meta para consultar Insights.');

        $report = [
            'accounts' => [], 'campaigns' => [], 'ad_sets' => [], 'ads' => [], 'days' => [], 'campaign_days' => [],
            'conversion_types' => [], 'action_totals' => [], 'conversion_type_days' => [],
            'customer_totals' => [], 'warnings' => [], 'from' => $from, 'to' => $to,
        ];
        $entityMaps = ['campaigns' => [], 'ad_sets' => [], 'ads' => []];

        foreach ($accountRefs as $account) {
            try {
                $accountPath = MetaAdAccountId::act($account['id']);
                $metaAccount = $this->meta->get($accountPath, ['fields' => 'name,currency', 'access_token' => $token]);
                $currency = (string) ($metaAccount['currency'] ?? 'N/D');
                $fields = implode(',', [
                    'date_start', 'account_id', 'account_name', 'campaign_id', 'campaign_name',
                    'adset_id', 'adset_name', 'ad_id', 'ad_name', 'objective', 'optimization_goal',
                    'buying_type', 'attribution_setting', 'impressions', 'spend', 'clicks',
                    'inline_link_clicks', 'ctr', 'actions',
                ]);
                $rows = $this->meta->paginatedGet($accountPath.'/insights', [
                    'fields' => $fields, 'level' => 'ad', 'time_range' => ['since' => $from, 'until' => $to],
                    'time_increment' => 1, 'limit' => 500, 'access_token' => $token,
                ]);
                $accountTotals = ['spend' => 0.0, 'conversions' => 0.0, 'clicks' => 0, 'impressions' => 0];
                foreach ($rows as $row) {
                    $date = (string) ($row['date_start'] ?? '');
                    if ($date === '') continue;
                    $campaignId = (string) ($row['campaign_id'] ?? 'unknown');
                    $campaignFilterId = $account['id'].':'.$campaignId;
                    $actions = [];
                    foreach (($row['actions'] ?? []) as $action) {
                        $name = trim((string) ($action['action_type'] ?? ''));
                        if ($name === '' || !$this->isConversionAction($name)) continue;
                        $actions[$name] = ($actions[$name] ?? 0) + (float) ($action['value'] ?? 0);
                    }
                    $spend = (float) ($row['spend'] ?? 0);
                    $impressions = (int) ($row['impressions'] ?? 0);
                    $clicks = (int) ($row['clicks'] ?? 0);
                    $conversions = array_sum($actions);
                    $report['days'][$currency][$date] ??= ['date' => $date, 'spend' => 0.0, 'conversions' => 0.0, 'clicks' => 0, 'impressions' => 0];
                    $report['days'][$currency][$date]['spend'] += $spend;
                    $report['days'][$currency][$date]['conversions'] += $conversions;
                    $report['days'][$currency][$date]['clicks'] += $clicks;
                    $report['days'][$currency][$date]['impressions'] += $impressions;
                    $report['campaign_days'][$currency][$campaignFilterId][$date] ??= ['date' => $date, 'spend' => 0.0, 'conversions' => 0.0, 'clicks' => 0, 'impressions' => 0];
                    $report['campaign_days'][$currency][$campaignFilterId][$date]['spend'] += $spend;
                    $report['campaign_days'][$currency][$campaignFilterId][$date]['conversions'] += $conversions;
                    $report['campaign_days'][$currency][$campaignFilterId][$date]['clicks'] += $clicks;
                    $report['campaign_days'][$currency][$campaignFilterId][$date]['impressions'] += $impressions;
                    $accountTotals['spend'] += $spend;
                    $accountTotals['conversions'] += $conversions;
                    $accountTotals['clicks'] += $clicks;
                    $accountTotals['impressions'] += $impressions;
                    foreach ($actions as $actionName => $value) {
                        $report['conversion_types'][$currency][$actionName] = ($report['conversion_types'][$currency][$actionName] ?? 0) + $value;
                        $report['action_totals'][$currency][$campaignFilterId][$actionName] = ($report['action_totals'][$currency][$campaignFilterId][$actionName] ?? 0) + $value;
                        $report['conversion_type_days'][$currency][$campaignFilterId][$actionName][$date] = ($report['conversion_type_days'][$currency][$campaignFilterId][$actionName][$date] ?? 0) + $value;
                    }
                    $common = [
                        'currency' => $currency, 'campaign' => $row['campaign_name'] ?? '(sin campaña)',
                        'campaign_filter_id' => $campaignFilterId, 'spend' => $spend, 'conversions' => $conversions,
                        'clicks' => $clicks, 'impressions' => $impressions, 'action_totals' => $actions,
                    ];
                    $this->addEntity($entityMaps['campaigns'], $campaignFilterId, array_merge($common, [
                        'filter_id' => $campaignFilterId, 'name' => $common['campaign'], 'account_id' => $account['id'],
                        'customer_ids' => $account['customer_ids'], 'customer_names' => $account['customers'],
                    ]));
                    $adSetId = (string) ($row['adset_id'] ?? 'unknown');
                    $this->addEntity($entityMaps['ad_sets'], $campaignFilterId.':'.$adSetId, array_merge($common, [
                        'filter_id' => $campaignFilterId.':'.$adSetId, 'name' => $row['adset_name'] ?? '(sin conjunto)',
                    ]));
                    $adId = (string) ($row['ad_id'] ?? 'unknown');
                    $this->addEntity($entityMaps['ads'], $campaignFilterId.':'.$adId, array_merge($common, [
                        'filter_id' => $campaignFilterId.':'.$adId, 'name' => $row['ad_name'] ?? '(sin anuncio)',
                    ]));
                }
                $report['accounts'][] = array_merge($account, ['currency' => $currency], $accountTotals);
            } catch (\Throwable $exception) {
                report($exception);
                $report['warnings'][] = 'No se pudo consultar la cuenta Meta '.substr($account['id'], 0, 4).'…'.substr($account['id'], -3).'. Verifica el token y los permisos de Insights.';
            }
        }
        if ($report['accounts'] === []) throw new \RuntimeException($report['warnings'][0] ?? 'No se pudieron consultar las cuentas de Meta seleccionadas.');

        foreach ($entityMaps as $type => $entities) {
            $items = array_values(array_map(fn ($row) => $this->finalizeEntity($row), $entities));
            usort($items, fn ($a, $b) => $b['conversions'] <=> $a['conversions']);
            $report[$type] = $items;
        }
        foreach ($report['days'] as &$daysByCurrency) {
            ksort($daysByCurrency);
            $daysByCurrency = array_values($daysByCurrency);
        }
        unset($daysByCurrency);
        foreach ($report['conversion_type_days'] as &$campaigns) {
            foreach ($campaigns as &$actionsByDay) {
                foreach ($actionsByDay as &$daysByAction) ksort($daysByAction);
                unset($daysByAction);
            }
            unset($actionsByDay);
        }
        unset($campaigns);
        $report['conversion_types'] = $this->distribution($report['conversion_types']);
        $report['currencies'] = collect($report['accounts'])->pluck('currency')->unique()->values()->all();
        $report['totals'] = $this->totals($report['accounts']);
        $report['customer_totals'] = $this->customerTotals($report['accounts'], $customers);
        $report['generated_at'] = now()->toDateTimeString();

        return $report;
    }

    private function addEntity(array &$entities, string $key, array $row): void
    {
        $entities[$key] ??= array_merge($row, ['spend' => 0.0, 'conversions' => 0.0, 'clicks' => 0, 'impressions' => 0, 'action_totals' => []]);
        $entities[$key]['spend'] += (float) $row['spend'];
        $entities[$key]['conversions'] += (float) $row['conversions'];
        $entities[$key]['clicks'] += (int) $row['clicks'];
        $entities[$key]['impressions'] += (int) $row['impressions'];
        foreach ($row['action_totals'] as $name => $value) $entities[$key]['action_totals'][$name] = ($entities[$key]['action_totals'][$name] ?? 0) + (float) $value;
    }

    private function finalizeEntity(array $row): array
    {
        $row['cost_per_conversion'] = $row['conversions'] > 0 ? $row['spend'] / $row['conversions'] : 0.0;
        $row['cpc'] = $row['clicks'] > 0 ? $row['spend'] / $row['clicks'] : 0.0;
        $row['cpm'] = $row['impressions'] > 0 ? $row['spend'] / $row['impressions'] * 1000 : 0.0;
        $row['ctr'] = $row['impressions'] > 0 ? $row['clicks'] / $row['impressions'] * 100 : 0.0;
        return $row;
    }

    private function totals(array $accounts): array
    {
        $groups = collect($accounts)->groupBy('currency');
        $byCurrency = [];
        foreach ($groups as $currency => $rows) {
            $spend = (float) $rows->sum('spend');
            $conversions = (float) $rows->sum('conversions');
            $clicks = (int) $rows->sum('clicks');
            $impressions = (int) $rows->sum('impressions');
            $byCurrency[$currency] = ['spend' => $spend, 'conversions' => $conversions, 'clicks' => $clicks, 'impressions' => $impressions,
                'cost_per_conversion' => $conversions > 0 ? $spend / $conversions : 0.0,
                'cpc' => $clicks > 0 ? $spend / $clicks : 0.0, 'cpm' => $impressions > 0 ? $spend / $impressions * 1000 : 0.0,
                'ctr' => $impressions > 0 ? $clicks / $impressions * 100 : 0.0];
        }
        return ['by_currency' => $byCurrency, 'conversions' => array_sum(array_column($byCurrency, 'conversions')),
            'spend_by_currency' => array_column($byCurrency, 'spend'), 'conversions_by_currency' => array_column($byCurrency, 'conversions')];
    }

    private function customerTotals(array $accounts, $customers): array
    {
        $out = [];
        foreach ($accounts as $account) foreach ($account['customer_ids'] as $customerId) {
            $customer = $customers->firstWhere('id', $customerId);
            $key = $customerId.'|'.$account['currency'];
            $out[$key] ??= ['customer_id' => $customerId, 'customer' => $customer?->name ?? 'Cliente', 'currency' => $account['currency'],
                'spend' => 0.0, 'conversions' => 0.0, 'accounts' => 0, 'shared_accounts' => 0];
            $out[$key]['spend'] += (float) $account['spend'];
            $out[$key]['conversions'] += (float) $account['conversions'];
            $out[$key]['accounts']++;
            if (count($account['customer_ids']) > 1) $out[$key]['shared_accounts']++;
        }
        return array_values($out);
    }

    private function distribution(array $grouped): array
    {
        $out = [];
        foreach ($grouped as $currency => $items) {
            $sum = array_sum($items);
            foreach ($items as $name => $value) $out[] = ['name' => $name, 'currency' => $currency, 'value' => $value,
                'percent' => $sum > 0 ? round($value / $sum * 100, 1) : 0];
        }
        usort($out, fn ($a, $b) => $b['value'] <=> $a['value']);
        return $out;
    }

    private function isConversionAction(string $name): bool
    {
        $normalized = strtolower($name);
        foreach (['conversion', 'lead', 'purchase', 'registration', 'contact', 'conversation', 'messaging', 'whatsapp', 'subscribe', 'add_to_cart', 'initiate_checkout', 'start_trial', 'schedule', 'donate', 'find_location', 'omni_'] as $signal) {
            if (str_contains($normalized, $signal)) return true;
        }
        return false;
    }
}
