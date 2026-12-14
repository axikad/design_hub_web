<?php

namespace App\Services;

use App\Models\SiteSetting;
use App\Models\UserDeviceToken;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class FirebaseNotificationService
{
    /**
     * @param  array<string, string>  $data
     * @return array{sent: bool, invalidToken: bool, error: string|null}
     */
    public function send(UserDeviceToken $deviceToken, string $title, string $body, array $data = []): array
    {
        $settings = SiteSetting::current();
        $credentials = $settings->firebase_service_account;

        if (! $settings->firebase_notifications_enabled || ! is_array($credentials)) {
            throw new RuntimeException('Firebase notifications are not configured and enabled.');
        }

        $projectId = (string) ($credentials['project_id'] ?? $settings->firebase_project_id ?? '');
        if ($projectId === '') {
            throw new RuntimeException('The Firebase service account does not contain a project ID.');
        }

        $response = Http::withToken($this->accessToken($credentials))
            ->acceptJson()
            ->timeout(20)
            ->post("https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send", [
                'message' => [
                    'token' => $deviceToken->fcm_token,
                    'notification' => [
                        'title' => $title,
                        'body' => $body,
                    ],
                    'data' => collect($data)
                        ->filter(fn ($value) => $value !== null && $value !== '')
                        ->map(fn ($value) => (string) $value)
                        ->all(),
                    'android' => [
                        'priority' => 'high',
                        'notification' => ['sound' => 'default'],
                    ],
                    'apns' => [
                        'payload' => ['aps' => ['sound' => 'default']],
                    ],
                ],
            ]);

        if ($response->successful()) {
            return ['sent' => true, 'invalidToken' => false, 'error' => null];
        }

        $invalidToken = $this->isInvalidToken($response);
        if ($invalidToken) {
            $deviceToken->delete();
        }

        return [
            'sent' => false,
            'invalidToken' => $invalidToken,
            'error' => $this->firebaseError($response),
        ];
    }

    /** @param array<string, mixed> $credentials */
    private function accessToken(array $credentials): string
    {
        foreach (['client_email', 'private_key', 'token_uri'] as $field) {
            if (blank($credentials[$field] ?? null)) {
                throw new RuntimeException("The Firebase service account is missing {$field}.");
            }
        }

        $cacheKey = 'firebase.oauth.'.hash('sha256', (string) $credentials['client_email']);

        return Cache::remember($cacheKey, now()->addMinutes(50), function () use ($credentials): string {
            $issuedAt = time();
            $header = $this->base64Url(json_encode(['alg' => 'RS256', 'typ' => 'JWT'], JSON_THROW_ON_ERROR));
            $claims = $this->base64Url(json_encode([
                'iss' => $credentials['client_email'],
                'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
                'aud' => $credentials['token_uri'],
                'iat' => $issuedAt,
                'exp' => $issuedAt + 3600,
            ], JSON_THROW_ON_ERROR));

            $unsignedToken = $header.'.'.$claims;
            $signed = openssl_sign($unsignedToken, $signature, $credentials['private_key'], OPENSSL_ALGO_SHA256);
            if (! $signed) {
                throw new RuntimeException('The Firebase service-account private key could not be read.');
            }

            $response = Http::asForm()->timeout(20)->post($credentials['token_uri'], [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $unsignedToken.'.'.$this->base64Url($signature),
            ]);

            if ($response->failed() || blank($response->json('access_token'))) {
                throw new RuntimeException('Firebase authentication failed. Check the uploaded service-account JSON.');
            }

            return (string) $response->json('access_token');
        });
    }

    private function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private function isInvalidToken(Response $response): bool
    {
        $status = strtoupper((string) $response->json('error.status'));
        $codes = collect($response->json('error.details', []))->pluck('errorCode')->map(fn ($code) => strtoupper((string) $code));

        return $status === 'UNREGISTERED' || $codes->contains('UNREGISTERED');
    }

    private function firebaseError(Response $response): string
    {
        return (string) ($response->json('error.message') ?: 'Firebase could not send this notification.');
    }
}
