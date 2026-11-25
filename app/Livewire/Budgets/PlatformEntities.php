<?php

namespace App\Livewire\Budgets;

use App\Http\Services\Reports\PlatformEntityBudgetDetails;
use App\Models\Customer;
use App\Models\GoogleAdsAd;
use App\Models\GoogleAdsAdGroup;
use App\Models\GoogleAdsCampaign;
use App\Models\MetaAd;
use App\Models\MetaAdSet;
use App\Models\MetaCampaign;
use App\Models\MonthlyBudget;
use App\Models\MonthlyEntityBudget;
use App\Models\User;
use App\Services\AccessControl\PermissionCatalog;
use App\Services\MonthlyEntityBudgets;
use App\Support\MetaAdAccountId;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Reactive;
use Livewire\Component;
use Livewire\WithoutUrlPagination;
use Livewire\WithPagination;

class PlatformEntities extends Component
{
    use WithPagination, WithoutUrlPagination;

    private const TABS = [
        'campaigns' => 'Campañas',
        'groups' => 'Grupos de anuncios',
        'ads' => 'Anuncios',
    ];

    private const PAGE_NAME = 'budgetPlatformEntitiesPage';
    private const PAGE_SIZE = 25;

    #[Locked]
    public int $customerId;

    #[Locked]
    public string $platform;

    #[Locked]
    public string $activeTab = 'campaigns';

    #[Locked]
    public bool $ready = false;

    #[Reactive]
    public array $plan = [];

    public function mount(int $customerId, string $platform, array $plan): void
    {
        $this->customerId = $customerId;
        $this->platform = $platform;
        $this->plan = $plan;
    }

    public function loadRows(): void
    {
        $this->ready = true;
    }

    public function selectTab(string $tab): void
    {
        abort_unless(isset(self::TABS[$tab]), 404);
        $this->activeTab = $tab;
        $this->resetPage(self::PAGE_NAME);
    }

    public function saveEntityBudget(string $accountId, string $entityId, string $value): void
    {
        $user = $this->authorizedUser();
        abort_unless($this->canEditBudget($user), 403);
        $row = $this->catalogRows()?->getCollection()->first(
            fn (array $row) => $row['account_id'] === $accountId && $row['id'] === $entityId
        );
        abort_unless($row, 404);

        $field = 'entityBudget.'.$accountId.'.'.$entityId;
        $this->resetValidation($field);
        $amount = trim($value);
        if (preg_match('/^\d{1,3}(?:\.\d{3})+$/D', $amount)) {
            $amount = str_replace('.', '', $amount);
        }
        Validator::make(['entityBudget' => [$accountId => [$entityId => $amount]]], [$field => ['required', 'integer', 'between:0,999999999999']], [
            $field.'.required' => 'Escribe un presupuesto. Usa 0 para liberar la asignación.',
            $field.'.integer' => 'Escribe un importe entero.',
            $field.'.between' => 'El importe debe estar entre 0 y 999.999.999.999.',
        ])->validate();

        app(MonthlyEntityBudgets::class)->save(
            $this->customerId, $this->platform, $this->plan['month'].'-01', $this->activeTab, $row, (int) $amount * 100, $field,
        );
        $this->dispatch('notify', message: 'Presupuesto asignado guardado.');
    }

    private function metaRows(): LengthAwarePaginator
    {
        [$model, $accountRelation] = match ($this->activeTab) {
            'campaigns' => [MetaCampaign::class, 'account'],
            'groups' => [MetaAdSet::class, 'campaign.account'],
            'ads' => [MetaAd::class, 'adSet.campaign.account'],
        };

        return $model::query()
            ->whereHas($accountRelation.'.customers', fn ($query) => $query->where('customers.id', $this->customerId))
            ->with($accountRelation)
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(self::PAGE_SIZE, ['*'], self::PAGE_NAME)
            ->through(function (MetaCampaign|MetaAdSet|MetaAd $entity): array {
                [$campaign, $group, $id, $fallback] = match ($this->activeTab) {
                    'campaigns' => [$entity, null, $entity->meta_campaign_id, 'Campaña'],
                    'groups' => [$entity->campaign, $entity, $entity->meta_ad_set_id, 'Grupo'],
                    'ads' => [$entity->adSet?->campaign, $entity->adSet, $entity->meta_ad_id, 'Anuncio'],
                };

                return [
                    'id' => (string) $id,
                    'name' => $entity->name ?: $fallback.' '.$id,
                    'account' => $campaign?->account?->name ?: $campaign?->account?->meta_account_id,
                    'account_id' => MetaAdAccountId::normalize((string) $campaign?->account?->meta_account_id),
                    'campaign_id' => (string) $campaign?->meta_campaign_id,
                    'group_id' => $group ? (string) $group->meta_ad_set_id : null,
                    'campaign' => $campaign?->name ?: $campaign?->meta_campaign_id,
                    'group' => $group?->name ?: $group?->meta_ad_set_id,
                    'status' => $entity->status,
                    'objective' => $campaign?->objective,
                    'optimization' => $group?->optimization_goal,
                ];
            });
    }

