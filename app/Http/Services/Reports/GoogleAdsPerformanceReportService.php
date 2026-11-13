<?php

namespace App\Http\Services\Reports;

use App\Http\Services\GoogleAds\GoogleAdsApiClient;
use App\Http\Services\GoogleAds\GoogleAdsAuthService;
use App\Models\Customer;
use App\Models\GoogleAdsCredential;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/** Builds a Google Ads report only from the account IDs explicitly assigned to selected customers. */
class GoogleAdsPerformanceReportService
{
    public function __construct(private GoogleAdsApiClient $google, private GoogleAdsAuthService $auth) {}

    public static function reportKeys(array $customerIds, string $from, string $to): array
    {
        $ids = array_values(array_unique(array_map('intval', $customerIds)));
        sort($ids);
        $fingerprint = hash('sha256', json_encode([$ids, $from, $to], JSON_THROW_ON_ERROR));
        // Bump the cache namespace when the report payload gains or changes
        // daily conversion-action series so older snapshots cannot keep the
        // chart on its aggregate-only fallback.
        return ['result' => 'google-ads:performance:v10:'.$fingerprint, 'status' => 'google-ads:performance:v10:status:'.$fingerprint];
    }

    public function build(array $customerIds, string $from, string $to): array
    {
        $customers = Customer::query()->whereKey($customerIds)->orderBy('name')->get(['id', 'name', 'id_Gads']);
        $accounts = [];
        foreach ($customers as $customer) {
            $id = $this->google->normalizeCustomerId($customer->id_Gads);
            if ($id === '') continue;
            $accounts[$id]['id'] = $id;
            $accounts[$id]['customer_ids'][] = (int) $customer->id;
            $accounts[$id]['customer_names'][] = $customer->name;
        }
        if ($accounts === []) throw new \RuntimeException('Los clientes elegidos no tienen cuentas de Google Ads asociadas.');

        $credential = GoogleAdsCredential::withoutGlobalScopes()->where('is_active', true)->latest('id')->first();
        if (!$credential) throw new \RuntimeException('No existe una credencial activa de Google Ads.');
        $credential = $this->auth->ensureValidAccessToken($credential);
        if (!$credential?->access_token) throw new \RuntimeException($this->auth->lastRefreshError() ?: 'No se pudo renovar el token de Google Ads.');
        $managerId = $this->google->normalizeCustomerId((string) $credential->mcc_id);

        $previousDays = Carbon::parse($from)->diffInDays(Carbon::parse($to)) + 1;
        $previousTo = Carbon::parse($from)->subDay()->toDateString();
        $previousFrom = Carbon::parse($previousTo)->subDays($previousDays - 1)->toDateString();
        $all = ['accounts' => [], 'campaigns' => [], 'keywords' => [], 'days' => [], 'campaign_days' => [], 'conversion_type_days' => [], 'conversion_type_campaign_totals' => [], 'conversion_type_keyword_totals' => [], 'conversion_type_location_totals' => [], 'keyword_conversion_breakdown_unavailable_accounts' => [], 'location_conversion_breakdown_unavailable_accounts' => [], 'locations' => [], 'conversion_types' => [], 'warnings' => []];

        foreach ($accounts as $id => $account) {
            if ($managerId !== '' && $id === $managerId) {
                $all['warnings'][] = 'Se omitió un MCC asociado directamente al cliente; asigna el ID de la cuenta publicitaria hija.';
                continue;
            }
            try {
                // One date-segmented campaign query feeds both the campaign table and daily charts.
                $dailyRows = $this->query($credential, $id, "SELECT customer.currency_code, campaign.id, campaign.name, segments.date, metrics.conversions, metrics.cost_micros, metrics.impressions, metrics.clicks FROM campaign WHERE segments.date BETWEEN '{$from}' AND '{$to}' AND campaign.status != 'REMOVED'");
                $keywordRows = $this->query($credential, $id, "SELECT customer.currency_code, campaign.id, campaign.name, ad_group.id, ad_group_criterion.criterion_id, ad_group_criterion.keyword.text, metrics.conversions, metrics.cost_micros, metrics.cost_per_conversion, metrics.impressions, metrics.clicks, metrics.ctr FROM keyword_view WHERE segments.date BETWEEN '{$from}' AND '{$to}' AND ad_group_criterion.status != 'REMOVED'");
                try {
                    $locationRows = $this->query($credential, $id, "SELECT customer.currency_code, campaign.id, segments.geo_target_city, segments.conversion_action_name, metrics.conversions FROM user_location_view WHERE segments.date BETWEEN '{$from}' AND '{$to}'");
                } catch (\Throwable $exception) {
                    // Some Ads API versions/accounts don't allow this segment pair.
                    // Keep the existing location report working in that case.
                    $locationRows = $this->query($credential, $id, "SELECT customer.currency_code, segments.geo_target_city, metrics.conversions FROM user_location_view WHERE segments.date BETWEEN '{$from}' AND '{$to}'");
                    $all['location_conversion_breakdown_unavailable_accounts'][] = $id;
                    Log::info('Google Ads location details are not segmented by campaign/action for this account.', ['account_id' => $id, 'error' => $exception->getMessage()]);
                }
                try {
                    $keywordConversionRows = $this->query($credential, $id, "SELECT customer.currency_code, campaign.id, ad_group.id, ad_group_criterion.criterion_id, ad_group_criterion.keyword.text, segments.conversion_action_name, metrics.conversions FROM keyword_view WHERE segments.date BETWEEN '{$from}' AND '{$to}' AND ad_group_criterion.status != 'REMOVED'");
                } catch (\Throwable $exception) {
                    $keywordConversionRows = [];
                    $all['keyword_conversion_breakdown_unavailable_accounts'][] = $id;
                    Log::info('Google Ads keyword conversion actions are unavailable for this account.', ['account_id' => $id, 'error' => $exception->getMessage()]);
                }
                $conversionRows = $this->query($credential, $id, "SELECT customer.currency_code, campaign.id, segments.date, segments.conversion_action_name, metrics.conversions FROM campaign WHERE segments.date BETWEEN '{$from}' AND '{$to}' AND campaign.status != 'REMOVED'");
                $previousRows = $this->query($credential, $id, "SELECT customer.currency_code, metrics.conversions, metrics.cost_micros, metrics.clicks, metrics.impressions FROM campaign WHERE segments.date BETWEEN '{$previousFrom}' AND '{$previousTo}' AND campaign.status != 'REMOVED'");

                $currency = (string) data_get($dailyRows[0] ?? [], 'customer.currencyCode', 'N/D');
                $campaigns = [];
                foreach ($dailyRows as $row) {
                    $day = (string) data_get($row, 'segments.date', '');
                    if ($day === '') continue;
                    $metrics = $row['metrics'] ?? [];
                    $campaign = $row['campaign'] ?? [];
                    $campaignId = (string) ($campaign['id'] ?? 'unknown');
                    $campaignFilterId = $id.':'.$campaignId;
                    $campaigns[$campaignId] ??= ['name' => $campaign['name'] ?? '(sin nombre)', 'currency' => $currency,
                        'filter_id' => $campaignFilterId,
                        'account_id' => $id, 'customer_ids' => array_values(array_unique(array_map('intval', $account['customer_ids']))),
                        'conversions' => 0.0, 'cost' => 0.0, 'impressions' => 0, 'clicks' => 0];
                    $campaigns[$campaignId]['conversions'] += (float) ($metrics['conversions'] ?? 0);
                    $campaigns[$campaignId]['cost'] += (float) ($metrics['costMicros'] ?? 0) / 1_000_000;
                    $campaigns[$campaignId]['impressions'] += (int) ($metrics['impressions'] ?? 0);
                    $campaigns[$campaignId]['clicks'] += (int) ($metrics['clicks'] ?? 0);
                    $all['days'][$currency][$day] ??= ['date' => $day, 'conversions' => 0.0, 'cost' => 0.0];
                    $all['days'][$currency][$day]['conversions'] += (float) ($metrics['conversions'] ?? 0);
                    $all['days'][$currency][$day]['cost'] += (float) ($metrics['costMicros'] ?? 0) / 1_000_000;
                    $all['campaign_days'][$currency][$campaignFilterId][$day] ??= ['date' => $day, 'conversions' => 0.0, 'cost' => 0.0];
                    $all['campaign_days'][$currency][$campaignFilterId][$day]['conversions'] += (float) ($metrics['conversions'] ?? 0);
                    $all['campaign_days'][$currency][$campaignFilterId][$day]['cost'] += (float) ($metrics['costMicros'] ?? 0) / 1_000_000;
                }
                foreach ($campaigns as &$campaign) {
                    $campaign['cost_per_conversion'] = $campaign['conversions'] > 0 ? $campaign['cost'] / $campaign['conversions'] : 0.0;
                    $campaign['ctr'] = $this->rate($campaign['clicks'], $campaign['impressions']);
                }
                unset($campaign);
                array_push($all['campaigns'], ...array_values($campaigns));
                foreach ($keywordRows as $row) {
                    $metrics = $row['metrics'] ?? [];
                    $keywordIdentity = implode('|', [(string) data_get($row, 'adGroup.id', ''), (string) data_get($row, 'adGroupCriterion.criterionId', ''), (string) data_get($row, 'adGroupCriterion.keyword.text', '(sin palabra clave)')]);
                    $all['keywords'][] = ['campaign' => data_get($row, 'campaign.name', '(sin campaña)'),
                        'campaign_filter_id' => $id.':'.data_get($row, 'campaign.id', 'unknown'),
                        'keyword_identity' => $keywordIdentity,
                        'keyword' => data_get($row, 'adGroupCriterion.keyword.text', '(sin palabra clave)'), 'currency' => $currency,
                        'conversions' => (float) ($metrics['conversions'] ?? 0), 'cost' => (float) ($metrics['costMicros'] ?? 0) / 1_000_000,
                        'cost_per_conversion' => (float) ($metrics['costPerConversion'] ?? 0) / 1_000_000,
                        'impressions' => (int) ($metrics['impressions'] ?? 0), 'clicks' => (int) ($metrics['clicks'] ?? 0),
                        'ctr' => (float) ($metrics['ctr'] ?? 0) * 100];
                }
                foreach ($keywordConversionRows as $row) {
                    $campaignFilterId = $id.':'.data_get($row, 'campaign.id', 'unknown');
                    $keywordIdentity = implode('|', [(string) data_get($row, 'adGroup.id', ''), (string) data_get($row, 'adGroupCriterion.criterionId', ''), (string) data_get($row, 'adGroupCriterion.keyword.text', '(sin palabra clave)')]);
                    $type = (string) data_get($row, 'segments.conversionActionName', '(sin tipo)');
                    $all['conversion_type_keyword_totals'][$currency][$campaignFilterId][$keywordIdentity][$type] = ($all['conversion_type_keyword_totals'][$currency][$campaignFilterId][$keywordIdentity][$type] ?? 0) + (float) data_get($row, 'metrics.conversions', 0);
                }
                foreach ($locationRows as $row) {
                    $resource = (string) data_get($row, 'segments.geoTargetCity', '');
                    $label = $resource !== '' ? $resource : 'Sin ubicación';
                    $conversions = (float) data_get($row, 'metrics.conversions', 0);
                    $all['locations'][$currency][$label] = ($all['locations'][$currency][$label] ?? 0) + $conversions;
                    $actionName = (string) data_get($row, 'segments.conversionActionName', '');
                    $campaignId = (string) data_get($row, 'campaign.id', '');
                    if ($actionName !== '' && $campaignId !== '') {
                        $all['conversion_type_location_totals'][$currency][$id.':'.$campaignId][$actionName][$label] = ($all['conversion_type_location_totals'][$currency][$id.':'.$campaignId][$actionName][$label] ?? 0) + $conversions;
                    }
                }
                foreach ($conversionRows as $row) {
                    $label = (string) data_get($row, 'segments.conversionActionName', '(sin tipo)');
                    $day = (string) data_get($row, 'segments.date', '');
                    $campaignFilterId = $id.':'.data_get($row, 'campaign.id', 'unknown');
                    $conversions = (float) data_get($row, 'metrics.conversions', 0);
                    $all['conversion_types'][$currency][$label] = ($all['conversion_types'][$currency][$label] ?? 0) + $conversions;
                    $all['conversion_type_campaign_totals'][$currency][$campaignFilterId][$label] = ($all['conversion_type_campaign_totals'][$currency][$campaignFilterId][$label] ?? 0) + $conversions;
                    if ($day !== '') {
                        $all['conversion_type_days'][$currency][$campaignFilterId][$label][$day] = ($all['conversion_type_days'][$currency][$campaignFilterId][$label][$day] ?? 0) + $conversions;
                    }
                }
                $currentConversions = array_sum(array_column($campaigns, 'conversions'));
                $currentCost = array_sum(array_column($campaigns, 'cost'));
                $currentClicks = array_sum(array_column($campaigns, 'clicks'));
                $currentImpressions = array_sum(array_column($campaigns, 'impressions'));
                $previousConversions = array_sum(array_map(fn ($r) => (float) data_get($r, 'metrics.conversions', 0), $previousRows));
                $previousCost = array_sum(array_map(fn ($r) => (float) data_get($r, 'metrics.costMicros', 0) / 1_000_000, $previousRows));
                $previousClicks = array_sum(array_map(fn ($r) => (int) data_get($r, 'metrics.clicks', 0), $previousRows));
                $previousImpressions = array_sum(array_map(fn ($r) => (int) data_get($r, 'metrics.impressions', 0), $previousRows));
                $all['accounts'][] = ['id' => $id, 'customers' => array_values(array_unique($account['customer_names'])), 'currency' => $currency,
                    'selected_customer_ids' => array_values(array_unique($account['customer_ids'])),
                    'conversions' => $currentConversions, 'cost' => $currentCost,
                    'clicks' => $currentClicks, 'impressions' => $currentImpressions,
                    'ctr' => $this->rate(array_sum(array_column($campaigns, 'clicks')), array_sum(array_column($campaigns, 'impressions'))),
                    'previous_conversions' => $previousConversions, 'previous_cost' => $previousCost,
                    'previous_clicks' => $previousClicks, 'previous_impressions' => $previousImpressions];
            } catch (\Throwable $exception) {
                Log::warning('Google Ads performance report skipped an unavailable account.', ['account_id' => $id, 'customers' => $account['customer_names'], 'error' => $exception->getMessage()]);
                $all['warnings'][] = 'No se pudo consultar la cuenta '.substr($id, 0, 3).'…'.substr($id, -3).'. Revisa sus accesos o permisos.';
            }
        }
        if ($all['accounts'] === []) throw new \RuntimeException($all['warnings'][0] ?? 'No se pudieron consultar las cuentas de Google Ads seleccionadas.');

        // Translate geo resource IDs to readable names once per report and cache this stable metadata.
        $geoResources = collect($all['locations'])->flatMap(fn ($items) => array_keys($items))
            ->filter(fn ($value) => str_starts_with((string) $value, 'geoTargetConstants/'))->unique()->values();
        $geoNames = [];
        if ($geoResources->isNotEmpty()) {
            try {
                $geoIds = $geoResources->map(fn ($resource) => (int) substr((string) $resource, strrpos((string) $resource, '/') + 1))->filter()->all();
                $geoNames = Cache::remember('google-ads:geo-names:'.hash('sha256', implode(',', $geoIds)), now()->addDays(7), function () use ($credential, $all, $geoIds): array {
                    $query = 'SELECT geo_target_constant.id, geo_target_constant.name FROM geo_target_constant WHERE geo_target_constant.id IN ('.implode(',', $geoIds).')';
                    return collect($this->query($credential, (string) $all['accounts'][0]['id'], $query))->mapWithKeys(fn ($row) => [
                        'geoTargetConstants/'.data_get($row, 'geoTargetConstant.id') => data_get($row, 'geoTargetConstant.name'),
                    ])->all();
                });
                foreach ($all['locations'] as &$values) {
                    foreach ($values as $resource => $value) {
                        if (isset($geoNames[$resource])) { $values[$geoNames[$resource]] = ($values[$geoNames[$resource]] ?? 0) + $value; unset($values[$resource]); }
                    }
                }
                unset($values);
            } catch (\Throwable $exception) {
                Log::info('Google Ads geo names could not be resolved; retaining readable city IDs.', ['error' => $exception->getMessage()]);
                foreach ($all['locations'] as &$values) {
                    foreach ($values as $resource => $value) {
                        if (str_starts_with((string) $resource, 'geoTargetConstants/')) { $name = 'Ciudad '.substr((string) $resource, strrpos((string) $resource, '/') + 1); $values[$name] = $value; unset($values[$resource]); }
                    }
                }
                unset($values);
            }
        }
        foreach ($all['conversion_type_location_totals'] as &$campaignsByCurrency) {
            foreach ($campaignsByCurrency as &$actionsByCampaign) {
                foreach ($actionsByCampaign as &$citiesByType) {
                    foreach ($citiesByType as $resource => $value) {
                        if (!str_starts_with((string) $resource, 'geoTargetConstants/')) continue;
                        $name = $geoNames[$resource] ?? ('Ciudad '.substr((string) $resource, strrpos((string) $resource, '/') + 1));
                        $citiesByType[$name] = ($citiesByType[$name] ?? 0) + $value;
                        unset($citiesByType[$resource]);
                    }
                }
                unset($citiesByType);
            }
            unset($actionsByCampaign);
        }
        unset($campaignsByCurrency);

        usort($all['campaigns'], fn ($a, $b) => $b['conversions'] <=> $a['conversions']);
        usort($all['keywords'], fn ($a, $b) => $b['conversions'] <=> $a['conversions']);
        $all['campaigns'] = array_slice($all['campaigns'], 0, 100);
        $all['keywords'] = array_slice($all['keywords'], 0, 100);
        $all['days'] = collect($all['days'])->map(fn ($days) => array_values(collect($days)->sortKeys()->all()))->all();
        $all['campaign_days'] = collect($all['campaign_days'])->map(fn ($campaigns) => collect($campaigns)->map(fn ($days) => array_values(collect($days)->sortKeys()->all()))->all())->all();
        $all['conversion_type_days'] = collect($all['conversion_type_days'])->map(fn ($campaigns) => collect($campaigns)->map(fn ($types) => collect($types)->map(fn ($days) => collect($days)->sortKeys()->all())->all())->all())->all();
        $all['conversion_type_names'] = collect($all['conversion_types'])->map(fn ($items) => array_keys($items))->all();
        $all['locations'] = $this->distribution($all['locations']);
        $all['conversion_types'] = $this->distribution($all['conversion_types'], null);
        $all['from'] = $from; $all['to'] = $to; $all['previous_from'] = $previousFrom; $all['previous_to'] = $previousTo;
        $all['currencies'] = collect($all['accounts'])->pluck('currency')->unique()->values()->all();
        $all['totals'] = [
            'conversions' => array_sum(array_column($all['accounts'], 'conversions')),
            'conversions_by_currency' => collect($all['accounts'])->groupBy('currency')->map(fn ($rows) => $rows->sum('conversions'))->all(),
            'cost_by_currency' => collect($all['accounts'])->groupBy('currency')->map(fn ($rows) => $rows->sum('cost'))->all(),
            'previous_conversions' => array_sum(array_column($all['accounts'], 'previous_conversions')),
            'previous_conversions_by_currency' => collect($all['accounts'])->groupBy('currency')->map(fn ($rows) => $rows->sum('previous_conversions'))->all(),
            'previous_cost_by_currency' => collect($all['accounts'])->groupBy('currency')->map(fn ($rows) => $rows->sum('previous_cost'))->all(),
            'impressions' => array_sum(array_column($all['accounts'], 'impressions')),
            'clicks' => array_sum(array_column($all['accounts'], 'clicks')),
            'previous_clicks' => array_sum(array_column($all['accounts'], 'previous_clicks')),
            'previous_impressions' => array_sum(array_column($all['accounts'], 'previous_impressions')),
        ];
        $all['totals']['ctr'] = $this->rate($all['totals']['clicks'], $all['totals']['impressions']);
        $all['totals']['conversion_rate'] = $this->rate($all['totals']['conversions'], $all['totals']['clicks']);
        $all['totals']['previous_ctr'] = $this->rate($all['totals']['previous_clicks'], $all['totals']['previous_impressions']);
        $all['totals']['previous_conversion_rate'] = $this->rate($all['totals']['previous_conversions'], $all['totals']['previous_clicks']);
        $all['totals']['ctr_change'] = $this->change($all['totals']['ctr'], $all['totals']['previous_ctr']);
        $all['totals']['conversion_rate_change'] = $this->change($all['totals']['conversion_rate'], $all['totals']['previous_conversion_rate']);
        $all['totals']['cost_per_conversion_by_currency'] = collect($all['totals']['cost_by_currency'])->map(fn ($cost, $currency) => ($all['totals']['conversions_by_currency'][$currency] ?? 0) > 0 ? $cost / $all['totals']['conversions_by_currency'][$currency] : 0)->all();
        $all['totals']['conversion_change'] = $this->change($all['totals']['conversions'], $all['totals']['previous_conversions']);
        $all['totals']['cost_change_by_currency'] = collect($all['totals']['cost_by_currency'])->map(fn ($cost, $currency) => $this->change($cost, $all['totals']['previous_cost_by_currency'][$currency] ?? 0))->all();
        $all['totals']['cost_per_conversion_change_by_currency'] = collect($all['totals']['cost_per_conversion_by_currency'])->map(function ($value, $currency) use ($all) {
            $previousConversions = $all['totals']['previous_conversions_by_currency'][$currency] ?? 0;
            $previousCpa = $previousConversions > 0 ? ($all['totals']['previous_cost_by_currency'][$currency] ?? 0) / $previousConversions : 0;
            return $this->change($value, $previousCpa);
        })->all();
        $customerTotals = [];
        foreach ($customers as $customer) {
            $customerTotals[$customer->id.'|N/D'] = ['customer_id' => (int) $customer->id, 'customer' => $customer->name, 'currency' => 'N/D',
                'cost' => 0.0, 'conversions' => 0.0, 'accounts' => 0, 'shared_accounts' => 0];
        }
        foreach ($all['accounts'] as $account) {
            foreach ($account['selected_customer_ids'] as $customerId) {
                $defaultKey = $customerId.'|N/D';
                $customer = $customers->firstWhere('id', $customerId);
                if (!$customer) continue;
                // Keep one row per currency if a client has accounts in different currencies.
                $key = $customerId.'|'.$account['currency'];
                if ($account['currency'] !== 'N/D') unset($customerTotals[$defaultKey]);
                $customerTotals[$key] ??= ['customer_id' => $customerId, 'customer' => $customer->name, 'currency' => $account['currency'],
                    'cost' => 0.0, 'conversions' => 0.0, 'accounts' => 0, 'shared_accounts' => 0];
                $customerTotals[$key]['cost'] += $account['cost'];
                $customerTotals[$key]['conversions'] += $account['conversions'];
                $customerTotals[$key]['accounts']++;
                if (count($account['selected_customer_ids']) > 1) $customerTotals[$key]['shared_accounts']++;
            }
        }
        $all['customer_totals'] = array_values($customerTotals);
        return $all;
    }

    private function query(GoogleAdsCredential $credential, string $id, string $gaql): array
    {
        return $this->google->searchStream($credential, $id, $gaql)['results'];
    }

    private function rate(float|int $numerator, float|int $denominator): float
    {
        return $denominator > 0 ? round(($numerator / $denominator) * 100, 2) : 0.0;
    }

    private function change(float|int $current, float|int $previous): ?float
    {
        return $previous > 0 ? round((($current - $previous) / $previous) * 100, 1) : null;
    }

    private function distribution(array $grouped, ?int $limit = 12): array
    {
        $out = [];
        foreach ($grouped as $currency => $items) {
            $sum = array_sum($items);
            foreach ($items as $name => $value) $out[] = ['name' => $name, 'currency' => $currency, 'value' => $value, 'percent' => $sum > 0 ? round($value / $sum * 100, 1) : 0];
        }
        usort($out, fn ($a, $b) => $b['value'] <=> $a['value']);
        return $limit === null ? $out : array_slice($out, 0, $limit);
    }
}
