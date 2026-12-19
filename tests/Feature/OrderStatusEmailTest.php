<?php

namespace Tests\Feature;

use App\Mail\OrderAcceptedMail;
use App\Mail\OrderRejectedMail;
use App\Models\Category;
use App\Models\Order;
use App\Models\OrderProduct;
use App\Models\Product;
use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class OrderStatusEmailTest extends TestCase
{
    use RefreshDatabase;

    private Restaurant $restaurant;

    private User $admin;

    private User $customer;

    private Product $meal;

    protected function setUp(): void
    {
        parent::setUp();

        $this->restaurant = Restaurant::create(['name' => 'Miljakovac', 'slug' => 'miljakovac', 'is_active' => true]);

        $this->admin = User::forceCreate([
            'name' => 'Admin', 'email' => 'admin@example.test', 'password' => Hash::make('password'),
            'role' => 'admin', 'restaurant_id' => $this->restaurant->id,
        ]);
        $this->customer = User::forceCreate([
            'name' => 'Marko', 'email' => 'marko@example.test', 'password' => Hash::make('password'), 'role' => 'user',
        ]);

        $category = Category::create(['name' => 'Jela sa mesom', 'slug' => 'jela-sa-mesom']);
        $this->meal = Product::create(['name' => 'Kung pao piletina', 'price_delivery' => 1000, 'price_takeaway' => 900, 'category_id' => $category->id]);
    }

    public function test_accepting_order_sends_one_email_with_order_details(): void
    {
        Mail::fake();
        $order = $this->createOrder('primljena');

        $this->actingAs($this->admin)
            ->postJson(route('admin.orders.accept', $order), ['minutes' => 30])
            ->assertOk();

        Mail::assertSent(OrderAcceptedMail::class, function (OrderAcceptedMail $mail) use ($order) {
            $html = $mail->render();

            return $mail->hasTo('marko@example.test')
                && $mail->hasSubject('Mister Wang – Vaša porudžbina je prihvaćena')
                && str_contains($html, 'Porudžbina #'.$order->id)
                && str_contains($html, 'Miljakovac')
                && str_contains($html, 'Kung pao piletina')
                && str_contains($html, '2×')
                && str_contains($html, '1.700 RSD')
                && str_contains($html, 'oko 30 min');
        });
        Mail::assertSentCount(1);

        $this->assertSame('u_pripremi', $order->fresh()->status);
        $this->assertNotNull($order->fresh()->accepted_email_sent_at);
    }

    public function test_rejecting_order_sends_one_email_with_reason(): void
    {
        Mail::fake();
        $order = $this->createOrder('primljena');

        $this->actingAs($this->admin)
            ->post(route('admin.orders.reject', $order), ['reason' => 'Tehnički problem'])
            ->assertRedirect();

        Mail::assertSent(OrderRejectedMail::class, function (OrderRejectedMail $mail) use ($order) {
            $html = $mail->render();

            return $mail->hasTo('marko@example.test')
                && $mail->hasSubject('Mister Wang – Vaša porudžbina je odbijena')
                && str_contains($html, 'Porudžbina #'.$order->id)
                && str_contains($html, 'Tehnički problem')
                && str_contains($html, '1.700 RSD');
        });
        Mail::assertSentCount(1);
    }

    public function test_no_email_for_other_status_changes(): void
    {
        Mail::fake();
        $takeaway = $this->createOrder('u_pripremi', ['order_type' => 'takeaway']);
        $delivery = $this->createOrder('u_pripremi', ['order_type' => 'delivery']);

        $this->actingAs($this->admin)->postJson(route('admin.orders.ready', $takeaway))->assertOk();
        $this->actingAs($this->admin)->postJson(route('admin.orders.ready', $delivery))->assertOk();

        $this->artisan('orders:finish')->assertExitCode(0);
        $this->artisan('orders:close-old')->assertExitCode(0);

        Mail::assertNothingSent();
    }

    public function test_no_email_when_status_does_not_change_and_no_duplicates(): void
    {
        Mail::fake();
        $order = $this->createOrder('primljena');

        $this->actingAs($this->admin)->postJson(route('admin.orders.accept', $order), ['minutes' => 20])->assertOk();

        // Ponovni klik "Prihvati" – status je već u_pripremi, odbija se i nema novog emaila
        $this->actingAs($this->admin)->postJson(route('admin.orders.accept', $order), ['minutes' => 20])->assertStatus(400);

        // Odbijanje već odbijene porudžbine nije dozvoljeno
        $rejected = $this->createOrder('rejected');
        $this->actingAs($this->admin)->post(route('admin.orders.reject', $rejected), ['reason' => 'Ponovo']);

        Mail::assertSent(OrderAcceptedMail::class, 1);
        Mail::assertNotSent(OrderRejectedMail::class);

        // Čak i direktan ponovni poziv servisa ne šalje isti događaj drugi put
        app(\App\Services\OrderNotificationService::class)->orderAccepted($order->fresh());
        Mail::assertSent(OrderAcceptedMail::class, 1);
    }

    public function test_accepted_then_rejected_sends_each_event_once(): void
    {
        Mail::fake();
        $order = $this->createOrder('primljena');

        $this->actingAs($this->admin)->postJson(route('admin.orders.accept', $order), ['minutes' => 20]);
        $this->actingAs($this->admin)->post(route('admin.orders.reject', $order), ['reason' => 'Nestalo sastojaka']);

        Mail::assertSent(OrderAcceptedMail::class, 1);
        Mail::assertSent(OrderRejectedMail::class, 1);
    }

    public function test_mail_failure_does_not_block_status_change(): void
    {
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP nije dostupan'));
        $order = $this->createOrder('primljena');

        $this->actingAs($this->admin)
            ->postJson(route('admin.orders.accept', $order), ['minutes' => 15])
            ->assertOk();

        $order->refresh();
        $this->assertSame('u_pripremi', $order->status);
        // Email nije otišao → oznaka nije upisana
        $this->assertNull($order->accepted_email_sent_at);
    }

    public function test_guest_order_without_email_is_skipped_without_error(): void
    {
        Mail::fake();
        $order = $this->createOrder('primljena', ['user_id' => null]);

        $this->actingAs($this->admin)->postJson(route('admin.orders.accept', $order), ['minutes' => 15])->assertOk();

        Mail::assertNothingSent();
        $this->assertSame('u_pripremi', $order->fresh()->status);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createOrder(string $status, array $overrides = []): Order
    {
        $order = Order::create(array_merge([
            'user_id' => $this->customer->id,
            'restaurant_id' => $this->restaurant->id,
            'status' => $status,
            'order_type' => 'delivery',
            'total_price' => 1700,
            'delivery_price' => 0,
            'delivery_info' => ['ime' => 'Marko'],
        ], $overrides));

        OrderProduct::create([
            'order_id' => $order->id,
            'product_id' => $this->meal->id,
            'quantity' => 2,
            'details' => [],
            'unit_price' => 850,
            'line_total' => 1700,
        ]);

        return $order;
    }
}
