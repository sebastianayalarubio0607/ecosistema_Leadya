<?php

namespace App\Services\Advertising;

use Illuminate\Support\Facades\Cache;

class CampaignAccountCatalog
{
    private const META_WHOLE_CURRENCIES = ['CLP', 'COP', 'CRC', 'HUF', 'ISK', 'IDR', 'JPY', 'KRW', 'PYG', 'TWD', 'VND'];

    public function __construct(private AdvertisingTransport $transport, private AdvertisingAccounts $accounts) {}

    public function load(AdvertisingAccount $account, ?array $selection = null, bool $fresh = false): array
    {
        $catalog = ['currency' => null, 'pixels' => [], 'pages' => [], 'labels' => [], 'warnings' => []];
        $catalog['currency'] = $this->currencyFor($account, $fresh);
        if ($catalog['currency'] === null) {
            $catalog['warnings']['currency'] = 'No se pudo consultar la moneda de la cuenta. Recarga el formulario para volver a intentarlo.';
        }
        if ($account->platform !== 'meta') {
            return $catalog;
        }

        if ($selection === null || filled($selection['pixel_id'] ?? null)) {
            $customer = $account->customer;
            $ids = array_values(array_filter([
                $customer->fb_pixel_id, $customer->Meta_dataset_id, $customer->Meta_whatsapp_dataset_id,
            ], fn ($id) => is_scalar($id) && ctype_digit((string) $id)));
            if ($ids !== []) {
                $catalog['pixels'] = array_intersect_key($this->metaOptions($account, 'adspixels', 'datasets', $fresh, $catalog['warnings']), array_flip($ids));
            }
            if ($catalog['pixels'] === []) {
                $catalog['warnings']['pixels'] ??= 'No hay datasets asignados a este cliente y disponibles en esta cuenta.';
            }
        }

        if ($selection === null || filled($selection['page_id'] ?? null)) {
            $ids = $this->accounts->pages($account->customer)->pluck('meta_page_id')->all();
            if ($ids !== []) {
                $catalog['pages'] = array_intersect_key($this->metaOptions($account, 'promote_pages', 'páginas', $fresh, $catalog['warnings']), array_flip($ids));
            }
            if ($catalog['pages'] === []) {
                $catalog['warnings']['pages'] ??= 'No hay páginas vinculadas al cliente que se puedan promocionar con esta cuenta.';
            }
        }

        if ($selection === null || filled($selection['label_ids'] ?? null)) {
            if ($this->accounts->hasOtherMetaAccountCustomers($account)) {
                $catalog['warnings']['labels'] = 'Esta cuenta es compartida. Meta devuelve las etiquetas de toda la cuenta y no las distingue por cliente.';
            } else {
                $catalog['labels'] = $this->metaOptions($account, 'adlabels', 'etiquetas', $fresh, $catalog['warnings']);
                if ($catalog['labels'] === []) {
                    $catalog['warnings']['labels'] ??= 'Esta cuenta no tiene etiquetas disponibles.';
                }
            }
        }

        return $catalog;
    }

    public function currencyFor(AdvertisingAccount $account, bool $fresh = false): ?array
    {
        try {
            return $this->cached($account, 'currency', fn () => $this->currency($account), $fresh, now()->addMinutes(15));
        } catch (AdvertisingApiException) {
            return null;
        }
    }

    private function currency(AdvertisingAccount $account): array
    {
        if ($account->platform === 'meta') {
            $result = $this->transport->meta($account, 'GET', 'act_'.$account->id, ['fields' => 'currency'])['data'];
            $code = $this->currencyCode($result['currency'] ?? null);
            $decimals = in_array($code, self::META_WHOLE_CURRENCIES, true) ? 0 : 2;

            return ['code' => $code, 'decimals' => $decimals, 'increment' => 1];
        }

        $result = $this->transport->google($account, 'googleAds:search', ['query' => 'SELECT customer.currency_code FROM customer LIMIT 1'])['data'];
        $code = $this->currencyCode(data_get($result, 'results.0.customer.currencyCode'));
        $query = "SELECT currency_constant.billable_unit_micros FROM currency_constant WHERE currency_constant.code = '{$code}' LIMIT 1";
        $result = $this->transport->google($account, 'googleAds:search', ['query' => $query])['data'];
        $increment = (int) data_get($result, 'results.0.currencyConstant.billableUnitMicros');
        if ($increment < 1 || 1_000_000 % $increment !== 0) {
            throw new AdvertisingApiException('Google Ads no devolvió una unidad válida para esta moneda.');
        }

        return ['code' => $code, 'decimals' => 6 - (strlen((string) $increment) - strlen(rtrim((string) $increment, '0'))), 'increment' => $increment];
    }

    private function currencyCode(mixed $code): string
    {
        if (! is_string($code) || ! preg_match('/^[A-Z]{3}$/D', $code)) {
            throw new AdvertisingApiException('La cuenta no devolvió una moneda válida.');
        }

        return $code;
    }

    private function metaOptions(AdvertisingAccount $account, string $edge, string $label, bool $fresh, array &$warnings): array
    {
        $key = ['adspixels' => 'pixels', 'promote_pages' => 'pages', 'adlabels' => 'labels'][$edge];
        try {
            return $this->cached($account, $edge, fn () => $this->metaEdge($account, $edge), $fresh, now()->addMinutes(2));
        } catch (AdvertisingApiException) {
            $warnings[$key] = 'No fue posible consultar '.$label.' en Meta. Recarga el formulario para volver a intentarlo.';

            return [];
        }
    }

    private function metaEdge(AdvertisingAccount $account, string $edge): array
    {
        $options = [];
        $seen = [];
        $after = null;
        do {
            $query = ['fields' => 'id,name', 'limit' => 250] + ($after === null ? [] : ['after' => $after]);
            $page = $this->transport->meta($account, 'GET', 'act_'.$account->id.'/'.$edge, $query)['data'];
            foreach ($page['data'] ?? [] as $item) {
                $id = (string) ($item['id'] ?? '');
                if (ctype_digit($id) && filled($item['name'] ?? null)) {
                    $options[$id] = $item['name'];
                }
            }
            $after = data_get($page, 'paging.next') ? data_get($page, 'paging.cursors.after') : null;
            if ($after !== null && (isset($seen[$after]) || count($seen) >= 20)) {
                throw new AdvertisingApiException('Meta no pudo completar la consulta de recursos.');
            }
            if ($after !== null) {
                $seen[$after] = true;
            }
        } while ($after !== null);
        natcasesort($options);

        return $options;
    }

    private function cached(AdvertisingAccount $account, string $kind, callable $load, bool $fresh, \DateTimeInterface $expires): array
    {
        $key = 'advertising:campaign-catalog:'.$account->customer->id.':'.$account->platform.':'.$account->id.':'.$kind;
        if ($fresh) {
            $value = $load();
            Cache::put($key, $value, $expires);

            return $value;
        }

        return Cache::remember($key, $expires, $load);
    }
}
