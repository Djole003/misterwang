<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\RadnoVreme;
use App\Models\Restaurant;
use App\Models\RestaurantProductStatus;
use App\Models\User;
use App\Services\FirebasePushService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * Firebase push adminima: slanje, obrada grešaka, nevažeći tokeni, registracija uređaja
 * i nezavisnost kreiranja porudžbine od push-a.
 */
class FirebasePushTest extends TestCase
{
    use \Illuminate\Foundation\Testing\RefreshDatabase;

    private const FCM_URL = 'https://fcm.googleapis.com/v1/projects/mister-wang-7a3ba/messages:send';

    private Restaurant $restaurant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->restaurant = Restaurant::create(['name' => 'Miljakovac', 'slug' => 'miljakovac', 'is_active' => true]);
        config(['services.firebase.project_id' => 'mister-wang-7a3ba']);
    }

    public function test_nothing_is_sent_when_no_admin_device_is_registered(): void
    {
        Http::fake();
        Log::spy();

        app(FirebasePushService::class)->sendNewOrderNotification(15);

        Http::assertNothingSent();
        Log::shouldHaveReceived('info')->withArgs(fn ($message) => str_contains($message, 'nema registrovanih uređaja'))->once();
    }

    public function test_missing_service_account_key_is_logged_and_nothing_is_sent(): void
    {
        $this->registerToken('token-uredjaja-1234567890-abcdef');
        config(['services.firebase.credentials' => storage_path('app/ne-postoji-firebase.json')]);
        Http::fake();
        Log::spy();

        app(FirebasePushService::class)->sendNewOrderNotification(15);

        Http::assertNothingSent();
        Log::shouldHaveReceived('warning')->withArgs(fn ($message) => str_contains($message, 'ključ servisnog naloga nije pronađen'))->once();
    }

    public function test_notification_is_sent_to_every_registered_device_with_cached_access_token(): void
    {
        $this->registerToken('token-uredjaja-1234567890-aaaaaa');
        $this->registerToken('token-uredjaja-1234567890-bbbbbb');
        Cache::put(FirebasePushService::ACCESS_TOKEN_CACHE_KEY, 'pristupni-token', 600);
        Http::fake([self::FCM_URL => Http::response(['name' => 'projects/x/messages/1'])]);

        app(FirebasePushService::class)->sendNewOrderNotification(42);

        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request) => $request->url() === self::FCM_URL
            && $request->hasHeader('Authorization', 'Bearer pristupni-token')
            && $request['message']['token'] === 'token-uredjaja-1234567890-aaaaaa'
            && $request['message']['notification']['body'] === 'Stigla je nova porudžbina #42'
            && $request['message']['data']['url'] === '/admin/orders'
            && $request['message']['data']['order_id'] === '42'
            // Isti tag kao kod prikaza u otvorenom panelu → bez duplih obaveštenja za istu porudžbinu
            && $request['message']['webpush']['notification']['tag'] === 'order-42'
            && str_ends_with($request['message']['webpush']['fcm_options']['link'], '/admin/orders'));
    }

    public function test_foreground_notifications_use_service_worker_and_click_opens_orders(): void
    {
        $adminPush = file_get_contents(public_path('js/admin-push.js'));
        $messagingWorker = file_get_contents(public_path('firebase-messaging-sw.js'));

        // Otvoren panel: prikaz preko service worker registracije (radi i na mobilnim browser-ima)
        $this->assertStringContainsString('registration.showNotification(', $adminPush);
        $this->assertStringNotContainsString('new Notification(', $adminPush);
        $this->assertStringContainsString("tag: orderId ? 'order-' + orderId", $adminPush);
        $this->assertStringContainsString("const SW_SCOPE = '/firebase-cloud-messaging-push-scope'", $adminPush);

        // Pozadina: poruke sa "notification" poljem prikazuje Firebase SDK (bez duplog ručnog prikaza)
        $this->assertStringContainsString('if (payload.notification) {', $messagingWorker);

        // Klik otvara /admin/orders (ili prikaže već otvoren tab)
        $this->assertStringContainsString("const ORDERS_URL = '/admin/orders'", $messagingWorker);
        $this->assertStringContainsString('clients.openWindow(target.href)', $messagingWorker);
        $this->assertStringContainsString('client.focus()', $messagingWorker);
    }

    public function test_main_service_worker_never_caches_firebase_worker_or_admin(): void
    {
        $siteWorker = file_get_contents(public_path('sw.js'));

        $this->assertStringContainsString("url.pathname === '/firebase-messaging-sw.js'", $siteWorker);
        $this->assertStringContainsString("url.pathname.startsWith('/admin')", $siteWorker);
        $this->assertStringContainsString('url.origin !== self.location.origin', $siteWorker);
    }

    public function test_unregistered_device_token_is_removed_and_error_is_logged(): void
    {
        $this->registerToken('token-odjavljen-1234567890-xxxxxx');
        $this->registerToken('token-aktivan-1234567890-yyyyyy');
        Cache::put(FirebasePushService::ACCESS_TOKEN_CACHE_KEY, 'pristupni-token', 600);
        Log::spy();

        Http::fake(function (Request $request) {
            return $request['message']['token'] === 'token-odjavljen-1234567890-xxxxxx'
                ? Http::response(['error' => [
                    'code' => 404, 'message' => 'Requested entity was not found.', 'status' => 'NOT_FOUND',
                    'details' => [['@type' => 'type.googleapis.com/google.firebase.fcm.v1.FcmError', 'errorCode' => 'UNREGISTERED']],
                ]], 404)
                : Http::response(['name' => 'ok']);
        });

        app(FirebasePushService::class)->sendNewOrderNotification(7);

        $this->assertSame(['token-aktivan-1234567890-yyyyyy'], DB::table('admin_fcm_tokens')->pluck('token')->all());

        Log::shouldHaveReceived('error')->withArgs(function ($message, $context) {
            return str_contains($message, 'Firebase je odbio')
                && $context['error_code'] === 'UNREGISTERED'
                && $context['status'] === 404
                && $context['token'] === '…0-xxxxxx';   // u logu samo poslednjih 8 znakova tokena
        })->once();
    }

    public function test_rejected_access_token_is_forgotten_but_device_tokens_are_kept(): void
    {
        $this->registerToken('token-uredjaja-1234567890-cccccc');
        Cache::put(FirebasePushService::ACCESS_TOKEN_CACHE_KEY, 'istekao-token', 600);
        Http::fake([self::FCM_URL => Http::response(['error' => ['code' => 401, 'status' => 'UNAUTHENTICATED']], 401)]);

        app(FirebasePushService::class)->sendNewOrderNotification(8);

        $this->assertNull(Cache::get(FirebasePushService::ACCESS_TOKEN_CACHE_KEY));
        $this->assertSame(1, DB::table('admin_fcm_tokens')->count());
    }

    public function test_network_error_does_not_throw(): void
    {
        $this->registerToken('token-uredjaja-1234567890-dddddd');
        Cache::put(FirebasePushService::ACCESS_TOKEN_CACHE_KEY, 'pristupni-token', 600);
        Http::fake(fn () => throw new ConnectionException('timeout'));
        Log::spy();

        app(FirebasePushService::class)->sendNewOrderNotification(9);

        Log::shouldHaveReceived('error')->withArgs(fn ($message) => str_contains($message, 'zahtev ka Firebase-u nije uspeo'))->once();
        $this->assertSame(1, DB::table('admin_fcm_tokens')->count());
    }

    public function test_order_is_created_even_when_push_notification_fails(): void
    {
        $this->openRestaurantAllDay();
        $category = Category::create(['name' => 'Jela sa mesom', 'slug' => 'jela-sa-mesom']);
        $meal = Product::create(['name' => 'Kung pao', 'price_delivery' => 1000, 'price_takeaway' => 900, 'category_id' => $category->id]);
        RestaurantProductStatus::create(['restaurant_id' => $this->restaurant->id, 'product_id' => $meal->id, 'is_available' => true]);

        $this->mock(FirebasePushService::class)
            ->shouldReceive('sendNewOrderNotification')
            ->once()
            ->andThrow(new \RuntimeException('FCM nije dostupan'));
        Log::spy();

        $this->withoutDefer()
            ->withSession([
                'restaurant_id' => $this->restaurant->id,
                'order_type' => 'takeaway',
                'cart' => [['product_id' => $meal->id, 'quantity' => 1, 'details' => []]],
            ])
            ->postJson(route('order.submit'), ['ime' => 'Marko', 'order_token' => 'push-1'])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertSame(1, Order::count());
        Log::shouldHaveReceived('error')->withArgs(fn ($message, $context) => $message === 'FCM push failed' && $context['error'] === 'FCM nije dostupan')->once();
    }

    public function test_admin_can_register_device_token_without_duplicates(): void
    {
        $admin = $this->user('admin@example.test', 'admin', $this->restaurant->id);
        $token = 'fcm_Token-1234567890:APA91bHabcdef';

        foreach ([1, 2] as $attempt) {
            $this->actingAs($admin)
                ->postJson(route('admin.fcm.token'), ['token' => $token])
                ->assertOk()
                ->assertJsonPath('status', 'saved');
        }

        $this->assertSame(1, DB::table('admin_fcm_tokens')->count());
        $this->assertEquals($admin->id, DB::table('admin_fcm_tokens')->value('user_id'));
    }

    public function test_editor_can_register_device_token(): void
    {
        $this->actingAs($this->user('editor@example.test', 'editor'))
            ->withSession(['restaurant_id' => $this->restaurant->id])
            ->postJson(route('admin.fcm.token'), ['token' => 'editor-token-1234567890:abc'])
            ->assertOk();

        $this->assertSame(1, DB::table('admin_fcm_tokens')->count());
    }

    public function test_customer_guest_and_invalid_tokens_are_rejected(): void
    {
        $this->actingAs($this->user('kupac@example.test', 'user'))
            ->withSession(['restaurant_id' => $this->restaurant->id])
            ->postJson(route('admin.fcm.token'), ['token' => 'kupac-token-1234567890:abc'])
            ->assertForbidden();

        auth()->logout();

        $this->withSession(['restaurant_id' => $this->restaurant->id])
            ->postJson(route('admin.fcm.token'), ['token' => 'gost-token-1234567890:abc'])
            ->assertUnauthorized();

        $this->actingAs($this->user('admin@example.test', 'admin', $this->restaurant->id))
            ->postJson(route('admin.fcm.token'), ['token' => '<script>alert(1)</script>'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('token');

        $this->assertSame(0, DB::table('admin_fcm_tokens')->count());
    }

    public function test_push_button_is_shown_only_when_vapid_key_is_configured(): void
    {
        $admin = $this->user('admin@example.test', 'admin', $this->restaurant->id);

        config(['services.firebase.vapid_key' => null]);
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()->assertDontSee('mwaPushButton', false);

        config(['services.firebase.vapid_key' => 'javni-vapid-kljuc']);
        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('mwaPushButton', false)
            ->assertSee('javni-vapid-kljuc', false)
            ->assertSee('js/admin-push.js', false)
            ->assertDontSee('private_key', false);
    }

    private function registerToken(string $token): void
    {
        DB::table('admin_fcm_tokens')->insert(['token' => $token, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function openRestaurantAllDay(): void
    {
        foreach (range(0, 6) as $day) {
            $hours = new RadnoVreme(['dan' => $day, 'otvara_se' => '00:00:00', 'zatvara_se' => '00:00:00']);
            $hours->restaurant_id = $this->restaurant->id;
            $hours->save();
        }
    }

    private function user(string $email, string $role, ?int $restaurantId = null): User
    {
        return User::forceCreate([
            'name' => ucfirst($role), 'email' => $email, 'password' => Hash::make('password'),
            'role' => $role, 'restaurant_id' => $restaurantId,
        ]);
    }
}
