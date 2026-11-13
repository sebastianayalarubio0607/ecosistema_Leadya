<?php

namespace App\Http\Services\GoogleAnalytics;

use App\Models\GoogleAdsCredential;
use App\Models\GoogleAnalyticsProperty;
use App\Models\GoogleTagManagerContainer;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class GoogleAnalyticsConnectionService
{
    private const TAG_MANAGER_REQUEST_INTERVAL_MICROSECONDS = 4_100_000;

    private ?float $lastTagManagerRequestAt = null;

    public const REQUIRED_SCOPES = [
        'https://www.googleapis.com/auth/analytics.readonly',
        'https://www.googleapis.com/auth/tagmanager.readonly',
    ];

    public function accessToken(bool $forceRefresh = false): string
    {
        $credential = $this->activeCredential();
        if (! $forceRefresh
            && $credential->google_analytics_access_token
            && $credential->google_analytics_access_token_expires_at?->isFuture()) {
            return $credential->google_analytics_access_token;
        }

        if (! $credential->refresh_token) {
            throw new RuntimeException('Configura el Refresh Token compartido de Google Ads, Analytics y Tag Manager en las credenciales de Google Ads.');
        }

        $response = Http::asForm()->timeout(30)->post('https://oauth2.googleapis.com/token', [
            'client_id' => $credential->client_id,
            'client_secret' => $credential->client_secret,
            'refresh_token' => $credential->refresh_token,
            'grant_type' => 'refresh_token',
        ]);

        if (! $response->successful() || ! $response->json('access_token')) {
            $oauthError = (string) $response->json('error', 'unknown_error');
            $oauthDescription = trim((string) $response->json('error_description', ''));
            Log::warning('Google Analytics OAuth token refresh failed.', [
                'status' => $response->status(),
                'oauth_error' => $oauthError,
                'oauth_description' => mb_substr($oauthDescription, 0, 500),
            ]);
            throw new RuntimeException('Google OAuth rechazó el Refresh Token (HTTP '.$response->status().', '.$oauthError.')'.($oauthDescription !== '' ? ': '.$oauthDescription : '.'));
        }

        $credential->forceFill([
            'google_analytics_access_token' => $response->json('access_token'),
            'google_analytics_access_token_expires_at' => now()->addSeconds((int) $response->json('expires_in', 3600)),
        ])->save();

        return (string) $credential->fresh()->google_analytics_access_token;
    }

    /** Discover every GA4 property and GTM container visible to the authorized Google account. */
    public function syncAssets(): array
    {
        // Re-exchange the refresh token during sync so newly granted OAuth scopes
        // are reflected immediately instead of reusing a cached token with old scopes.
        $accessToken = $this->accessToken(forceRefresh: true);
        $seenAt = now();
        $propertyCount = 0;
        $containerCount = 0;

        foreach ($this->paginatedGet('https://analyticsadmin.googleapis.com/v1beta/accountSummaries', $accessToken, 'accountSummaries', 200) as $summary) {
            foreach (($summary['propertySummaries'] ?? []) as $property) {
                $propertyId = (string) last(explode('/', (string) ($property['property'] ?? '')));
                if ($propertyId === '') {
                    continue;
                }
                GoogleAnalyticsProperty::withoutGlobalScopes()->updateOrCreate(
                    ['google_property_id' => $propertyId],
                    [
                        'google_account_id' => (string) last(explode('/', (string) ($summary['account'] ?? ''))),
                        'display_name' => (string) ($property['displayName'] ?? 'Propiedad '.$propertyId),
                        'currency_code' => $property['currencyCode'] ?? null,
                        'time_zone' => $property['timeZone'] ?? null,
                        'parent_account_name' => $summary['displayName'] ?? null,
                        'last_seen_at' => $seenAt,
                    ]
                );
                $propertyCount++;
            }
        }

        foreach ($this->paginatedGet('https://tagmanager.googleapis.com/tagmanager/v2/accounts', $accessToken, 'account') as $account) {
            $accountId = (string) ($account['accountId'] ?? '');
            if ($accountId === '') {
                continue;
            }
            $containers = $this->paginatedGet(
                'https://tagmanager.googleapis.com/tagmanager/v2/accounts/'.$accountId.'/containers',
                $accessToken,
                'container'
            );

            foreach ($containers as $container) {
                $containerId = (string) ($container['containerId'] ?? '');
                if ($containerId === '') {
                    continue;
                }
                GoogleTagManagerContainer::withoutGlobalScopes()->updateOrCreate(
                    ['google_container_id' => $containerId],
                    [
                        'google_account_id' => $accountId,
                        'display_name' => (string) ($container['name'] ?? 'Contenedor '.$containerId),
                        'public_container_id' => $container['publicId'] ?? null,
                        'domains' => $container['domainName'] ?? [],
                        'usage_context' => isset($container['usageContext'][0]) ? (string) $container['usageContext'][0] : null,
                        'last_seen_at' => $seenAt,
                    ]
                );
                $containerCount++;
            }
        }

        $credential = $this->activeCredential();
        $credential->forceFill(['google_analytics_last_synced_at' => $seenAt])->save();

        return ['properties' => $propertyCount, 'containers' => $containerCount];
    }

    public function lastSyncedAt(): mixed
    {
        return $this->activeCredential()->google_analytics_last_synced_at;
    }

    private function paginatedGet(string $url, string $accessToken, string $collectionKey, ?int $pageSize = null): array
    {
        $results = [];
        $pageToken = null;
        do {
            $quotaRetries = 0;
            do {
                $this->waitForTagManagerQuota($url);
                $response = Http::withToken($accessToken)->timeout(45)
                    ->get($url, array_filter([
                        'pageSize' => $pageSize,
                        'pageToken' => $pageToken,
                    ], fn ($value) => $value !== null));

                if ($response->successful() || ! $this->isQuotaExceeded($response) || $quotaRetries >= 3) {
                    break;
                }

                $retryAfter = (float) $response->header('Retry-After', 0);
                $backoff = min(32, (2 ** $quotaRetries) + (random_int(0, 1000) / 1000));
                $delay = max($retryAfter, $backoff);
                Log::notice('Google Tag Manager quota exceeded; retrying with backoff.', [
                    'status' => $response->status(),
                    'attempt' => $quotaRetries + 1,
                    'delay_seconds' => $delay,
                ]);
                usleep((int) ($delay * 1_000_000));
                $quotaRetries++;
            } while (true);

            if (! $response->successful()) {
                $apiHost = (string) parse_url($url, PHP_URL_HOST);
                $googleError = trim((string) $response->json('error.message', ''));
                $googleStatus = trim((string) $response->json('error.status', ''));
                Log::warning('Google reporting asset discovery request failed.', [
                    'api' => $apiHost,
                    'status' => $response->status(),
                    'google_status' => $googleStatus,
                    'google_message' => mb_substr($googleError, 0, 500),
                ]);
                $details = $googleError !== '' ? ': '.$googleError : '.';
                if ($this->isQuotaExceeded($response)) {
                    $details .= ' Espera hasta 100 segundos antes de volver a sincronizar; GTM aplica la cuota en una ventana móvil.';
                }
                throw new RuntimeException($apiHost.' rechazó la consulta (HTTP '.$response->status().($googleStatus !== '' ? ', '.$googleStatus : '').')'.$details);
            }

            $results = array_merge($results, (array) $response->json($collectionKey, []));
            $pageToken = $response->json('nextPageToken');
        } while ($pageToken);

        return $results;
    }

    private function waitForTagManagerQuota(string $url): void
    {
        if (parse_url($url, PHP_URL_HOST) !== 'tagmanager.googleapis.com') {
            return;
        }

        if ($this->lastTagManagerRequestAt !== null) {
            $elapsed = microtime(true) - $this->lastTagManagerRequestAt;
            $remaining = (self::TAG_MANAGER_REQUEST_INTERVAL_MICROSECONDS / 1_000_000) - $elapsed;
            if ($remaining > 0) {
                usleep((int) ($remaining * 1_000_000));
            }
        }

        $this->lastTagManagerRequestAt = microtime(true);
    }

    private function isQuotaExceeded($response): bool
    {
        $status = (string) $response->json('error.status', '');
        $message = strtolower((string) $response->json('error.message', ''));

        return $response->status() === 429
            || $status === 'RESOURCE_EXHAUSTED'
            || str_contains($message, 'quota')
            || str_contains($message, 'rate limit');
    }

    private function activeCredential(): GoogleAdsCredential
    {
        $credential = GoogleAdsCredential::withoutGlobalScopes()
            ->where('is_active', true)
            ->orderByDesc('id')
            ->first();

        if (! $credential?->client_id || ! $credential?->client_secret) {
            throw new RuntimeException('Configura primero el Client ID y el Client Secret de Google Ads.');
        }
        if (! $credential->refresh_token) {
            throw new RuntimeException('Configura el Refresh Token compartido de Google Ads, Analytics y Tag Manager en las credenciales de Google Ads.');
        }

        return $credential;
    }
}
