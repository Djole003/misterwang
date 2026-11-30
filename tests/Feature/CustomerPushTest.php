<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Restaurant;
use App\Models\User;
use App\Services\FirebasePushService;
use Carbon\Carbon;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Push obaveštenja kupcu: registracija uređaja za porudžbinu i slanje pri prihvatanju / odbijanju.
 */
class CustomerPushTest extends TestCase
{
    use \Illuminate\Foundation\Testing\RefreshDatabase;

    private const FCM_URL = 'https://fcm.googleapis.com/v1/projects/mister-wang-7a3ba/messages:send';

    private const TOKEN = 'kupac-token-1234567890:APA91bHabc';

    private Restaurant $restaurant;

    private User $admin;

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-30 18:00:00');
        Mail::fake();
        config(['services.firebase.project_id' => 'mister-wang-7a3ba']);

        $this->restaurant = Restaurant::create(['name' => 'Miljakovac', 'slug' => 'miljakovac', 'is_active' => true]);
        $this->admin = User::forceCreate([
            'name' => 'Admin', 'email' => 'admin@example.test', 'password' => Hash::make('password'),
            'role' => 'admin', 'restaurant_id' => $this->restaurant->id,
        ]);
        $this->customer = User::forceCreate([
            'name' => 'Kupac', 'email' => 'kupac@example.test', 'password' => Hash::make('password'), 'role' => 'user',
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_guest_can_register_device_only_for_order_from_own_session(): void
    {
        $own = $this->order(null);
        $foreign = $this->order(null);

        $this->withSession(['restaurant_id' => $this->restaurant->id, 'last_order_id' => $own->id])
            ->postJson(route('orders.push-token', $own), ['token' => self::TOKEN])
            ->assertOk();

        $this->withSession(['restaurant_id' => $this->restaurant->id, 'last_order_id' => $own->id])
            ->postJson(route('orders.push-token', $foreign), ['token' => self::TOKEN])
            ->assertForbidden();

        $this->assertSame(1, DB::table('customer_push_tokens')->count());
        $this->assertNull(DB::table('customer_push_tokens')->value('user_id'));
    }

    public function test_logged_in_customer_registers_only_own_order_and_token_is_linked_to_account(): void
    {
        $own = $this->order($this->customer->id);
        $foreign = $this->order(null);

        // Dvaput isti token – bez duplikata
        foreach ([1, 2] as $attempt) {
            $this->actingAs($this->customer)
                ->withSession(['restaurant_id' => $this->restaurant->id])
                ->postJson(route('orders.push-token', $own), ['token' => self::TOKEN])
                ->assertOk();
        }

        $this->actingAs($this->customer)
            ->withSession(['restaurant_id' => $this->restaurant->id, 'last_order_id' => $foreign->id])
            ->postJson(route('orders.push-token', $foreign), ['token' => self::TOKEN])
            ->assertForbidden();

        $this->assertSame(1, DB::table('customer_push_tokens')->count());
        $this->assertEquals($this->customer->id, DB::table('customer_push_tokens')->value('user_id'));
    }

    public function test_invalid_token_is_rejected(): void
    {
        $order = $this->order(null);

        $this->withSession(['restaurant_id' => $this->restaurant->id, 'last_order_id' => $order->id])
            ->postJson(route('orders.push-token', $order), ['token' => '<script>x</script>'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('token');
    }

    public function test_accepting_delivery_order_sends_push_without_arrival_time(): void
    {
        $order = $this->order(null, 'delivery');
        $this->registerToken($order->id, null);
        Cache::put(FirebasePushService::ACCESS_TOKEN_CACHE_KEY, 'pristupni-token', 600);
        Http::fake([self::FCM_URL => Http::response(['name' => 'ok'])]);

        $this->withoutDefer()
            ->actingAs($this->admin)
            ->postJson(route('admin.orders.accept', $order), ['minutes' => 25])
            ->assertOk();

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) => $request['message']['token'] === self::TOKEN
            && $request['message']['notification']['title'] === '✅ Porudžbina #'.$order->id.' je prihvaćena'
            && $request['message']['notification']['body'] === 'Priprema je počela.'   // vreme dolaska stiže tek uz "na putu"
            && $request['message']['webpush']['notification']['tag'] === 'customer-order-'.$order->id
            && $request['message']['data']['url'] === '/pocetna');   // gost nema "Moje porudžbine"
    }

    public function test_accepting_takeaway_order_sends_push_with_pickup_time(): void
    {
        $order = $this->order(null, 'takeaway');
        $this->registerToken($order->id, null);
        Cache::put(FirebasePushService::ACCESS_TOKEN_CACHE_KEY, 'pristupni-token', 600);
        Http::fake([self::FCM_URL => Http::response(['name' => 'ok'])]);

        $this->withoutDefer()
            ->actingAs($this->admin)
            ->postJson(route('admin.orders.accept', $order), ['minutes' => 25])
            ->assertOk();

        Http::assertSent(fn (Request $request) => $request['message']['notification']['body'] === 'Priprema je počela. Spremna za preuzimanje oko 18:25.');
    }

    public function test_delivery_customer_gets_on_the_way_push_with_chosen_delivery_time(): void
    {
        $order = $this->order($this->customer->id, 'delivery', 'u_pripremi');
        $this->registerToken($order->id, $this->customer->id);
        Http::fake([self::FCM_URL => Http::response(['name' => 'ok'])]);

        // 18:30 "Spremno za dostavu", admin bira 40 min → očekivana dostava 19:10
        Carbon::setTestNow('2026-11-30 18:30:00');
        Cache::put(FirebasePushService::ACCESS_TOKEN_CACHE_KEY, 'pristupni-token', 600);
        $this->withoutDefer()
            ->actingAs($this->admin)
            ->postJson(route('admin.orders.ready', $order), ['minutes' => 40])
            ->assertOk()
            ->assertJsonPath('status', 'dostavlja_se');

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) => $request['message']['token'] === self::TOKEN
            && $request['message']['notification']['title'] === '🚚 Porudžbina #'.$order->id.' je na putu'
            && $request['message']['notification']['body'] === 'Očekivana dostava oko 19:10.'
            && $request['message']['webpush']['notification']['tag'] === 'customer-order-'.$order->id
            && $request['message']['data']['url'] === '/profile/orders');
    }

