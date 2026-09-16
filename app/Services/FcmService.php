<?php

namespace App\Services;

use App\Models\DeviceToken;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Sends push notifications through Firebase Cloud Messaging's HTTP v1 API.
 *
 * Auth is done with a Google service-account (OAuth2 JWT bearer flow) signed
 * with plain openssl, so this needs no extra composer package.
 *
 * Required .env values:
 *   FCM_PROJECT_ID=your-firebase-project-id
 *   FCM_CREDENTIALS=storage/app/firebase/service-account.json
 */
class FcmService
{
    protected string $cacheKey = 'fcm:access_token';

    public function enabled(): bool
    {
        return (bool) config('services.fcm.project_id')
            && (bool) config('services.fcm.credentials')
            && is_file(config('services.fcm.credentials'));
    }

    public function sendToUser(int $userId, string $title, string $body, array $data = []): void
    {
        if (!$this->enabled()) {
            return;
        }

        DeviceToken::query()
            ->where('user_id', $userId)
            ->get(['id', 'token'])
            ->each(function (DeviceToken $deviceToken) use ($title, $body, $data) {
                $this->sendToToken($deviceToken, $title, $body, $data);
            });
    }

    protected function sendToToken(DeviceToken $deviceToken, string $title, string $body, array $data): void
    {
        $accessToken = $this->accessToken();

        if (!$accessToken) {
            return;
        }

        $projectId = config('services.fcm.project_id');

        $response = Http::withToken($accessToken)->post(
            "https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send",
            [
                'message' => [
                    'token' => $deviceToken->token,
                    'notification' => [
                        'title' => $title,
                        'body' => $body,
                    ],
                    'data' => array_map('strval', $data),
                    'android' => [
                        'priority' => 'high',
                        'notification' => [
                            'channel_id' => 'dreamers_default',
                        ],
                    ],
                    'apns' => [
                        'payload' => [
                            'aps' => [
                                'sound' => 'default',
                            ],
                        ],
                    ],
                ],
            ]
        );

        if ($response->successful()) {
            $deviceToken->update(['last_used_at' => now()]);

            return;
        }

        $errorStatus = (string) $response->json('error.status');

        // Token no longer valid on FCM's side (uninstalled app, expired, etc).
        if (in_array($errorStatus, ['NOT_FOUND', 'UNREGISTERED', 'INVALID_ARGUMENT'], true)) {
            $deviceToken->delete();
        }

        Log::warning('FCM push failed', [
            'device_token_id' => $deviceToken->id,
            'status' => $response->status(),
            'body' => $response->body(),
        ]);
    }

    protected function accessToken(): ?string
    {
        return Cache::remember($this->cacheKey, now()->addMinutes(50), function () {
            $credentials = json_decode(
                (string) file_get_contents(config('services.fcm.credentials')),
                true
            );

            if (!is_array($credentials) || empty($credentials['client_email']) || empty($credentials['private_key'])) {
                Log::warning('FCM service-account credentials file is invalid.');

                return null;
            }

            $now = time();

            $header = $this->base64UrlEncode((string) json_encode([
                'alg' => 'RS256',
                'typ' => 'JWT',
            ]));

            $claims = $this->base64UrlEncode((string) json_encode([
                'iss' => $credentials['client_email'],
                'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
                'aud' => 'https://oauth2.googleapis.com/token',
                'iat' => $now,
                'exp' => $now + 3600,
            ]));

            $signingInput = "{$header}.{$claims}";

            $signature = '';

            openssl_sign(
                $signingInput,
                $signature,
                $credentials['private_key'],
                'sha256WithRSAEncryption'
            );

            $jwt = $signingInput.'.'.$this->base64UrlEncode($signature);

            $response = Http::asForm()->post('https://oauth2.googleapis.com/token', [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $jwt,
            ]);

            if (!$response->successful()) {
                Log::warning('FCM OAuth2 token request failed', [
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);

                return null;
            }

            return $response->json('access_token');
        });
    }

    protected function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