    private function googleRows(): LengthAwarePaginator
    {
        [$model, $idColumn, $statusColumn, $nameColumn, $fallback] = match ($this->activeTab) {
            'campaigns' => [GoogleAdsCampaign::class, 'google_campaign_id', 'campaign_status', 'campaign_name', 'Campaña'],
            'groups' => [GoogleAdsAdGroup::class, 'google_ad_group_id', 'ad_group_status', 'ad_group_name', 'Grupo'],
            'ads' => [GoogleAdsAd::class, 'google_ad_id', 'ad_status', null, 'Anuncio'],
        };
        $query = $model::query();
        $table = $query->getModel()->getTable();
        $query->where($table.'.customer_id', $this->customerId);

        // Google stores daily reports. Take the latest row for each entity and account.
        $latest = (clone $query)
            ->select([$table.'.google_ads_customer_id', $table.'.'.$idColumn])
            ->selectRaw('MAX(report_date) AS latest_report_date')
            ->groupBy($table.'.google_ads_customer_id', $table.'.'.$idColumn);

        return $query
            ->joinSub($latest, 'latest_entities', function (JoinClause $join) use ($table, $idColumn): void {
                $join->on('latest_entities.google_ads_customer_id', '=', $table.'.google_ads_customer_id')
                    ->on('latest_entities.'.$idColumn, '=', $table.'.'.$idColumn)
                    ->on('latest_entities.latest_report_date', '=', $table.'.report_date');
            })
            ->orderBy($table.'.'.($nameColumn ?? 'campaign_name'))
            ->orderBy($table.'.id')
            ->paginate(self::PAGE_SIZE, [$table.'.*'], self::PAGE_NAME)
            ->through(fn (GoogleAdsCampaign|GoogleAdsAdGroup|GoogleAdsAd $entity): array => [
                'id' => (string) $entity->{$idColumn},
                'name' => ($nameColumn ? $entity->{$nameColumn} : data_get($entity->raw_payload, 'adGroupAd.ad.name'))
                    ?: $fallback.' '.$entity->{$idColumn},
                'account' => $entity->google_ads_customer_id,
                'account_id' => (string) $entity->google_ads_customer_id,
                'campaign_id' => (string) $entity->google_campaign_id,
                'group_id' => $entity instanceof GoogleAdsCampaign ? null : (string) $entity->google_ad_group_id,
                'campaign' => $entity->campaign_name ?: $entity->google_campaign_id,
                'group' => $entity instanceof GoogleAdsAd ? $entity->ad_group_name ?: $entity->google_ad_group_id : null,
                'status' => $entity->{$statusColumn},
            ]);
    }

    private function authorizedUser(): User
    {
        $user = Auth::user();
        abort_unless(
            $user?->hasPermission(PermissionCatalog::PREFIX.'.presupuestos.ver')
                && in_array($this->customerId, $user->accessibleCustomerIds(), true),
            403,
        );

        return $user;
    }

    private function canEditBudget(User $user): bool
    {
        $period = $this->plan['month'] < now()->format('Y-m') ? 'modificar_meses_anteriores' : 'modificar_mes';

        return $user->hasPermission(PermissionCatalog::PREFIX.'.presupuestos.editar')
            && $user->hasPermission(PermissionCatalog::PREFIX.'.presupuestos.'.$period);
    }

    private function catalogRows(): ?LengthAwarePaginator
    {
        return match ($this->platform) {
            'meta' => $this->metaRows(),
            'google' => $this->googleRows(),
            default => null,
        };
    }

    public function render()
    {
        $user = $this->authorizedUser();
        $rows = $this->ready ? $this->catalogRows() : null;
        $canEdit = false;
        if ($rows && $rows->isNotEmpty()) {
            $customer = Customer::query()->findOrFail($this->customerId);
            $rows->setCollection(app(PlatformEntityBudgetDetails::class)->forRows(
                $customer, $this->platform, $this->activeTab, $this->plan, $rows->getCollection(),
            ));
            $canEdit = $this->canEditBudget($user) && MonthlyEntityBudget::storageReady() && MonthlyBudget::query()
                ->where('customer_id', $this->customerId)->where('platform', $this->platform)
                ->where('budget_month', $this->plan['month'].'-01')->exists();
        }

        return view('livewire.budgets.platform-entities', ['tabs' => self::TABS, 'rows' => $rows, 'canEdit' => $canEdit]);
    }
}