    public function test_takeaway_customer_does_not_get_on_the_way_push(): void
    {
        $order = $this->order(null, 'takeaway', 'u_pripremi');
        $this->registerToken($order->id, null);
        Cache::put(FirebasePushService::ACCESS_TOKEN_CACHE_KEY, 'pristupni-token', 600);
        Http::fake();

        $this->withoutDefer()
            ->actingAs($this->admin)
            ->postJson(route('admin.orders.ready', $order), ['minutes' => 40])
            ->assertOk()
            ->assertJsonPath('status', 'zavrsena');

        Http::assertNothingSent();
    }

    public function test_repeated_ready_click_does_not_send_duplicate(): void
    {
        $order = $this->order(null, 'delivery', 'u_pripremi');
        $this->registerToken($order->id, null);
        Cache::put(FirebasePushService::ACCESS_TOKEN_CACHE_KEY, 'pristupni-token', 600);
        Http::fake([self::FCM_URL => Http::response(['name' => 'ok'])]);

        $this->withoutDefer()->actingAs($this->admin)
            ->postJson(route('admin.orders.ready', $order), ['minutes' => 30])
            ->assertOk();

        // Drugi klik: porudžbina više nije "u_pripremi" → odbijeno, bez novog obaveštenja
        $this->withoutDefer()->actingAs($this->admin)
            ->postJson(route('admin.orders.ready', $order), ['minutes' => 30])
            ->assertStatus(400);

        Http::assertSentCount(1);
    }

    public function test_on_the_way_push_failure_does_not_block_status_change(): void
    {
        $order = $this->order(null, 'delivery', 'u_pripremi');

        $this->mock(FirebasePushService::class, function ($mock) {
            $mock->shouldReceive('notifyCustomerOrderOnTheWay')->once()->andThrow(new \RuntimeException('FCM pao'));
        });
        Log::spy();

        $this->withoutDefer()->actingAs($this->admin)
            ->postJson(route('admin.orders.ready', $order), ['minutes' => 30])
            ->assertOk();

        $this->assertSame('dostavlja_se', $order->fresh()->status);
        Log::shouldHaveReceived('error')->withArgs(fn ($message) => $message === 'FCM push kupcu nije uspeo')->once();
    }

