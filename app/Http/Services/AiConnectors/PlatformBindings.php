<?php

namespace App\Http\Services\AiConnectors;

use App\Models\AiConnector;
use App\Models\Customer;
use App\Models\GoogleAdsCredential;
use App\Models\MetaAccessToken;
use App\Models\MetaAdAccount;
use App\Support\MetaAdAccountId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class PlatformBindings
{
    private function credentials(string $platform)
    {
        if ($platform === 'google') {
            return GoogleAdsCredential::query()->where('is_active', true);
        }

        return MetaAccessToken::query()->where('is_active', true)
            ->whereIn('token_type', [MetaAccessToken::TYPE_USER_ACCESS_TOKEN, MetaAccessToken::TYPE_SYSTEM_ACCESS_TOKEN])
            ->where(fn ($q) => $q->whereNull('purpose')->orWhere('purpose', MetaAccessToken::PURPOSE_GENERAL))
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->where(fn ($q) => $q->where('long_lived_token', '<>', '')->orWhere('short_lived_token', '<>', ''));
    }

    public function accounts(string $platform, ?int $customer, ?array $selected = null): array
    {
        if ($selected === []) {
            return [];
        }
        if ($platform === 'meta') {
            $accounts = MetaAdAccount::query()->whereIn('status', ['active', '1'])
                ->when($customer, fn ($q) => $q->where(fn ($sub) => $sub->where('customer_id', $customer)
                    ->orWhereHas('customers', fn ($c) => $c->whereKey($customer))))
                ->when($selected !== null, fn ($q) => $q->whereIn('meta_account_id', collect($selected)
                    ->flatMap(fn ($id) => MetaAdAccountId::candidates((string) $id))->all()))
                ->get(['name', 'meta_account_id']);

            return $accounts->mapWithKeys(fn ($a) => [MetaAdAccountId::normalize((string) $a->meta_account_id) => $a->name])
                ->filter(fn ($v, $id) => preg_match('/^[1-9][0-9]{0,24}$/D', (string) $id))->all();
        }

        $accounts = Customer::query()->when($customer, fn ($q) => $q->whereKey($customer))
            ->whereNotNull('id_Gads')->get(['name', 'id_Gads']);
        $result = [];
        foreach ($accounts as $row) {
            $id = str_replace(['-', ' '], '', (string) $row->id_Gads);
            if (preg_match('/^[0-9]{10}$/D', $id) && ($selected === null || in_array($id, $selected, true))) {
                $result[$id] = $row->name;
            }
        }

        return $result;
    }

    public function formOptions(): array
    {
        $result = [];
        foreach (PlatformTools::PLATFORMS as $platform => $label) {
            $result[$platform] = [
                'accounts' => $this->accounts($platform, null),
                'credentials' => $platform === 'meta' ? $this->metaCredentialLabels()
                    : $this->credentials($platform)->pluck('id')->mapWithKeys(fn ($id) => [$id => "Google Ads #{$id}"])->all(),
            ];
        }

        return $result;
    }

    private function metaCredentialLabels(): array
    {
        $labels = [];
        foreach ($this->credentials('meta')->orderBy('id')->get(['id', 'name', 'token_type']) as $credential) {
            $name = trim((string) $credential->name);
            $type = $credential->token_type === MetaAccessToken::TYPE_SYSTEM_ACCESS_TOKEN ? 'Usuario del sistema' : 'Usuario';
            $labels[$credential->id] = $name !== '' ? $name : "Meta Ads · {$type} #{$credential->id}";
        }

        return $labels;
    }

    public function resolve(AiConnector $connector, string $platform): array
    {
        $binding = $connector->platform_bindings[$platform] ?? [];
        $accounts = $this->accounts($platform, $connector->customer_id, $binding['accounts'] ?? []);
        $credential = empty($binding['credential_id']) ? null : $this->credentials($platform)->find($binding['credential_id']);
        if ($platform === 'meta' && $credential?->customer_id) {
            $accounts = array_intersect_key($accounts, $this->accounts($platform, $credential->customer_id, array_map('strval', array_keys($accounts))));
        }
        $available = [];
        $blocked = [];
        foreach ($binding['tools'] ?? [] as $tool) {
            if (! isset(PlatformTools::CATALOG[$tool]) || PlatformTools::platform($tool) !== $platform) {
                continue;
            }
            $reason = $this->reason($credential, $accounts, $tool);
            if ($reason === null) {
                $available[] = $tool;
            } else {
                $blocked[$tool] = $reason;
            }
        }

        return compact('accounts', 'credential', 'available', 'blocked');
    }

    public function preview(AiConnector $connector, string $platform): array
    {
        $resolved = $this->resolve($connector, $platform);
        $keys = [];
        foreach ($resolved['available'] as $tool) {
            foreach (array_keys($resolved['accounts']) as $account) {
                $keys[PlatformAccessDenied::key($connector, $tool, (string) $account)] = PlatformTools::CATALOG[$tool][0].' · '.$account;
            }
        }
        $warnings = [];
        if ($keys) {
            foreach (\Illuminate\Support\Facades\Cache::many(array_keys($keys)) as $key => $message) {
                if ($message) {
                    $warnings[] = $keys[$key].' · Último intento: '.$message;
                }
            }
        }

        return $resolved + ['warnings' => $warnings];
    }

    private function reason(?Model $credential, array $accounts, string $tool): ?string
    {
        if (! $credential || ! $accounts) {
            return 'Falta una credencial activa o una cuenta vinculada disponible.';
        }
        if ($credential instanceof MetaAccessToken && is_array($credential->permissions_payload['data'] ?? null)) {
            $scopes = collect($credential->permissions_payload['data'])->where('status', 'granted')->pluck('permission');
            if (! $scopes->contains('ads_management') && (PlatformTools::writes($tool) || ! $scopes->contains('ads_read'))) {
                return 'La credencial carece del permiso de Meta necesario según su última validación.';
            }
        }

        return null;
    }

    public function validate(array $bindings, ?int $customer): array
    {
        $connector = new AiConnector(['customer_id' => $customer, 'platform_bindings' => $bindings]);
        foreach ($bindings as $platform => $binding) {
            $binding['accounts'] = array_values(array_unique($binding['accounts'] ?? []));
            $binding['tools'] = array_values(array_unique($binding['tools'] ?? []));
            $bindings[$platform] = $binding;
            if (empty($binding['tools']) && empty($binding['credential_id']) && empty($binding['accounts'])) {
                unset($bindings[$platform]);

                continue;
            }
            $resolved = $this->resolve($connector, $platform);
            if (! $resolved['credential'] || empty($binding['accounts']) ||
                array_diff($binding['accounts'], array_keys($resolved['accounts'])) ||
                array_diff($binding['tools'] ?? [], array_keys(array_filter(PlatformTools::CATALOG, fn ($v) => str_starts_with($v[1], $platform.':'))))) {
                throw ValidationException::withMessages(['platform_bindings' => 'Revisa las cuentas, la credencial y los permisos de '.PlatformTools::PLATFORMS[$platform].'.']);
            }
        }

        return $bindings;
    }
}
