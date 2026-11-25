<?php

namespace App\Services\Advertising;

use App\Http\Services\GoogleAds\GoogleAdsAuthService;
use App\Models\GoogleAdsCredential;
use App\Models\MetaAccessToken;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class AdvertisingTransport
{
    public function __construct(private GoogleAdsAuthService $googleAuth) {}

    public function google(AdvertisingAccount $account, string $method, array $payload, bool $writes = false): array
    {
        $credential = GoogleAdsCredential::withoutGlobalScopes()->where('is_active', true)->latest('id')->first();
        $credential = $credential ? $this->googleAuth->ensureValidAccessToken($credential) : null;
        if (! $credential?->access_token) {
            throw new AdvertisingApiException('Configura una credencial activa de Google Ads con acceso a la cuenta.');
        }

        $manager = preg_replace('/\D/', '', (string) $credential->mcc_id);
        if ($manager === $account->id) {
            throw new AdvertisingApiException('El cliente debe estar vinculado a una cuenta publicitaria, no a una cuenta administradora.');
        }
        $headers = [];
        if ($manager !== '') {
            $headers['login-customer-id'] = $manager;
        }
        if (filled($credential->mcc_developer_token)) {
            $headers['developer-token'] = $credential->mcc_developer_token;
        }

        $version = config('advertising.google_version');
        $url = "https://googleads.googleapis.com/{$version}/customers/{$account->id}/{$method}";
        try {
            $response = Http::acceptJson()->withToken($credential->access_token)->withHeaders($headers)
                ->withoutRedirecting()->connectTimeout(5)->timeout(20)->post($url, $payload);
        } catch (ConnectionException) {
            throw $this->connectionError('Google Ads', $writes);
        }

        return $this->decode($response, 'Google Ads', $writes);
    }

    public function meta(AdvertisingAccount $account, string $method, string $path, array $payload, bool $pageToken = false): array
    {
        $credential = $pageToken ? null : $this->metaAccountToken($account);
        $token = $pageToken ? $account->page?->page_access_token : $credential?->working_token;
        if (blank($token)) {
            throw new AdvertisingApiException($pageToken ? 'La página de Meta no tiene un token de página activo.' : 'Configura un token de Meta con acceso a esta cuenta publicitaria.');
        }

        $version = config('advertising.meta_version');
        $url = "https://graph.facebook.com/{$version}/{$path}";
        try {
            $request = Http::acceptJson()->withToken($token)->withoutRedirecting()->connectTimeout(5)->timeout(20);
            $secret = $pageToken ? config('advertising.meta_page_app_secret') : $credential?->meta_app_secret;
            if (filled($secret)) {
                $payload['appsecret_proof'] = hash_hmac('sha256', $token, $secret);
            }
            $response = match ($method) {
                'GET' => $request->get($url, $payload),
                'POST' => $request->post($url, $payload),
                'DELETE' => $request->withQueryParameters($payload)->delete($url),
            };
        } catch (ConnectionException) {
            throw $this->connectionError('Meta Ads', $method !== 'GET');
        }

        return $this->decode($response, 'Meta Ads', $method !== 'GET');
    }

    private function metaAccountToken(AdvertisingAccount $account): ?MetaAccessToken
    {
        return MetaAccessToken::withoutGlobalScopes()
            ->where('is_active', true)
            ->whereIn('token_type', [MetaAccessToken::TYPE_SYSTEM_ACCESS_TOKEN, MetaAccessToken::TYPE_USER_ACCESS_TOKEN])
            ->where(fn ($query) => $query->whereNull('purpose')->orWhere('purpose', MetaAccessToken::PURPOSE_GENERAL))
            ->where(fn ($query) => $query->where('customer_id', $account->customer->id)->orWhereNull('customer_id'))
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->orderByRaw('CASE WHEN customer_id IS NULL THEN 1 ELSE 0 END')->orderByDesc('is_default')->latest('id')
            ->get()->first(fn ($record) => filled($record->working_token));
    }

    private function decode(Response $response, string $platform, bool $writes): array
    {
        $body = $response->json();
        $requestId = $response->header('request-id') ?: $response->header('x-fb-trace-id') ?: data_get($body, 'error.fbtrace_id');
        if ($response->successful() && is_array($body) && ! isset($body['error']) && ($body['success'] ?? true) !== false) {
            return ['data' => $body, 'request_id' => $requestId];
        }

        $codes = [];
        $fields = [];
        foreach (data_get($body, 'error.details', []) as $detail) {
            foreach ($detail['errors'] ?? [] as $error) {
                $codes = array_merge($codes, array_values($error['errorCode'] ?? []));
                $field = collect(data_get($error, 'location.fieldPathElements', []))->pluck('fieldName')->filter()->implode('.');
                if ($field !== '') {
                    $fields[] = $field;
                }
            }
        }
        $codes = array_values(array_filter($codes, fn ($code) => is_string($code) && preg_match('/^[A-Z0-9_]+$/D', $code)));
        $external = array_intersect($codes, ['OPERATION_NOT_PERMITTED_FOR_CAMPAIGN_TYPE', 'PROPERTY_NOT_SUPPORTED', 'CANNOT_MUTATE_VIDEO_CAMPAIGN', 'CANNOT_OPERATE_ON_VIDEO_CAMPAIGN']) !== [];
        $metaCode = array_filter([data_get($body, 'error.code'), data_get($body, 'error.error_subcode')], 'is_numeric');
        $fields = array_unique(array_filter($fields, fn ($name) => preg_match('/^[A-Za-z0-9_.]+$/D', $name)));
        $diagnostic = implode(', ', array_slice(array_unique($codes ?: $metaCode), 0, 8));
        $unknown = $writes && ($response->serverError() || $response->status() === 408 || $response->successful());
        $message = $unknown ? 'No se pudo confirmar el resultado. Revisa el estado en la plataforma antes de repetir la operación.' : "{$platform} rechazó la solicitud (HTTP {$response->status()}).";
        $message .= $diagnostic !== '' ? ' Código: '.$diagnostic.'.' : '';
        $message .= $fields !== [] ? ' Campos: '.implode(', ', array_slice($fields, 0, 5)).'.' : '';

        throw new AdvertisingApiException($message, $requestId, $unknown, $external);
    }

    private function connectionError(string $platform, bool $writes): AdvertisingApiException
    {
        return new AdvertisingApiException($writes
            ? 'No se pudo confirmar el resultado. Revisa el estado en la plataforma antes de repetir la operación.'
            : "No se pudo conectar con {$platform}.", unknown: $writes);
    }
}
