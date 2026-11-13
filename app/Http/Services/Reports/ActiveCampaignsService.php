<?php

namespace App\Http\Services\Reports;

use App\Http\Services\GoogleAds\GoogleAdsApiClient;
use App\Http\Services\GoogleAds\GoogleAdsAuthService;
use App\Http\Services\Meta\MetaGraphService;
use App\Models\Customer;
use App\Models\GoogleAdsCredential;
use App\Models\MetaAccessToken;
use App\Support\MetaAdAccountId;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class ActiveCampaignsService
{
    public function __construct(
        private readonly GoogleAdsApiClient $google,
        private readonly GoogleAdsAuthService $googleAuth,
        private readonly MetaGraphService $meta,
    ) {}

    public function forCustomer(Customer $customer, bool $refresh = false): array
    {
        $cacheKey = 'budget-all-campaigns:v2:customer:'.$customer->id;
        if ($refresh) Cache::forget($cacheKey);

        return Cache::remember($cacheKey, now()->addMinutes(5), fn () => $this->fetch($customer));
    }

    private function fetch(Customer $customer): array
    {
        $campaigns = [];
        $errors = [];

        $metaAccounts = $customer->metaAdAccounts;
        if ($metaAccounts->isNotEmpty()) {
            $token = $this->metaToken();
            if (! $token) {
                $errors[] = 'No existe un token activo de Meta para consultar campañas.';
            } else {
                foreach ($metaAccounts->unique(fn ($account) => preg_replace('/^act_/', '', (string) $account->meta_account_id)) as $account) {
                    $id = preg_replace('/^act_/', '', (string) $account->meta_account_id);
                    try {
                        $accountDetails = $this->meta->get(MetaAdAccountId::act($id), [
                            'fields' => 'name,currency',
                            'access_token' => $token,
                        ]);
                        $rows = $this->meta->paginatedGet(MetaAdAccountId::act($id).'/campaigns', [
                            'fields' => 'id,name,status,effective_status,objective,daily_budget,lifetime_budget',
                            'limit' => 500,
                            'access_token' => $token,
                        ]);
                        $currency = (string) ($accountDetails['currency'] ?? 'N/D');
                        $minorUnit = in_array($currency, ['JPY', 'KRW', 'VND', 'CLP'], true) ? 1 : 100;
                        foreach ($rows as $row) {
                            $status = (string) ($row['effective_status'] ?? $row['status'] ?? 'UNKNOWN');
                            $rawBudget = $row['daily_budget'] ?? $row['lifetime_budget'] ?? null;
                            $campaigns[] = [
                                'platform' => 'meta',
                                'platform_name' => 'Meta Ads',
                                'account' => ($accountDetails['name'] ?? $account->name) ?: $account->meta_account_id,
                                'account_id' => $id,
                                'campaign_id' => (string) ($row['id'] ?? ''),
                                'name' => (string) ($row['name'] ?? '(sin nombre)'),
                                'status' => $status,
                                'is_active' => $status === 'ACTIVE',
                                'type' => (string) ($row['objective'] ?? '—'),
                                'budget' => $rawBudget === null ? null : (float) $rawBudget / $minorUnit,
                                'budget_period' => isset($row['daily_budget']) ? 'Diario' : (isset($row['lifetime_budget']) ? 'Total de campaña' : null),
                                'currency' => $currency,
                                'key' => 'campaign_'.md5('meta|'.$id.'|'.($row['id'] ?? '')),
                            ];
                        }
                    } catch (\Throwable $exception) {
                        $errors[] = 'Meta · '.($account->name ?: $account->meta_account_id).': '.$exception->getMessage();
                        Log::warning('Active Meta campaigns could not be loaded for a customer budget view.', [
                            'customer_id' => $customer->id,
                            'error' => $exception->getMessage(),
                        ]);
                    }
                }
            }
        }

        if (filled($customer->id_Gads)) {
            try {
                $credential = GoogleAdsCredential::withoutGlobalScopes()->where('is_active', true)->latest('id')->first();
                if (! $credential) throw new \RuntimeException('No existe una credencial activa de Google Ads.');
                $credential = $this->googleAuth->ensureValidAccessToken($credential);
                if (! $credential) throw new \RuntimeException('No fue posible obtener una credencial válida de Google Ads.');

                $customerId = $this->google->normalizeCustomerId((string) $customer->id_Gads);
                $managerId = $this->google->normalizeCustomerId((string) $credential->mcc_id);
                if ($managerId !== '' && $customerId === $managerId) {
                    throw new \RuntimeException('La cuenta asociada es un MCC. Configura el ID de la cuenta publicitaria del cliente.');
                }

                $query = "SELECT customer.currency_code, campaign.id, campaign.name, campaign.status, campaign.advertising_channel_type, campaign_budget.amount_micros FROM campaign WHERE campaign.status != 'REMOVED' ORDER BY campaign.name";
                $response = $this->google->searchStream($credential, $customerId, $query);
                foreach ($response['results'] as $row) {
                    $campaign = $row['campaign'] ?? [];
                    $campaignBudget = $row['campaignBudget'] ?? [];
                    $budgetMicros = $campaignBudget['amountMicros'] ?? null;
                    $campaignId = (string) ($campaign['id'] ?? '');
                    $status = (string) ($campaign['status'] ?? 'UNKNOWN');
                    $campaigns[] = [
                        'platform' => 'google',
                        'platform_name' => 'Google Ads',
                        'account' => $customerId,
                        'account_id' => $customerId,
                        'campaign_id' => $campaignId,
                        'name' => (string) ($campaign['name'] ?? '(sin nombre)'),
                        'status' => $status,
                        'is_active' => $status === 'ENABLED',
                        'type' => (string) ($campaign['advertisingChannelType'] ?? '—'),
                        'budget' => $budgetMicros === null ? null : (float) $budgetMicros / 1_000_000,
                        'budget_period' => $budgetMicros === null ? null : 'Diario',
                        'currency' => (string) ($row['customer']['currencyCode'] ?? 'N/D'),
                        'key' => 'campaign_'.md5('google|'.$customerId.'|'.$campaignId),
                    ];
                }
            } catch (\Throwable $exception) {
                $errors[] = 'Google Ads: '.$exception->getMessage();
                Log::warning('Active Google campaigns could not be loaded for a customer budget view.', [
                    'customer_id' => $customer->id,
                    'error' => $exception->getMessage(),
                ]);
            }
        }

        return ['campaigns' => $campaigns, 'errors' => $errors, 'queried_at' => now()->toDateTimeString()];
    }

    private function metaToken(): ?string
    {
        foreach ([MetaAccessToken::TYPE_SYSTEM_ACCESS_TOKEN, MetaAccessToken::TYPE_USER_ACCESS_TOKEN, MetaAccessToken::TYPE_APP_ACCESS_TOKEN] as $type) {
            $token = MetaAccessToken::withoutGlobalScopes()
                ->where('token_type', $type)
                ->where('is_active', true)
                ->where(fn ($query) => $query->whereNull('purpose')->orWhere('purpose', MetaAccessToken::PURPOSE_GENERAL))
                ->orderByDesc('id')->first()?->working_token;
            if ($token) return $token;
        }

        return null;
    }
}
