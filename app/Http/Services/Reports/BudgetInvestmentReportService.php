<?php

namespace App\Http\Services\Reports;

use App\Http\Services\GoogleAds\GoogleAdsApiClient;
use App\Http\Services\GoogleAds\GoogleAdsAuthService;
use App\Http\Services\Meta\MetaGraphService;
use App\Models\Customer;
use App\Models\GoogleAdsCredential;
use App\Models\MetaAccessToken;
use App\Models\MetaAdAccount;
use App\Models\MonthlyBudget;
use App\Support\MetaAdAccountId;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** Pulls each unique advertising account once and caches the result per exact date range. */
class BudgetInvestmentReportService
{
    public function __construct(
        private readonly GoogleAdsApiClient $google,
        private readonly GoogleAdsAuthService $googleAuth,
        private readonly MetaGraphService $meta,
    ) {}

    /** Stable cache/status identifiers shared by the reports hub, detail screens and queued job. */
    public static function reportKeys(array $customerIds, string $from, string $to, bool $convert = false): array
    {
        $ids = array_values(array_unique(array_map('intval', $customerIds)));
        sort($ids);
        $fingerprint = hash('sha256', json_encode(['v2', $ids, $from, $to, $convert], JSON_THROW_ON_ERROR));
        return [
            'result' => 'budget-investment:report:'.$fingerprint,
            'status' => 'budget-investment:status:'.$fingerprint,
        ];
    }

