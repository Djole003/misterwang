<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\OrderProduct;
use App\Models\Product;
use App\Models\Restaurant;
use App\Models\User;
use App\Services\RestaurantStatsService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminDashboardTest extends TestCase
{
    use RefreshDatabase;

    private Restaurant $miljakovac;

    private Restaurant $vracar;

    private User $admin;

    private Product $meal;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-23 15:00:00');

        $this->miljakovac = Restaurant::create(['name' => 'Miljakovac', 'slug' => 'miljakovac', 'is_active' => true]);
        $this->vracar = Restaurant::create(['name' => 'Vračar', 'slug' => 'vracar', 'is_active' => true]);

        $this->admin = User::forceCreate([
            'name' => 'Admin', 'email' => 'admin@example.test', 'password' => Hash::make('password'),
            'role' => 'admin', 'restaurant_id' => $this->miljakovac->id,
        ]);

        $category = Category::create(['name' => 'Jela sa mesom', 'slug' => 'jela-sa-mesom']);
        $this->meal = Product::create(['name' => 'Kung pao', 'price_delivery' => 1000, 'price_takeaway' => 900, 'category_id' => $category->id]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_summary_uses_only_own_restaurant_and_excludes_waiting_rejected_and_cancelled(): void
    {
        $this->order($this->miljakovac, 'zavrsena', 1000, '2026-11-23 10:00:00', 2);
        $this->order($this->miljakovac, 'u_pripremi', 600, '2026-11-23 12:00:00');
        $this->order($this->miljakovac, 'primljena', 400, '2026-11-23 14:30:00');
        $this->order($this->miljakovac, 'rejected', 5000, '2026-11-23 11:00:00');
        $this->order($this->miljakovac, 'Otkazana', 7000, '2026-11-23 09:00:00');
        $this->order($this->miljakovac, 'zavrsena', 3000, '2026-11-22 20:00:00');   // juče
        $this->order($this->vracar, 'zavrsena', 9999, '2026-11-23 10:00:00');       // drugi lokal

        $summary = app(RestaurantStatsService::class)->summary($this->miljakovac->id);

        $this->assertSame(1600.0, $summary['today_revenue']);        // 1000 + 600 (porudžbina na čekanju 400 se ne računa)
        $this->assertSame(5, $summary['today_orders']);
        $this->assertSame(800.0, $summary['average_order_value']);   // 1600 / 2
        $this->assertSame(1, $summary['pending']);
        $this->assertSame(1, $summary['preparing']);
        $this->assertSame(1, $summary['rejected_today']);
    }

    public function test_revenue_by_day_has_14_days_and_ignores_other_restaurants(): void
    {
        $this->order($this->miljakovac, 'zavrsena', 1000, '2026-11-23 10:00:00');
        $this->order($this->miljakovac, 'zavrsena', 500, '2026-11-15 10:00:00');
        $this->order($this->miljakovac, 'zavrsena', 777, '2026-11-01 10:00:00');    // van 14 dana
        $this->order($this->vracar, 'zavrsena', 9999, '2026-11-23 10:00:00');
        // Grafikon ne računa porudžbine na čekanju, odbijene i otkazane
        $this->order($this->miljakovac, 'primljena', 111, '2026-11-23 11:00:00');
        $this->order($this->miljakovac, 'rejected', 222, '2026-11-23 12:00:00');
        $this->order($this->miljakovac, 'Otkazana', 333, '2026-11-23 13:00:00');

        $days = app(RestaurantStatsService::class)->revenueByDay($this->miljakovac->id, 14);

        $this->assertCount(14, $days);
        $this->assertSame('2026-11-10', $days->first()['date']);
        $this->assertSame('2026-11-23', $days->last()['date']);
        $this->assertSame(1000.0, $days->last()['revenue']);
        $this->assertSame(500.0, $days->firstWhere('date', '2026-11-15')['revenue']);
        $this->assertSame(1500.0, $days->sum('revenue'));
    }

    public function test_top_products_count_quantities_of_realized_orders(): void
    {
        $this->order($this->miljakovac, 'zavrsena', 1000, '2026-11-20 10:00:00', 3);
        $this->order($this->miljakovac, 'rejected', 1000, '2026-11-20 11:00:00', 10);

        $top = app(RestaurantStatsService::class)->topProducts($this->miljakovac->id);

        $this->assertSame('Kung pao', $top->first()->name);
        $this->assertSame(3, $top->first()->quantity);
    }

    public function test_dashboard_page_shows_pending_orders_and_stats_only_for_own_restaurant(): void
    {
        $this->order($this->miljakovac, 'primljena', 400, '2026-11-23 14:30:00', 1, 'Petar Moj');
        $this->order($this->vracar, 'primljena', 900, '2026-11-23 14:40:00', 1, 'Tuđi Kupac');

        $this->actingAs($this->admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Čekaju prihvatanje')
            ->assertSee('Petar Moj')
            ->assertDontSee('Tuđi Kupac')
            ->assertSee('Promet – poslednjih 14 dana')
            ->assertSee('Miljakovac');
    }

    public function test_sidebar_shows_only_existing_features_per_role(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.dashboard'))
            ->assertSee('Porudžbine uživo')
            ->assertSee('Sve porudžbine')
            ->assertSee('Proizvodi')
            ->assertDontSee(route('admin.categories.index'))
            ->assertDontSee(route('admin.users.index'));

        $editor = User::forceCreate([
            'name' => 'Editor', 'email' => 'editor@example.test', 'password' => Hash::make('password'), 'role' => 'editor',
        ]);

        $this->actingAs($editor)
            ->withSession(['restaurant_id' => $this->vracar->id])
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee(route('admin.categories.index'))
            ->assertSee(route('admin.users.index'))
            ->assertSee('Centralni administrator');
    }

    private function order(Restaurant $restaurant, string $status, float $total, string $createdAt, int $quantity = 1, string $name = 'Kupac'): Order
    {
        $order = new Order([
            'restaurant_id' => $restaurant->id,
            'status' => $status,
            'order_type' => 'takeaway',
            'total_price' => $total,
            'delivery_info' => ['ime' => $name],
        ]);
        $order->created_at = Carbon::parse($createdAt);
        $order->updated_at = Carbon::parse($createdAt);
        $order->save();

        OrderProduct::create([
            'order_id' => $order->id,
            'product_id' => $this->meal->id,
            'quantity' => $quantity,
            'details' => [],
            'unit_price' => $total / $quantity,
            'line_total' => $total,
        ]);

        return $order;
    }
}
