<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Restaurant;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Tok dostave: Na čekanju → U pripremi → U dostavi (vreme dostave) → Završena (automatski, orders:finish).
 * Preuzimanje: U pripremi → Završena odmah na "Spremno".
 */
class DeliveryStatusFlowTest extends TestCase
{
    use RefreshDatabase;

    private Restaurant $restaurant;

    private User $admin;

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-30 18:00:00');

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

    public function test_full_delivery_flow_finishes_automatically_after_delivery_time(): void
    {
        $order = $this->order('primljena', 'delivery');

        // Prihvatanje → U pripremi (vreme pripreme 20 min)
        $this->actingAs($this->admin)->postJson(route('admin.orders.accept', $order), ['minutes' => 20])->assertOk();
        $this->assertSame('u_pripremi', $order->fresh()->status);

        // 18:30 "Spremno za dostavu", vreme dostave 40 min → U dostavi, završava se u 19:10
        Carbon::setTestNow('2026-11-30 18:30:00');
        $this->actingAs($this->admin)
            ->postJson(route('admin.orders.ready', $order), ['minutes' => 40])
            ->assertOk()
            ->assertJsonPath('status', 'dostavlja_se');

        $order->refresh();
        $this->assertSame('dostavlja_se', $order->status);
        $this->assertSame('2026-11-30 19:10:00', Carbon::parse($order->ready_at)->format('Y-m-d H:i:s'));

        // 19:09 – još nije vreme
        Carbon::setTestNow('2026-11-30 19:09:00');
        $this->artisan('orders:finish')->assertExitCode(0);
        $this->assertSame('dostavlja_se', $order->fresh()->status);

        // 19:10 – server automatski završava (bez admin panela)
        Carbon::setTestNow('2026-11-30 19:10:00');
        $this->artisan('orders:finish')->assertExitCode(0);
        $this->assertSame('zavrsena', $order->fresh()->status);
    }

    public function test_delivery_time_is_validated_and_has_default(): void
    {
        $order = $this->order('u_pripremi', 'delivery');

        $this->actingAs($this->admin)->postJson(route('admin.orders.ready', $order), ['minutes' => 500])->assertUnprocessable();
        $this->assertSame('u_pripremi', $order->fresh()->status);

        // Bez vremena (npr. stara verzija stranice) → podrazumevano iz config/ordering.php
        $this->actingAs($this->admin)->postJson(route('admin.orders.ready', $order))->assertOk();
        $this->assertSame('2026-11-30 18:30:00', Carbon::parse($order->fresh()->ready_at)->format('Y-m-d H:i:s'));
    }

    public function test_takeaway_is_finished_immediately_and_never_goes_to_delivery(): void
    {
        $order = $this->order('u_pripremi', 'takeaway', ['ready_at' => '2026-11-30 18:20:00']);

        $this->actingAs($this->admin)
            ->postJson(route('admin.orders.ready', $order), ['minutes' => 40])
            ->assertOk()
            ->assertJsonPath('status', 'zavrsena');

        $order->refresh();
        $this->assertSame('zavrsena', $order->status);
        $this->assertSame('2026-11-30 18:20:00', Carbon::parse($order->ready_at)->format('Y-m-d H:i:s'));
    }

    public function test_only_orders_in_delivery_are_finished_automatically(): void
    {
        $past = '2026-11-30 17:00:00';
        $waiting = $this->order('primljena', 'delivery', ['ready_at' => $past]);
        $preparing = $this->order('u_pripremi', 'delivery', ['ready_at' => $past]);
        $cancelled = $this->order('Otkazana', 'delivery', ['ready_at' => $past]);
        $rejected = $this->order('rejected', 'delivery', ['ready_at' => $past]);
        $delivering = $this->order('dostavlja_se', 'delivery', ['ready_at' => $past]);

        $this->artisan('orders:finish')->assertExitCode(0);

        $this->assertSame('primljena', $waiting->fresh()->status);
        $this->assertSame('u_pripremi', $preparing->fresh()->status);
        $this->assertSame('Otkazana', $cancelled->fresh()->status);
        $this->assertSame('rejected', $rejected->fresh()->status);
        $this->assertSame('zavrsena', $delivering->fresh()->status);
    }

