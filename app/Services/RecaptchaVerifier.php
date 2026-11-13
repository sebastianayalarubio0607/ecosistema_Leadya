<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Throwable;

class RecaptchaVerifier
{
    public function verify(string $token, ?string $ipAddress = null): bool
    {
        $secretKey = (string) config('services.recaptcha.secret_key');

        if ($token === '' || $secretKey === '') {
            return false;
        }

        try {
            $response = Http::asForm()
                ->connectTimeout(3)
                ->timeout(6)
                ->post(config('services.recaptcha.verify_url'), array_filter([
                    'secret' => $secretKey,
                    'response' => $token,
                    'remoteip' => $ipAddress,
                ], static fn ($value): bool => $value !== null && $value !== ''));
        } catch (Throwable) {
            return false;
        }

        if (! $response->successful()) {
            return false;
        }

        $result = $response->json();
        $allowedHosts = config('services.recaptcha.allowed_hosts', []);
        $hostname = strtolower((string) data_get($result, 'hostname', ''));

        return data_get($result, 'success') === true
            && data_get($result, 'action') === 'login'
            && (float) data_get($result, 'score', 0) >= (float) config('services.recaptcha.minimum_score', 0.5)
            && $hostname !== ''
            && in_array($hostname, $allowedHosts, true);
    }
}
