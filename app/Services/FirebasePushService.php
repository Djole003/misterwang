<?php

namespace App\Services;

use App\Models\Order;
use Carbon\Carbon;
use Google\Client as GoogleClient;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Push obaveštenja (Firebase Cloud Messaging HTTP v1):
 * - adminima o novoj porudžbini (tokeni u admin_fcm_tokens),
 * - kupcima kada je porudžbina prihvaćena ili odbijena (tokeni u customer_push_tokens).
 *
 * - Nikad ne baca grešku pozivaocu: svaki problem se upisuje u log, porudžbina ostaje netaknuta.
 * - Pristupni OAuth token se čuva u kešu (važi 1 sat), pa se Google ne poziva za svaku poruku.
 * - Tokeni uređaja koje FCM prijavi kao nevažeće (UNREGISTERED / 404) brišu se iz odgovarajuće tabele.
 * - Privatni ključ i pun token uređaja se nikad ne upisuju u log.
 */
class FirebasePushService
{
    public const ACCESS_TOKEN_CACHE_KEY = 'firebase:fcm-access-token';

    private const SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

    private const TIMEOUT_SECONDS = 5;

    private const ADMIN_TOKENS_TABLE = 'admin_fcm_tokens';

    private const CUSTOMER_TOKENS_TABLE = 'customer_push_tokens';

    /**
     * Adminima: stigla je nova porudžbina.
     */
    public function sendNewOrderNotification(int $orderId): void
    {
        $this->sendSafely($orderId, function () use ($orderId) {
            $tokens = DB::table(self::ADMIN_TOKENS_TABLE)->pluck('token');

            if ($tokens->isEmpty()) {
                Log::info('FCM: nema registrovanih uređaja admina, push nije poslat', ['order_id' => $orderId]);

                return;
            }

            $this->sendToTokens($tokens, self::ADMIN_TOKENS_TABLE, $orderId, [
                'title' => '🍜 Nova porudžbina',
                'body' => "Stigla je nova porudžbina #{$orderId}",
                'url' => '/admin/orders',
                'tag' => "order-{$orderId}",
            ]);
        });
    }

    /**
     * Kupcu: restoran je prihvatio porudžbinu (sa procenjenim vremenom koje je restoran dao).
     */
    public function notifyCustomerOrderAccepted(Order $order): void
    {
        $this->sendSafely((int) $order->id, function () use ($order) {
            $readyAt = $order->ready_at ? Carbon::parse($order->ready_at) : null;
            $isDelivery = $order->order_type === 'delivery';

            // Dostava: vreme dolaska je poznato tek kad restoran klikne "Spremno za dostavu" (posebno obaveštenje)
            $body = match (true) {
                $isDelivery => 'Priprema je počela.',
                $readyAt !== null => 'Priprema je počela. Spremna za preuzimanje oko '.$readyAt->format('H:i').'.',
                default => 'Restoran je prihvatio vašu porudžbinu.',
            };

            $this->sendToCustomer($order, '✅ Porudžbina #'.$order->id.' je prihvaćena', $body);
        });
    }

    /**
     * Kupcu: porudžbina za dostavu je krenula (posle "Spremno za dostavu").
     * Vreme je ready_at koje se upisuje u tom koraku: trenutak klika + vreme dostave koje je restoran izabrao.
     */
    public function notifyCustomerOrderOnTheWay(Order $order): void
    {
        $this->sendSafely((int) $order->id, function () use ($order) {
            if ($order->order_type !== 'delivery' || $order->status !== 'dostavlja_se' || ! $order->ready_at) {
                return;
            }

            $this->sendToCustomer(
                $order,
                '🚚 Porudžbina #'.$order->id.' je na putu',
                'Očekivana dostava oko '.Carbon::parse($order->ready_at)->format('H:i').'.'
            );
        });
    }

    /**
     * Kupcu: restoran je odbio porudžbinu (sa razlogom).
     */
    public function notifyCustomerOrderRejected(Order $order): void
    {
        $this->sendSafely((int) $order->id, function () use ($order) {
            $reason = trim((string) $order->rejection_reason);

            $this->sendToCustomer(
                $order,
                '❌ Porudžbina #'.$order->id.' je odbijena',
                $reason !== '' ? 'Razlog: '.$reason : 'Restoran trenutno ne može da prihvati porudžbinu.'
            );
        });
    }

    /**
     * Tokeni kupca za porudžbinu: uređaji registrovani za tu porudžbinu i, za prijavljenog kupca,
     * svi njegovi uređaji (važe i za buduće porudžbine).
     */
    public function customerTokens(Order $order): Collection
    {
        return DB::table(self::CUSTOMER_TOKENS_TABLE)
            ->where(function ($query) use ($order) {
                $query->where('order_id', $order->id);

                if ($order->user_id) {
                    $query->orWhere('user_id', $order->user_id);
                }
            })
            ->pluck('token')
            ->unique()
            ->values();
    }

    private function sendToCustomer(Order $order, string $title, string $body): void
    {
        $tokens = $this->customerTokens($order);

        if ($tokens->isEmpty()) {
            return;
        }

        // Prijavljeni kupac vidi porudžbinu u "Moje porudžbine"; gost (bez naloga) dolazi na stranicu za poručivanje
        $this->sendToTokens($tokens, self::CUSTOMER_TOKENS_TABLE, (int) $order->id, [
            'title' => $title,
            'body' => $body,
            'url' => $order->user_id ? '/profile/orders' : '/pocetna',
            'tag' => 'customer-order-'.$order->id,
        ]);
    }

    /**
     * @param  array{title: string, body: string, url: string, tag: string}  $message
     */
    private function sendToTokens(Collection $tokens, string $table, int $orderId, array $message): void
    {
        $accessToken = $this->accessToken();

        if ($accessToken === null) {
            return;
        }

        foreach ($tokens as $token) {
            $this->sendToDevice((string) $token, $accessToken, $table, $orderId, $message);
        }
    }

    private function sendSafely(int $orderId, callable $callback): void
    {
        try {
            $callback();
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

    /**
     * @param  array{title: string, body: string, url: string, tag: string}  $message
     */
    private function sendToDevice(string $token, string $accessToken, string $table, int $orderId, array $message): void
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
                            'title' => $message['title'],
                            'body' => $message['body'],
                        ],
                        'data' => [
                            'order_id' => (string) $orderId,
                            'url' => $message['url'],
                        ],
                        'webpush' => [
                            // Isti tag kao kod prikaza na otvorenoj stranici → jedna porudžbina = jedno obaveštenje
                            'notification' => [
                                'tag' => $message['tag'],
                                'icon' => '/icons/icon-192.png',
                            ],
                            'fcm_options' => ['link' => url($message['url'])],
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
            DB::table($table)->where('token', $token)->delete();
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
