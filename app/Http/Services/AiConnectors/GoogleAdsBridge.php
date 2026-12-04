<?php

namespace App\Http\Services\AiConnectors;

use App\Http\Services\GoogleAds\GoogleAdsApiClient;
use App\Http\Services\GoogleAds\GoogleAdsAuthService;
use App\Models\GoogleAdsCredential;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;

class GoogleAdsBridge
{
    public function __construct(private GoogleAdsApiClient $ads, private GoogleAdsAuthService $auth) {}

    public function report(GoogleAdsCredential $credential, string $tool, array $args): array
    {
        $fields = ['campaign.id', 'campaign.name', 'campaign.status', 'customer.currency_code'];
        $output = ['campaign' => ['id', 'name', 'status'], 'customer' => ['currencyCode']];
        $where = "campaign.status != 'REMOVED'";
        if ($tool === 'google_performance') {
            array_push($fields, 'metrics.impressions', 'metrics.clicks', 'metrics.cost_micros', 'metrics.conversions');
            $where .= " AND segments.date BETWEEN '{$args['from']}' AND '{$args['to']}'";
            $output['metrics'] = ['impressions', 'clicks', 'costMicros', 'conversions'];
        } else {
            $fields[] = 'campaign_budget.amount_micros';
            $output['campaignBudget'] = ['amountMicros'];
        }
        $query = 'SELECT '.implode(', ', $fields).' FROM campaign WHERE '.$where.' ORDER BY campaign.id LIMIT 101';
        $chunks = $this->send($credential, 'customers/'.$args['account'].'/googleAds:searchStream', ['query' => $query]);
        $rows = collect($chunks)->flatMap(fn ($chunk) => $chunk['results'] ?? [])->values()->all();
        $filtered = [];
        foreach (array_slice($rows, 0, 100) as $row) {
            $item = [];
            foreach ($output as $key => $keys) {
                $item[$key] = Arr::only($row[$key] ?? [], $keys);
            }
            $filtered[] = $item;
        }

        return ['rows' => $filtered, 'truncated' => count($rows) > 100];
    }

    public function prepare(GoogleAdsCredential $credential, string $tool, array $args): array
    {
        $customer = 'customers/'.$args['account'];
        [$resource, $operation] = match ($tool) {
            'google_create_asset' => ['assets', ['create' => ['type' => 'TEXT', 'textAsset' => ['text' => $args['text']]]]],
            'google_create_label' => ['labels', ['create' => ['name' => $args['name']]]],
            'google_rename_label' => ['labels', ['update' => ['resourceName' => $customer.'/labels/'.$args['label_id'], 'name' => $args['name']], 'updateMask' => 'name']],
            'google_apply_label' => ['campaignLabels', ['create' => ['campaign' => $customer.'/campaigns/'.$args['campaign_id'],
                'label' => $customer.'/labels/'.$args['label_id']]]],
            default => throw new \LogicException('Acción de Google desconocida.'),
        };
        $plan = ['path' => $customer.'/'.$resource.':mutate', 'body' => ['operations' => [$operation]], 'context' => []];
        $this->send($credential, $plan['path'], $plan['body'] + ['validateOnly' => true]);

        return $plan;
    }

    public function execute(GoogleAdsCredential $credential, array $plan): array
    {
        $result = $this->send($credential, $plan['path'], $plan['body'] + ['validateOnly' => false]);
        $name = data_get($result, 'results.0.resourceName');
        if (! is_string($name) || $name === '') {
            throw new \RuntimeException('Resultado del cambio sin confirmar.');
        }

        return ['resource' => $name];
    }

    private function send(GoogleAdsCredential $credential, string $path, array $body): array
    {
        $credential = $this->auth->ensureValidAccessToken($credential);
        if (! $credential?->access_token) {
            throw new PlatformAccessDenied('La credencial vinculada de Google requiere renovación.');
        }
        $headers = array_filter(['developer-token' => $credential->mcc_developer_token,
            'login-customer-id' => $this->ads->normalizeCustomerId($credential->mcc_id)]);
        $response = Http::withToken($credential->access_token)->withHeaders($headers)
            ->withoutRedirecting()->timeout(20)->post('https://googleads.googleapis.com/v24/'.$path, $body);
        if (in_array($response->status(), [401, 403], true)) {
            throw new PlatformAccessDenied('Google denegó el acceso de esta credencial al recurso.');
        }
        if ($response->clientError() && $response->status() !== 408) {
            throw new \DomainException('Google rechazó la operación. Comprueba los permisos y los recursos de la cuenta.');
        }
        if (! $response->successful() || ! is_array($response->json())) {
            throw new \RuntimeException('Sin respuesta concluyente de Google Ads.');
        }

        return $response->json();
    }
}
