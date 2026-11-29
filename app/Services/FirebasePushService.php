<?php

namespace App\Services;

use Google\Client as GoogleClient;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Push obaveštenja adminima o novoj porudžbini (Firebase Cloud Messaging HTTP v1).
 *
 * - Nikad ne baca grešku pozivaocu: svaki problem se upisuje u log, porudžbina ostaje netaknuta.
 * - Pristupni OAuth token se čuva u kešu (važi 1 sat), pa se Google ne poziva za svaku porudžbinu.
 * - Tokeni uređaja koje FCM prijavi kao nevažeće (UNREGISTERED / 404) brišu se iz admin_fcm_tokens.
 * - Privatni ključ i pun token uređaja se nikad ne upisuju u log.
 */
class FirebasePushService
{
    public const ACCESS_TOKEN_CACHE_KEY = 'firebase:fcm-access-token';

    private const SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

    private const TIMEOUT_SECONDS = 5;

    public function sendNewOrderNotification(int $orderId): void
    {
        try {
            $tokens = DB::table('admin_fcm_tokens')->pluck('token');

            if ($tokens->isEmpty()) {
                Log::info('FCM: nema registrovanih uređaja admina, push nije poslat', ['order_id' => $orderId]);

                return;
            }

            $accessToken = $this->accessToken();

            if ($accessToken === null) {
                return;
            }

            foreach ($tokens as $token) {
                $this->sendToDevice((string) $token, $accessToken, $orderId);
            }
        } catch (Throwable $e) {
            Log::error('FCM: slanje push obaveštenja nije uspelo', [
                'order_id' => $orderId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * OAuth pristupni token servisnog naloga (keširan do ~5 min pre isteka).
     */
    protected function accessToken(): ?string
    {
        $cached = Cache::get(self::ACCESS_TOKEN_CACHE_KEY);

        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $credentialsPath = (string) config('services.firebase.credentials');

        if ($credentialsPath === '' || ! is_readable($credentialsPath)) {
            Log::warning('FCM: Firebase ključ servisnog naloga nije pronađen ili nije čitljiv, push nije poslat');

            return null;
        }

        $client = new GoogleClient;
        $client->setAuthConfig($credentialsPath);
        $client->addScope(self::SCOPE);

        $response = $client->fetchAccessTokenWithAssertion();

        if (empty($response['access_token'])) {
            Log::error('FCM: Google nije izdao pristupni token', [
                'error' => $response['error'] ?? null,
                'description' => $response['error_description'] ?? null,
            ]);

            return null;
        }

        $ttl = max(60, (int) ($response['expires_in'] ?? 3600) - 300);
        Cache::put(self::ACCESS_TOKEN_CACHE_KEY, $response['access_token'], $ttl);

        return (string) $response['access_token'];
    }

    private function sendToDevice(string $token, string $accessToken, int $orderId): void
    {
        $projectId = (string) config('services.firebase.project_id');

        try {
            $response = Http::withToken($accessToken)
                ->acceptJson()
                ->connectTimeout(3)
                ->timeout(self::TIMEOUT_SECONDS)
                ->post("https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send", [
                    'message' => [
                        'token' => $token,
                        'notification' => [
                            'title' => '🍜 Nova porudžbina',
                            'body' => "Stigla je nova porudžbina #{$orderId}",
                        ],
                        'data' => [
                            'order_id' => (string) $orderId,
                            'url' => '/admin/orders',
                        ],
                        'webpush' => [
                            // Isti tag kao kod prikaza u otvorenom panelu → jedna porudžbina = jedno obaveštenje
                            'notification' => [
                                'tag' => "order-{$orderId}",
                                'icon' => '/icons/icon-192.png',
                            ],
                            'fcm_options' => ['link' => url('/admin/orders')],
                        ],
                    ],
                ]);
        } catch (Throwable $e) {
            Log::error('FCM: zahtev ka Firebase-u nije uspeo', [
                'order_id' => $orderId,
                'token' => $this->maskToken($token),
                'error' => $e->getMessage(),
            ]);

            return;
        }

        if ($response->successful()) {
            return;
        }

        $errorCode = $this->fcmErrorCode((array) ($response->json() ?? []));

        Log::error('FCM: Firebase je odbio push obaveštenje', [
            'order_id' => $orderId,
            'token' => $this->maskToken($token),
            'status' => $response->status(),
            'error_code' => $errorCode,
            'message' => $response->json('error.message'),
        ]);

        // Uređaj više ne prima obaveštenja (odjavljen, obrisan browser…) → token se briše
        if ($response->status() === 404 || $errorCode === 'UNREGISTERED') {
            DB::table('admin_fcm_tokens')->where('token', $token)->delete();
        }

        // Pristupni token je istekao ili opozvan → sledeći pokušaj traži novi
        if (in_array($response->status(), [401, 403], true)) {
            Cache::forget(self::ACCESS_TOKEN_CACHE_KEY);
        }
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function fcmErrorCode(array $body): ?string
    {
        foreach ($body['error']['details'] ?? [] as $detail) {
            if (! empty($detail['errorCode'])) {
                return (string) $detail['errorCode'];
            }
        }

        return isset($body['error']['status']) ? (string) $body['error']['status'] : null;
    }

    private function maskToken(string $token): string
    {
        return '…'.substr($token, -8);
    }
}