    public function test_status_changed_manually_before_deadline_is_respected(): void
    {
        $order = $this->order('dostavlja_se', 'delivery', ['ready_at' => '2026-11-30 18:40:00']);

        // Status je ručno promenjen pre isteka (npr. otkazana) – automatika ga ne sme vratiti na "zavrsena"
        $order->update(['status' => 'Otkazana']);

        Carbon::setTestNow('2026-11-30 19:00:00');
        $this->artisan('orders:finish')->assertExitCode(0);

        $this->assertSame('Otkazana', $order->fresh()->status);
    }

    public function test_finish_command_runs_every_minute_in_scheduler(): void
    {
        $event = collect($this->app->make(Schedule::class)->events())
            ->first(fn ($event) => str_contains($event->command ?? '', 'orders:finish'));

        $this->assertNotNull($event, 'orders:finish nije u scheduler-u');
        $this->assertSame('* * * * *', $event->expression);
    }

    public function test_customer_and_admin_see_order_in_delivery(): void
    {
        $order = $this->order('dostavlja_se', 'delivery', ['ready_at' => '2026-11-30 18:40:00', 'user_id' => $this->customer->id]);

        $this->actingAs($this->customer)
            ->withSession(['restaurant_id' => $this->restaurant->id])
            ->get(route('user.orders.index'))
            ->assertOk()
            ->assertSee('U dostavi')
            ->assertSeeText('Očekivana dostava oko 18:40');

        $this->actingAs($this->admin)
            ->get(route('admin.orders.index'))
            ->assertOk()
            ->assertSee('kds-col__head--sub', false)
            ->assertSee('data-status="dostavlja_se"', false)
            ->assertSee('završava se u 18:40');

        // Posle automatskog završavanja nestaje sa ekrana uživo, a kupac vidi "Završena"
        Carbon::setTestNow('2026-11-30 18:41:00');
        $this->artisan('orders:finish');

        $this->actingAs($this->admin)->get(route('admin.orders.index'))->assertDontSee('data-status="dostavlja_se"', false);
        $this->actingAs($this->customer)
            ->withSession(['restaurant_id' => $this->restaurant->id])
            ->get(route('user.orders.index'))
            ->assertSee('Završena');
    }

    public function test_delivery_and_takeaway_buttons_on_live_page(): void
    {
        $this->order('u_pripremi', 'delivery', ['ready_at' => '2026-11-30 18:20:00']);
        $this->order('u_pripremi', 'takeaway', ['ready_at' => '2026-11-30 18:20:00']);

        $this->actingAs($this->admin)
            ->get(route('admin.orders.index'))
            ->assertOk()
            ->assertSee('class="kds-btn is-ready open-delivery-modal"', false)
            ->assertSee('Spremno za dostavu')
            ->assertSee('class="kds-btn is-ready mark-ready-btn"', false)
            ->assertSee('Spremno za preuzimanje')
            ->assertSee('id="deliveryTimeModal"', false);
    }

    public function test_preparation_time_of_70_minutes_from_modal_is_accepted(): void
    {
        $order = $this->order('primljena', 'delivery');

        $this->actingAs($this->admin)->postJson(route('admin.orders.accept', $order), ['minutes' => 70])->assertOk();

        $this->assertSame('u_pripremi', $order->fresh()->status);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function order(string $status, string $type, array $attributes = []): Order
    {
        $order = new Order([
            'restaurant_id' => $this->restaurant->id,
            'status' => $status,
            'order_type' => $type,
            'total_price' => 1500,
            'delivery_info' => ['ime' => 'Kupac', 'telefon' => '060 000 0000', 'adresa' => 'Borska 45'],
        ]);
        foreach ($attributes as $key => $value) {
            $order->{$key} = $value;
        }
        $order->save();

        return $order;
    }
}