    public function test_rejecting_order_sends_push_with_reason_to_all_customer_devices(): void
    {
        $order = $this->order($this->customer->id, 'takeaway');
        $this->registerToken(null, $this->customer->id, 'uredjaj-naloga-1234567890:aaa');   // ranije registrovan uz nalog
        $this->registerToken($order->id, $this->customer->id, self::TOKEN);
        Cache::put(FirebasePushService::ACCESS_TOKEN_CACHE_KEY, 'pristupni-token', 600);
        Http::fake([self::FCM_URL => Http::response(['name' => 'ok'])]);

        $this->withoutDefer()
            ->actingAs($this->admin)
            ->postJson(route('admin.orders.reject', $order), ['reason' => 'Restoran je prezauzet'])
            ->assertRedirect();

        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request) => $request['message']['notification']['title'] === '❌ Porudžbina #'.$order->id.' je odbijena'
            && $request['message']['notification']['body'] === 'Razlog: Restoran je prezauzet'
            && $request['message']['data']['url'] === '/profile/orders');
    }

    public function test_no_push_when_customer_has_no_registered_device(): void
    {
        $order = $this->order(null);
        $this->registerToken(null, null, 'admin-token-ne-sme-kupcu-123', 'admin_fcm_tokens');
        Http::fake();

        $this->withoutDefer()
            ->actingAs($this->admin)
            ->postJson(route('admin.orders.accept', $order), ['minutes' => 20])
            ->assertOk();

        Http::assertNothingSent();
    }

    public function test_push_failure_never_breaks_accepting_or_rejecting(): void
    {
        $accepted = $this->order(null);
        $rejected = $this->order(null);

        $this->mock(FirebasePushService::class, function ($mock) {
            $mock->shouldReceive('notifyCustomerOrderAccepted')->andThrow(new \RuntimeException('FCM pao'));
            $mock->shouldReceive('notifyCustomerOrderRejected')->andThrow(new \RuntimeException('FCM pao'));
        });
        Log::spy();

        $this->withoutDefer()->actingAs($this->admin)
            ->postJson(route('admin.orders.accept', $accepted), ['minutes' => 20])
            ->assertOk();

        $this->withoutDefer()->actingAs($this->admin)
            ->postJson(route('admin.orders.reject', $rejected), ['reason' => 'Drugo'])
            ->assertRedirect();

        $this->assertSame('u_pripremi', $accepted->fresh()->status);
        $this->assertSame('rejected', $rejected->fresh()->status);
        Log::shouldHaveReceived('error')->withArgs(fn ($message) => $message === 'FCM push kupcu nije uspeo')->twice();
    }

    public function test_unregistered_customer_token_is_removed(): void
    {
        $order = $this->order(null);
        $this->registerToken($order->id, null);
        Cache::put(FirebasePushService::ACCESS_TOKEN_CACHE_KEY, 'pristupni-token', 600);
        Http::fake([self::FCM_URL => Http::response(['error' => [
            'code' => 404, 'status' => 'NOT_FOUND',
            'details' => [['errorCode' => 'UNREGISTERED']],
        ]], 404)]);

        app(FirebasePushService::class)->notifyCustomerOrderAccepted($order);

        $this->assertSame(0, DB::table('customer_push_tokens')->count());
    }

    public function test_admin_push_for_new_order_still_goes_only_to_admin_devices(): void
    {
        $this->registerToken(null, null, 'admin-uredjaj-1234567890:xyz', 'admin_fcm_tokens');
        $this->registerToken(1, null, 'kupac-uredjaj-1234567890:xyz');
        Cache::put(FirebasePushService::ACCESS_TOKEN_CACHE_KEY, 'pristupni-token', 600);
        Http::fake([self::FCM_URL => Http::response(['name' => 'ok'])]);

        app(FirebasePushService::class)->sendNewOrderNotification(99);

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) => $request['message']['token'] === 'admin-uredjaj-1234567890:xyz'
            && $request['message']['webpush']['notification']['tag'] === 'order-99'
            && $request['message']['data']['url'] === '/admin/orders');
    }

    public function test_push_button_is_offered_on_my_orders_only_when_vapid_is_configured(): void
    {
        $this->order($this->customer->id);

        config(['services.firebase.vapid_key' => null]);
        $this->actingAs($this->customer)->withSession(['restaurant_id' => $this->restaurant->id])
            ->get(route('user.orders.index'))
            ->assertOk()
            ->assertDontSee('id="mwPushConfig"', false);

        config(['services.firebase.vapid_key' => 'javni-vapid']);
        $this->actingAs($this->customer)->withSession(['restaurant_id' => $this->restaurant->id])
            ->get(route('user.orders.index'))
            ->assertOk()
            ->assertSee('id="mwPushConfig"', false)
            ->assertSee('js/customer-push.js', false)
            ->assertSee('data-customer-push', false)
            ->assertSee('Obaveštavaj me o porudžbini');
    }

    private function order(?int $userId, string $type = 'delivery', string $status = 'primljena'): Order
    {
        $order = new Order([
            'restaurant_id' => $this->restaurant->id,
            'user_id' => $userId,
            'status' => $status,
            'order_type' => $type,
            'total_price' => 1500,
            'delivery_info' => ['ime' => 'Kupac', 'telefon' => '060 000 0000', 'adresa' => 'Borska 45'],
        ]);
        $order->save();

        return $order;
    }

    private function registerToken(?int $orderId, ?int $userId, string $token = self::TOKEN, string $table = 'customer_push_tokens'): void
    {
        $row = ['token' => $token, 'created_at' => now(), 'updated_at' => now()];

        if ($table === 'customer_push_tokens') {
            $row += ['order_id' => $orderId, 'user_id' => $userId];
        }

        DB::table($table)->insert($row);
    }
}
