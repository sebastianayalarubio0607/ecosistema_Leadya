<?php

namespace App\Services\Advertising;

use App\Models\Customer;
use App\Models\MetaAdAccount;
use App\Models\MetaPage;
use App\Models\User;
use App\Support\MetaAdAccountId;
use Illuminate\Support\Collection;

class AdvertisingAccounts
{
    public function customers(User $actor): Collection
    {
        return Customer::withoutGlobalScopes()
            ->when(! $actor->isSuperAdmin(), fn ($query) => $query->whereIn('id', $actor->accessibleCustomerIds()))
            ->orderBy('name')->get(['id', 'name', 'id_Gads']);
    }

    public function accounts(Customer $customer): Collection
    {
        $accounts = $customer->metaAdAccounts()->withoutGlobalScopes()->get()
            ->merge($customer->legacyMetaAdAccounts()->withoutGlobalScopes()->get())
            ->map(fn ($account) => new AdvertisingAccount($customer, 'meta', MetaAdAccountId::normalize((string) $account->meta_account_id), (string) $account->name))
            ->filter(fn (AdvertisingAccount $account) => ctype_digit($account->id))
            ->unique('id')->values()->toBase();

        $googleId = $this->googleId($customer->id_Gads);
        if ($googleId !== '') {
            $accounts->push(new AdvertisingAccount($customer, 'google', $googleId, $googleId));
        }

        return $accounts;
    }

    public function pages(Customer $customer): Collection
    {
        return $customer->metaPages()->withoutGlobalScopes()->get()
            ->merge($customer->legacyMetaPages()->withoutGlobalScopes()->get())
            ->filter(fn ($page) => ctype_digit((string) $page->meta_page_id))
            ->unique('meta_page_id')->sortBy('name')->values();
    }

    public function resolve(User $actor, int $customerId, string $platform, string $accountId, ?string $pageId = null): AdvertisingAccount
    {
        $actor->customerFilter($customerId);
        $customer = Customer::withoutGlobalScopes()->findOrFail($customerId);
        $account = $this->accounts($customer)->first(fn (AdvertisingAccount $item) => $item->platform === $platform && $item->id === $accountId);
        abort_unless($account, 403, 'La cuenta publicitaria no está asociada al cliente.');

        if ($pageId !== null) {
            abort_unless($platform === 'meta', 403);
            $page = $this->pages($customer)->first(fn (MetaPage $item) => (string) $item->meta_page_id === $pageId);
            abort_unless($page, 403, 'La página de Meta no está asociada al cliente.');
            $account = new AdvertisingAccount($customer, $platform, $accountId, $account->label, $page);
        }

        return $account;
    }

    public function authorizeWrite(User $actor, AdvertisingAccount $account): void
    {
        if ($actor->isSuperAdmin()) {
            return;
        }

        $customerIds = $actor->accessibleCustomerIds();
        if ($account->platform === 'meta') {
            $shared = $this->metaAccountsById($account->id)
                ->contains(fn ($asset) => $this->outsideScope($asset, $customerIds));
            if ($account->page) {
                $pages = MetaPage::withoutGlobalScopes()->where('meta_page_id', $account->page->meta_page_id)->with(['customers' => fn ($query) => $query->withoutGlobalScopes()])->get();
                $shared = $shared || $pages->contains(fn ($page) => $this->outsideScope($page, $customerIds));
            }
        } else {
            $shared = Customer::withoutGlobalScopes()->whereNotIn('id', $customerIds)->whereNotNull('id_Gads')
                ->get(['id_Gads'])->contains(fn (Customer $customer) => $this->googleId($customer->id_Gads) === $account->id);
        }

        abort_if($shared, 403, 'Para cambiar una cuenta o página compartida necesitas acceso a todos los clientes asociados.');
    }

    public function hasOtherMetaAccountCustomers(AdvertisingAccount $account): bool
    {
        return $this->metaAccountsById($account->id)
            ->contains(fn ($asset) => $this->outsideScope($asset, [(int) $account->customer->id]));
    }

    private function metaAccountsById(string $id): Collection
    {
        return MetaAdAccount::withoutGlobalScopes()->whereIn('meta_account_id', MetaAdAccountId::candidates($id))
            ->with(['customers' => fn ($query) => $query->withoutGlobalScopes()])->get();
    }

    private function outsideScope(MetaAdAccount|MetaPage $asset, array $customerIds): bool
    {
        return ($asset->customer_id && ! in_array((int) $asset->customer_id, $customerIds, true))
            || $asset->customers->pluck('id')->diff($customerIds)->isNotEmpty();
    }

    private function googleId(?string $id): string
    {
        $id = preg_replace('/[\s-]/', '', (string) $id);

        return preg_match('/^\d{10}$/D', $id) ? $id : '';
    }
}
