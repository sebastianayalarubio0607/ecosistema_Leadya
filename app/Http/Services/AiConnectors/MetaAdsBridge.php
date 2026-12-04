<?php

namespace App\Http\Services\AiConnectors;

use App\Models\MetaAccessToken;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;

class MetaAdsBridge
{
    private const EDGES = ['campaign' => 'campaigns', 'adset' => 'adsets', 'ad' => 'ads'];

    private const TYPE_FIELDS = ['campaign' => 'objective', 'adset' => 'optimization_goal', 'ad' => 'adset_id'];

    private function request(MetaAccessToken $credential)
    {
        $version = config('services.meta.graph_version', 'v26.0');

        return Http::baseUrl("https://graph.facebook.com/{$version}/")->withToken($credential->working_token)
            ->withoutRedirecting()->acceptJson()->timeout(20);
    }

    private function read(MetaAccessToken $credential, string $path, array $query): array
    {
        $response = $this->request($credential)->get($path, $query);
        $this->checkAccess($response);
        if (! $response->successful() || ! is_array($response->json()) || $response->json('error')) {
            throw new \DomainException('Meta rechazó la consulta. Revisa los permisos y el acceso de la credencial al recurso.');
        }

        return $response->json();
    }

    public function report(MetaAccessToken $credential, string $tool, array $args): array
    {
        $root = 'act_'.$args['account'];
        if ($tool === 'meta_campaigns') {
            $fields = ['id', 'name', 'status', 'effective_status'];
            $path = $root.'/'.self::EDGES[$args['level']];
            $query = [];
        } else {
            $fields = ['campaign_id', 'campaign_name', 'account_currency', 'spend', 'impressions', 'clicks', 'date_start', 'date_stop'];
            $path = $root.'/insights';
            $query = ['level' => 'campaign', 'time_range' => json_encode(['since' => $args['from'], 'until' => $args['to']])];
        }
        $page = $this->read($credential, $path, $query + ['fields' => implode(',', $fields), 'limit' => 100]);

        return ['rows' => array_map(fn ($row) => Arr::only($row, $fields), $page['data'] ?? []),
            'truncated' => ! empty($page['paging']['next'])];
    }

    private function entity(MetaAccessToken $credential, string $account, string $id, string $fields): array
    {
        $row = $this->read($credential, $id, ['fields' => 'id,account_id,'.$fields]);
        if ((string) ($row['account_id'] ?? '') !== $account || (string) ($row['id'] ?? '') !== $id) {
            throw new \DomainException('El recurso no pertenece a la cuenta vinculada.');
        }

        return $row;
    }

    public function prepare(MetaAccessToken $credential, string $tool, array $args): array
    {
        $account = $args['account'];
        $root = 'act_'.$account;
        $context = [];
        switch ($tool) {
            case 'meta_create_campaign':
                $path = $root.'/campaigns';
                $body = ['name' => $args['name'], 'objective' => 'OUTCOME_TRAFFIC', 'status' => 'PAUSED',
                    'special_ad_categories' => '[]', 'is_adset_budget_sharing_enabled' => 'false'];
                break;
            case 'meta_create_ad':
            case 'meta_edit_ad':
                $this->entity($credential, $account, $args['creative_id'], 'name');
                $body = ['creative' => json_encode(['creative_id' => $args['creative_id']])];
                if ($tool === 'meta_create_ad') {
                    $this->entity($credential, $account, $args['adset_id'], 'optimization_goal');
                    $path = $root.'/ads';
                    $body += ['adset_id' => $args['adset_id'], 'name' => $args['name'], 'status' => 'PAUSED'];
                } else {
                    $path = $args['ad_id'];
                    $ad = $this->entity($credential, $account, $path, 'name,adset_id,creative{id}');
                    $context = ['anuncio' => $ad['name'], 'creativo_actual' => data_get($ad, 'creative.id')];
                }
                break;
            case 'meta_activate':
                $path = $args['entity_id'];
                $entity = $this->entity($credential, $account, $path, 'name,status,'.self::TYPE_FIELDS[$args['level']]);
                if (($entity['status'] ?? '') !== 'PAUSED' || ! isset($entity[self::TYPE_FIELDS[$args['level']]])) {
                    throw new \DomainException('Solo se pueden activar entidades pausadas del tipo seleccionado.');
                }
                $context = ['entidad' => $entity['name'], 'estado' => 'PAUSED → ACTIVE. Puede iniciar gasto.'];
                $body = ['status' => 'ACTIVE'];
                break;
            case 'meta_budget':
                $path = $args['campaign_id'];
                $campaign = $this->entity($credential, $account, $path, 'name,objective,daily_budget');
                if (empty($campaign['daily_budget']) || ! ctype_digit((string) $campaign['daily_budget'])) {
                    throw new \DomainException('La campaña debe tener un presupuesto diario propio.');
                }
                $currency = $this->read($credential, $root, ['fields' => 'currency'])['currency'] ?? '';
                $offset = $this->offset($currency);
                [$whole, $fraction] = array_pad(explode('.', $args['amount']), 2, '');
                $cents = (int) str_pad($fraction, 2, '0');
                if ($offset === 1 && $cents !== 0) {
                    throw new \DomainException('Esta moneda requiere un importe entero.');
                }
                $body = ['daily_budget' => (int) $whole * $offset + $cents];
                $context = ['campaña' => $campaign['name'], 'moneda' => $currency,
                    'presupuesto_diario_actual' => number_format((int) $campaign['daily_budget'] / $offset, $offset === 1 ? 0 : 2, '.', ''),
                    'presupuesto_diario_propuesto' => $args['amount']];
                break;
            default:
                throw new \LogicException('Acción de Meta desconocida.');
        }

        return compact('path', 'body', 'context');
    }

    private function offset(string $currency): int
    {
        // Offsets de Marketing API. Una moneda desconocida exige revisar la conversión.
        if (in_array($currency, explode(' ', 'CLP COP CRC HUF ISK IDR JPY KRW PYG TWD VND'), true)) {
            return 1;
        }
        if (in_array($currency, explode(' ', 'DZD ARS AUD BHD BDT BOB BGN BRL GBP CAD CNY HRK CZK DKK EGP EUR GTQ HNL HKD INR ILS JOD KES LVL LTL MOP MYR MXN NZD NIO NGN NOK PKR PEN PHP PLN QAR RON RUB SAR RSD SGD SKK ZAR SEK CHF THB TRY AED UAH USD UYU VEF FBZ VES'), true)) {
            return 100;
        }
        throw new \DomainException('Moneda sin conversión de presupuesto verificada.');
    }

    private function checkAccess(\Illuminate\Http\Client\Response $response): void
    {
        $code = (int) $response->json('error.code', 0);
        if (in_array($response->status(), [401, 403], true) || in_array($code, [10, 190], true) || ($code >= 200 && $code < 300)) {
            throw new PlatformAccessDenied('Meta denegó el acceso de esta credencial al recurso.');
        }
    }

    public function execute(MetaAccessToken $credential, array $plan): array
    {
        $response = $this->request($credential)->asForm()->post($plan['path'], $plan['body']);
        $this->checkAccess($response);
        if ($response->clientError() && $response->status() !== 408) {
            throw new \DomainException('Meta rechazó el cambio. Comprueba los permisos y los datos de la cuenta.');
        }
        if (! $response->successful() || (! $response->json('id') && $response->json('success') !== true)) {
            throw new \RuntimeException('Resultado del cambio sin confirmar.');
        }

        return ['id' => (string) ($response->json('id') ?? $plan['path'])];
    }
}
