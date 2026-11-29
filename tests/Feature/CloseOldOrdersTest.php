<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Restaurant;
use Carbon\Carbon;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CloseOldOrdersTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_only_received_orders_older_than_60_minutes_are_closed(): void
    {
        Carbon::setTestNow('2026-11-23 12:00:00');
        config(['ordering.auto_cancel_orders_from' => '2026-11-01 00:00:00']);

        $oldReceived = $this->createOrder('primljena', '2026-11-23 10:30:00');
        $exactlySixtyMinutes = $this->createOrder('primljena', '2026-11-23 11:00:00');
        $freshReceived = $this->createOrder('primljena', '2026-11-23 11:30:00');
        $oldPreparing = $this->createOrder('u_pripremi', '2026-11-23 09:00:00');
        $oldDelivering = $this->createOrder('dostavlja_se', '2026-11-23 09:00:00');
        $oldFinished = $this->createOrder('zavrsena', '2026-11-23 09:00:00');
        $oldRejected = $this->createOrder('rejected', '2026-11-23 09:00:00');

        $this->artisan('orders:close-old')
            ->expectsOutput('Zatvoreno porudžbina: 2')
            ->assertExitCode(0);

        $this->assertSame('Otkazana', $oldReceived->fresh()->status);
        $this->assertSame('Otkazana', $exactlySixtyMinutes->fresh()->status);
        $this->assertSame('primljena', $freshReceived->fresh()->status);
        $this->assertSame('u_pripremi', $oldPreparing->fresh()->status);
        $this->assertSame('dostavlja_se', $oldDelivering->fresh()->status);
        $this->assertSame('zavrsena', $oldFinished->fresh()->status);
        $this->assertSame('rejected', $oldRejected->fresh()->status);
    }

    public function test_nothing_is_cancelled_while_auto_cancel_is_not_configured(): void
    {
        Carbon::setTestNow('2026-11-23 12:00:00');
        config(['ordering.auto_cancel_orders_from' => null]);

        $oldReceived = $this->createOrder('primljena', '2026-11-20 10:00:00');

        $this->artisan('orders:close-old')
            ->expectsOutput('Automatsko otkazivanje nije uključeno (ORDERS_AUTO_CANCEL_FROM nije podešen).')
            ->assertExitCode(0);

        $this->assertSame('primljena', $oldReceived->fresh()->status);
    }

    public function test_orders_created_before_the_configured_moment_are_protected(): void
    {
        Carbon::setTestNow('2026-11-23 12:00:00');
        config(['ordering.auto_cancel_orders_from' => '2026-11-23 09:00:00']);   // npr. trenutak deploy-a

        $beforeDeploy = $this->createOrder('Primljena', '2026-11-22 18:00:00');
        $afterDeploy = $this->createOrder('primljena', '2026-11-23 10:00:00');

        $this->artisan('orders:close-old')
            ->expectsOutput('Zatvoreno porudžbina: 1')
            ->assertExitCode(0);

        $this->assertSame('Primljena', $beforeDeploy->fresh()->status);
        $this->assertSame('Otkazana', $afterDeploy->fresh()->status);
    }

    public function test_close_old_orders_is_scheduled_every_five_minutes(): void
    {
        $event = collect($this->app->make(Schedule::class)->events())
            ->first(fn ($event) => str_contains($event->command ?? '', 'orders:close-old'));

        $this->assertNotNull($event, 'orders:close-old nije u scheduler-u');
        $this->assertSame('*/5 * * * *', $event->expression);
    }

    private function createOrder(string $status, string $createdAt): Order
    {
        $restaurant = Restaurant::firstOrCreate(['slug' => 'lokal-1'], ['name' => 'Lokal 1']);

        $order = new Order([
            'restaurant_id' => $restaurant->id,
            'status' => $status,
            'order_type' => 'takeaway',
            'total_price' => 500,
        ]);
        $order->created_at = Carbon::parse($createdAt);
        $order->updated_at = Carbon::parse($createdAt);
        $order->save();

        return $order;
    }
}