    public function build(array $customerIds, string $from, string $to, bool $convert): array
    {
        $customers = Customer::query()->with('defaultCurrency')->whereKey($customerIds)->orderBy('name')->get();
        $ids = $customers->modelKeys();
        $months = [];
        $cursor = Carbon::parse($from)->startOfMonth();
        $last = Carbon::parse($to)->startOfMonth();
        while ($cursor <= $last) { $months[] = $cursor->toDateString(); $cursor->addMonth(); }

        $budgets = MonthlyBudget::query()->whereIn('customer_id', $ids)->whereIn('budget_month', $months)->get()
            ->groupBy(fn ($budget) => $budget->customer_id.'|'.$budget->platform);
        $accounts = $this->accountReferences($customers);
        $results = [];
        foreach ($accounts as $account) {
            try {
                $results[] = $this->accountMetrics($account, $from, $to);
            } catch (\RuntimeException $exception) {
                $accountCustomerNames = $customers->whereIn('id', $account['customer_ids'])->pluck('name')->all();
                $errorMessage = $exception->getMessage();
                if ($accountCustomerNames !== []) {
                    $errorMessage .= ' Revisa la cuenta asociada en el formulario de: '.implode(', ', $accountCustomerNames).'.';
                }

                Log::warning('A budget report account could not be queried; continuing with the remaining accounts.', [
                    'platform' => $account['platform'],
                    'account_id' => $account['id'],
                    'selected_customer_ids' => $account['customer_ids'],
                    'selected_customers' => $accountCustomerNames,
                    'error' => $errorMessage,
                ]);

                $results[] = array_merge($account, [
                    'currency' => 'N/D',
                    'spend' => 0.0,
                    'monthly_spend' => [],
                    'campaigns' => [],
                    'conversions' => [],
                    'error' => $errorMessage,
                ]);
            }
        }

        foreach ($results as &$account) {
            $account['shared'] = count($account['all_customer_ids']) > 1;
            $account['selected_customer_ids'] = array_values(array_intersect($account['all_customer_ids'], $ids));
            if ($convert && empty($account['error'])) {
                $targetCodes = $customers->whereIn('id', $account['selected_customer_ids'])
                    ->map(fn ($customer) => $customer->defaultCurrency?->code)->filter()->unique()->values();
                $customerBudgets = $budgets->flatten()->whereIn('customer_id', $account['selected_customer_ids']);
                $targetCodes = $targetCodes->merge($customerBudgets->pluck('currency_code'))->filter()->unique()->values();
                $account['conversions'] = [];
                foreach ($targetCodes as $code) {
                    $account['conversions'][$code] = $this->convertAmount((float) $account['spend'], $account['currency'], $code, $to);
                }
            }
        }
        unset($account);

        $budgetRows = [];
        foreach ($customers as $customer) {
            foreach (['meta', 'google'] as $platform) {
                $items = $budgets->get($customer->id.'|'.$platform, collect());
                $coveredMonths = $items->pluck('budget_month')->map(fn ($d) => Carbon::parse($d)->toDateString())->all();
                foreach ($items->groupBy('currency_code') as $currency => $currencyItems) {
                    $budgetRows[] = [
                        'customer_id' => (int) $customer->id, 'customer' => $customer->name,
                        'platform' => $platform, 'amount' => (float) $currencyItems->sum('amount'),
                        'currency' => $currency ?: ($customer->defaultCurrency?->code ?? 'COP'),
                        'months_missing' => array_values(array_diff($months, $coveredMonths)),
                    ];
                }
                if ($items->isEmpty()) $budgetRows[] = [
                    'customer_id' => (int) $customer->id, 'customer' => $customer->name,
                    'platform' => $platform, 'amount' => 0.0,
                    'currency' => $customer->defaultCurrency?->code ?? 'COP', 'months_missing' => $months,
                ];
            }
        }

        $totalsByCurrency = [];
        $budgetTotalsByCurrency = [];
        $platformCurrencyRows = [];
        foreach ($results as $account) {
            if (!empty($account['error'])) continue;
            $code = $account['currency'] ?: 'N/D';
            $totalsByCurrency[$code] = ($totalsByCurrency[$code] ?? 0) + (float) $account['spend'];
            $key = $account['platform'].'|'.$code;
            $platformCurrencyRows[$key] ??= ['platform' => $account['platform'], 'currency' => $code, 'spend' => 0.0, 'budget' => 0.0];
            $platformCurrencyRows[$key]['spend'] += (float) $account['spend'];
        }
        foreach ($budgetRows as $budget) {
            $code = $budget['currency'] ?: 'N/D';
            $budgetTotalsByCurrency[$code] = ($budgetTotalsByCurrency[$code] ?? 0) + (float) $budget['amount'];
            $key = $budget['platform'].'|'.$code;
            $platformCurrencyRows[$key] ??= ['platform' => $budget['platform'], 'currency' => $code, 'spend' => 0.0, 'budget' => 0.0];
            $platformCurrencyRows[$key]['budget'] += (float) $budget['amount'];
        }
        if ($convert) {
            $convertedRows = [];
            foreach ($budgetRows as $budget) {
                $key = $budget['platform'].'|'.$budget['currency'];
                $convertedRows[$key] ??= ['platform' => $budget['platform'], 'currency' => $budget['currency'], 'spend' => 0.0, 'budget' => 0.0];
                $convertedRows[$key]['budget'] += (float) $budget['amount'];
            }
            $convertedTotals = [];
            foreach ($results as $account) {
                if (!empty($account['error'])) continue;
                foreach (($account['conversions'] ?? []) as $currency => $fx) {
                    if ($fx['amount'] === null) continue;
                    $key = $account['platform'].'|'.$currency;
                    $convertedRows[$key] ??= ['platform' => $account['platform'], 'currency' => $currency, 'spend' => 0.0, 'budget' => 0.0];
                    $convertedRows[$key]['spend'] += (float) $fx['amount'];
                    $convertedTotals[$currency] = ($convertedTotals[$currency] ?? 0) + (float) $fx['amount'];
                }
            }
            $platformCurrencyRows = $convertedRows;
        }
        ksort($totalsByCurrency);

        return [
            'from' => $from, 'to' => $to, 'months' => $months,
            'customers' => $customers->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'currency' => $c->defaultCurrency?->code ?? 'COP'])->all(),
            'budgets' => $budgetRows, 'accounts' => $results, 'totals_by_currency' => $totalsByCurrency,
            'budget_totals_by_currency' => $budgetTotalsByCurrency, 'platform_currency_rows' => array_values($platformCurrencyRows),
            'converted_totals_by_currency' => $convertedTotals ?? [], 'convert' => $convert,
            'shared_accounts' => array_values(array_filter($results, fn ($row) => $row['shared'])),
            'generated_at' => now()->toDateTimeString(),
        ];
    }

    private function accountReferences($customers): array
    {
        $refs = [];
        foreach ($customers as $customer) {
            if (filled($customer->id_Gads)) {
                $id = $this->google->normalizeCustomerId($customer->id_Gads);
                if ($id !== '') {
                    $key = 'google:'.$id;
                    $refs[$key] ??= ['platform' => 'google', 'id' => $id, 'label' => $id, 'customer_ids' => [], 'all_customer_ids' => []];
                    $refs[$key]['customer_ids'][] = (int) $customer->id;
                }
            }
            foreach ($customer->metaAdAccounts as $meta) {
                $id = preg_replace('/^act_/', '', (string) $meta->meta_account_id);
                $key = 'meta:'.$id;
                $refs[$key] ??= ['platform' => 'meta', 'id' => $id, 'label' => $meta->name ?: $id, 'customer_ids' => [], 'all_customer_ids' => []];
                $refs[$key]['customer_ids'][] = (int) $customer->id;
            }
        }
        foreach ($refs as &$ref) {
            $ref['customer_ids'] = array_values(array_unique($ref['customer_ids']));
            if ($ref['platform'] === 'meta') {
                $ref['all_customer_ids'] = DB::table('customer_meta_ad_account as link')
                    ->join('meta_ad_accounts as account', 'account.id', '=', 'link.meta_ad_account_id')
                    ->whereRaw("REPLACE(account.meta_account_id, 'act_', '') = ?", [$ref['id']])
                    ->pluck('link.customer_id')->map(fn ($id) => (int) $id)->all();
            } else {
                $ref['all_customer_ids'] = Customer::withoutGlobalScopes()->whereRaw('REPLACE(REPLACE(id_Gads, "-", ""), " ", "") = ?', [$ref['id']])->pluck('id')->map(fn ($id) => (int) $id)->all();
            }
            $ref['all_customer_ids'] = array_values(array_unique(array_merge($ref['customer_ids'], $ref['all_customer_ids'])));
        }
        unset($ref);
        return array_values($refs);
    }

    private function accountMetrics(array $account, string $from, string $to): array
    {
        $cacheKey = 'budget-investment:v2:'.hash('sha256', $account['platform'].'|'.$account['id'].'|'.$from.'|'.$to);
        $data = Cache::lock($cacheKey.':lock', 300)->block(150, function () use ($cacheKey, $account, $from, $to) {
            return Cache::remember($cacheKey, now()->addHour(), fn () => $account['platform'] === 'meta'
                ? $this->queryMeta($account['id'], $from, $to)
                : $this->queryGoogle($account['id'], $from, $to));
        });

        return array_merge($account, $data);
    }

    private function queryMeta(string $id, string $from, string $to): array
    {
        $tokenFor = fn (string $type) => MetaAccessToken::withoutGlobalScopes()
            ->where('token_type', $type)->where('is_active', true)
            ->where(fn ($query) => $query->whereNull('purpose')->orWhere('purpose', MetaAccessToken::PURPOSE_GENERAL))
            ->orderByDesc('id')->first()?->working_token;
        $token = $tokenFor(MetaAccessToken::TYPE_SYSTEM_ACCESS_TOKEN)
            ?: $tokenFor(MetaAccessToken::TYPE_USER_ACCESS_TOKEN)
            ?: $tokenFor(MetaAccessToken::TYPE_APP_ACCESS_TOKEN);
        if (!$token) throw new \RuntimeException('No existe un token activo de Meta para consultar inversión.');
        $accountId = MetaAdAccountId::act($id);
        $metaAccount = $this->meta->get($accountId, ['fields' => 'name,currency', 'access_token' => $token]);
        $campaignConfigs = $this->meta->paginatedGet($accountId.'/campaigns', [
            'fields' => 'id,name,daily_budget,lifetime_budget', 'limit' => 500, 'access_token' => $token,
        ]);
        $currency = $metaAccount['currency'] ?? 'N/D';
        $minorUnit = in_array($currency, ['JPY', 'KRW', 'VND', 'CLP'], true) ? 1 : 100;
        $configuredBudgets = [];
        foreach ($campaignConfigs as $campaign) {
            $rawBudget = $campaign['daily_budget'] ?? $campaign['lifetime_budget'] ?? null;
            $configuredBudgets[(string) ($campaign['id'] ?? '')] = [
                'amount' => $rawBudget === null ? null : (float) $rawBudget / $minorUnit,
                'period' => isset($campaign['daily_budget']) ? 'diario' : (isset($campaign['lifetime_budget']) ? 'total de campaña' : null),
            ];
        }
        $rows = $this->meta->paginatedGet($accountId.'/insights', [
            'fields' => 'date_start,campaign_id,campaign_name,spend,actions,impressions,clicks', 'level' => 'campaign',
            'time_range' => ['since' => $from, 'until' => $to], 'time_increment' => 1, 'access_token' => $token,
        ]);
        $campaigns = [];
        $monthlySpend = [];
        foreach ($rows as $row) {
            $campaignId = (string) ($row['campaign_id'] ?? '');
            $campaigns[$campaignId] ??= ['name' => $row['campaign_name'] ?? '(sin nombre)', 'spend' => 0.0, 'conversions' => 0.0,
                'budget' => $configuredBudgets[$campaignId]['amount'] ?? null, 'budget_period' => $configuredBudgets[$campaignId]['period'] ?? null];
            $campaigns[$campaignId]['spend'] += (float) ($row['spend'] ?? 0);
            if (! empty($row['date_start'])) {
                $month = Carbon::parse($row['date_start'])->format('Y-m');
                $monthlySpend[$month] = ($monthlySpend[$month] ?? 0) + (float) ($row['spend'] ?? 0);
            }
            foreach (($row['actions'] ?? []) as $action) if (in_array($action['action_type'] ?? '', ['lead', 'offsite_conversion.fb_pixel_lead', 'purchase'], true)) $campaigns[$campaignId]['conversions'] += (float) ($action['value'] ?? 0);
        }
        return ['currency' => $currency, 'spend' => array_sum(array_column($campaigns, 'spend')), 'monthly_spend' => $monthlySpend, 'campaigns' => array_values($campaigns)];
    }

    private function queryGoogle(string $id, string $from, string $to): array
    {
        $credential = GoogleAdsCredential::withoutGlobalScopes()->where('is_active', true)->latest('id')->first();
        if (!$credential) throw new \RuntimeException('No existe una credencial activa de Google Ads.');
        $credential = $this->googleAuth->ensureValidAccessToken($credential);

        // The report must honor the account explicitly assigned to each selected customer.
        // Never expand an MCC here: that would import accounts not assigned in `customers`.
        $managerId = $this->google->normalizeCustomerId((string) $credential->mcc_id);
        if ($managerId !== '' && $id === $managerId) {
            throw new \RuntimeException("El cliente tiene asociado el MCC {$id}, que no es una cuenta publicitaria consultable. Asigna al cliente su ID de cuenta Google Ads (cuenta cliente), no el ID MCC.");
        }

        $gaql = "SELECT customer.currency_code, segments.month, campaign.id, campaign.name, campaign_budget.amount_micros, metrics.cost_micros, metrics.conversions FROM campaign WHERE segments.date BETWEEN '{$from}' AND '{$to}' AND campaign.status != 'REMOVED'";
        $response = $this->google->searchStream($credential, $id, $gaql);
        $campaigns = [];
        $monthlySpend = [];
        foreach ($response['results'] as $row) {
            $campaign = $row['campaign'] ?? [];
            $metrics = $row['metrics'] ?? [];
            $budget = $row['campaignBudget']['amountMicros'] ?? null;
            $key = (string) ($campaign['id'] ?? '');
            $campaigns[$key] ??= ['name' => $campaign['name'] ?? '(sin nombre)', 'spend' => 0.0, 'conversions' => 0.0,
                'budget' => $budget === null ? null : (float) $budget / 1000000, 'budget_period' => $budget === null ? null : 'diario'];
            $campaigns[$key]['spend'] += (float) ($metrics['costMicros'] ?? 0) / 1000000;
            $campaigns[$key]['conversions'] += (float) ($metrics['conversions'] ?? 0);
            $month = $row['segments']['month'] ?? null;
            if ($month) {
                $month = Carbon::parse($month)->format('Y-m');
                $monthlySpend[$month] = ($monthlySpend[$month] ?? 0) + (float) ($metrics['costMicros'] ?? 0) / 1000000;
            }
            $currency = $row['customer']['currencyCode'] ?? 'N/D';
        }
        return ['currency' => $currency ?? 'N/D', 'spend' => array_sum(array_column($campaigns, 'spend')), 'monthly_spend' => $monthlySpend, 'campaigns' => array_values($campaigns)];
    }

    private function convertAmount(float $amount, string $from, string $to, string $date): array
    {
        if ($from === 'N/D' || $from === $to) return ['amount' => $amount, 'rate' => 1, 'date' => $date, 'source' => 'Sin conversión necesaria'];
        $key = 'fx:frankfurter:'.$date.':'.$from.':'.$to;
        $rateData = Cache::remember($key, now()->addDay(), function () use ($date, $from, $to) {
            try {
                $response = \Illuminate\Support\Facades\Http::timeout(12)->get("https://api.frankfurter.dev/v2/rate/{$from}/{$to}", ['date' => $date])->throw()->json();
                return ['rate' => (float) ($response['rate'] ?? 0), 'date' => $response['date'] ?? $date];
            } catch (\Throwable $exception) {
                report($exception);
                return ['rate' => 0, 'date' => $date];
            }
        });
        $rate = (float) ($rateData['rate'] ?? 0);
        if (!$rate) return ['amount' => null, 'rate' => null, 'date' => $date, 'source' => 'Tasa no disponible en Frankfurter'];
        return ['amount' => round($amount * $rate, 2), 'rate' => $rate, 'date' => $rateData['date'] ?? $date, 'source' => 'Frankfurter (tasa de referencia aproximada)'];
    }
}
