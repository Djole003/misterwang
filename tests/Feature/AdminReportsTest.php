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

/**
 * Admin Faza 5: izveštaji za period – izolacija po lokalu, editor, statusi i filteri datuma.
 */
class AdminReportsTest extends TestCase
{
    use RefreshDatabase;

    private Restaurant $miljakovac;

    private Restaurant $vracar;

    private User $admin;

    private User $editor;

    private Product $kungPao;

    private Product $water;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-23 15:00:00');

        $this->miljakovac = Restaurant::create(['name' => 'Miljakovac', 'slug' => 'miljakovac', 'is_active' => true]);
        $this->vracar = Restaurant::create(['name' => 'Vračar', 'slug' => 'vracar', 'is_active' => true]);

        $this->admin = $this->user('admin@example.test', 'admin', $this->miljakovac->id);
        $this->editor = $this->user('editor@example.test', 'editor');

        $category = Category::create(['name' => 'Jela', 'slug' => 'jela']);
        $this->kungPao = Product::create(['name' => 'Kung pao', 'price_delivery' => 1000, 'price_takeaway' => 900, 'category_id' => $category->id]);
        $this->water = Product::create(['name' => 'Voda', 'price_delivery' => 100, 'price_takeaway' => 100, 'category_id' => $category->id]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_report_counts_only_accepted_statuses_and_separates_rejected_and_cancelled(): void
    {
        $this->order($this->miljakovac, 'zavrsena', 1000, '2026-11-23 10:00:00');
        $this->order($this->miljakovac, 'u_pripremi', 600, '2026-11-22 12:00:00');
        $this->order($this->miljakovac, 'dostavlja_se', 800, '2026-11-21 12:00:00');
        $this->order($this->miljakovac, 'primljena', 400, '2026-11-23 14:00:00');
        $this->order($this->miljakovac, 'rejected', 5000, '2026-11-23 11:00:00');
        $this->order($this->miljakovac, 'rejected', 5000, '2026-11-20 11:00:00');
        $this->order($this->miljakovac, 'Otkazana', 7000, '2026-11-22 09:00:00');

        $report = app(RestaurantStatsService::class)->report($this->miljakovac->id, Carbon::parse('2026-11-17'), Carbon::parse('2026-11-23'));

        $this->assertSame(2400.0, $report['revenue']);              // 1000 + 600 + 800
        $this->assertSame(3, $report['accepted_orders']);
        $this->assertSame(800.0, $report['average_order_value']);
        $this->assertSame(2, $report['rejected_orders']);
        $this->assertSame(1, $report['cancelled_orders']);
        $this->assertSame(7, $report['total_orders']);
    }

    public function test_admin_sees_only_own_restaurant_even_with_tampered_session_or_scope(): void
    {
        $this->order($this->miljakovac, 'zavrsena', 1000, '2026-11-23 10:00:00');
        $this->order($this->vracar, 'zavrsena', 9999, '2026-11-23 10:00:00', 1, $this->water);

        $this->actingAs($this->admin)
            ->withSession(['restaurant_id' => $this->vracar->id])
            ->get(route('admin.reports', ['period' => 'today', 'scope' => 'all']))
            ->assertOk()
            ->assertViewHas('allRestaurants', false)
            ->assertViewHas('restaurant', fn (Restaurant $restaurant) => $restaurant->is($this->miljakovac))
            ->assertViewHas('report', fn (array $report) => $report['revenue'] === 1000.0)
            ->assertSee('Kung pao')
            ->assertDontSee('Voda')
            ->assertDontSee('9.999 RSD');
    }

    public function test_editor_sees_selected_restaurant_and_all_restaurants(): void
    {
        $this->order($this->miljakovac, 'zavrsena', 1000, '2026-11-23 10:00:00');
        $this->order($this->vracar, 'zavrsena', 500, '2026-11-23 10:00:00');

        $this->actingAs($this->editor)
            ->withSession(['restaurant_id' => $this->vracar->id])
            ->get(route('admin.reports', ['period' => 'today']))
            ->assertOk()
            ->assertViewHas('restaurant', fn (Restaurant $restaurant) => $restaurant->is($this->vracar))
            ->assertViewHas('report', fn (array $report) => $report['revenue'] === 500.0);

        $this->actingAs($this->editor)
            ->withSession(['restaurant_id' => $this->vracar->id])
            ->get(route('admin.reports', ['period' => 'today', 'scope' => 'all']))
            ->assertOk()
            ->assertViewHas('allRestaurants', true)
            ->assertViewHas('report', fn (array $report) => $report['revenue'] === 1500.0 && $report['accepted_orders'] === 2);
    }

    public function test_period_presets_filter_by_date(): void
    {
        $this->order($this->miljakovac, 'zavrsena', 100, '2026-11-23 00:10:00');   // danas
        $this->order($this->miljakovac, 'zavrsena', 200, '2026-11-22 23:50:00');   // juče
        $this->order($this->miljakovac, 'zavrsena', 400, '2026-11-17 08:00:00');   // 7. dan unazad
        $this->order($this->miljakovac, 'zavrsena', 800, '2026-11-16 08:00:00');   // van 7 dana
        $this->order($this->miljakovac, 'zavrsena', 1600, '2026-10-25 08:00:00');  // 30. dan unazad
        $this->order($this->miljakovac, 'zavrsena', 3200, '2026-10-24 08:00:00');  // van 30 dana

        $expected = ['today' => 100.0, 'yesterday' => 200.0, '7days' => 700.0, '30days' => 3100.0];

        foreach ($expected as $period => $revenue) {
            $this->actingAs($this->admin)
                ->get(route('admin.reports', ['period' => $period]))
                ->assertOk()
                ->assertViewHas('report', fn (array $report) => $report['revenue'] === $revenue);
        }

        // Podrazumevano: poslednjih 7 dana
        $this->actingAs($this->admin)
            ->get(route('admin.reports'))
            ->assertViewHas('period', '7days')
            ->assertViewHas('report', fn (array $report) => $report['revenue'] === 700.0);
    }

    public function test_custom_period_includes_both_days_and_every_day_in_chart(): void
    {
        $this->order($this->miljakovac, 'zavrsena', 300, '2026-11-10 09:00:00');
        $this->order($this->miljakovac, 'zavrsena', 500, '2026-11-12 22:00:00');
        $this->order($this->miljakovac, 'zavrsena', 900, '2026-11-13 09:00:00');   // van perioda

        $this->actingAs($this->admin)
            ->get(route('admin.reports', ['period' => 'custom', 'from' => '2026-11-10', 'to' => '2026-11-12']))
            ->assertOk()
            ->assertViewHas('report', function (array $report) {
                return $report['revenue'] === 800.0
                    && $report['by_day']->pluck('revenue')->all() === [300.0, 0.0, 500.0]   // dan bez prometa = 0
                    && $report['by_day']->pluck('date')->all() === ['2026-11-10', '2026-11-11', '2026-11-12'];
            });
    }

    public function test_custom_period_is_validated(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.reports', ['period' => 'custom', 'from' => '2026-11-12', 'to' => '2026-11-10']))
            ->assertRedirect(route('admin.reports'))
            ->assertSessionHasErrors('to');

        $this->actingAs($this->admin)
            ->get(route('admin.reports', ['period' => 'custom']))
            ->assertSessionHasErrors(['from', 'to']);

        $this->actingAs($this->admin)
            ->get(route('admin.reports', ['period' => 'custom', 'from' => '2025-01-01', 'to' => '2026-11-23']))
            ->assertSessionHasErrors('to');

        $this->actingAs($this->admin)
            ->get(route('admin.reports', ['period' => 'nesto']))
            ->assertSessionHasErrors('period');
    }

    public function test_top_products_by_quantity_use_saved_line_totals(): void
    {
        $this->order($this->miljakovac, 'zavrsena', 300, '2026-11-23 10:00:00', 3, $this->water);
        $this->order($this->miljakovac, 'zavrsena', 2000, '2026-11-23 11:00:00', 2, $this->kungPao);
        $this->order($this->miljakovac, 'rejected', 9000, '2026-11-23 12:00:00', 9, $this->kungPao);   // ne računa se

        $top = app(RestaurantStatsService::class)->report($this->miljakovac->id, Carbon::today(), Carbon::today())['top_products'];

        $this->assertSame(['Voda', 'Kung pao'], $top->pluck('name')->all());
        $this->assertSame([3, 2], $top->pluck('quantity')->all());
        $this->assertSame(2000.0, $top[1]->revenue);
    }

    public function test_reports_do_not_change_orders(): void
    {
        $order = $this->order($this->miljakovac, 'zavrsena', 1000, '2026-11-23 10:00:00');
        $before = $order->fresh()->toArray();

        $this->actingAs($this->admin)->get(route('admin.reports'))->assertOk();

        $this->assertSame($before, $order->fresh()->toArray());
    }

    public function test_customer_cannot_open_reports(): void
    {
        $this->actingAs($this->user('kupac@example.test', 'user'))
            ->get(route('admin.reports'))
            ->assertForbidden();
    }

    private function order(Restaurant $restaurant, string $status, float $total, string $createdAt, int $quantity = 1, ?Product $product = null): Order
    {
        $order = new Order([
            'restaurant_id' => $restaurant->id,
            'status' => $status,
            'order_type' => 'takeaway',
            'total_price' => $total,
            'delivery_info' => ['ime' => 'Kupac'],
        ]);
        $order->created_at = Carbon::parse($createdAt);
        $order->updated_at = Carbon::parse($createdAt);
        $order->save();

        OrderProduct::create([
            'order_id' => $order->id,
            'product_id' => ($product ?? $this->kungPao)->id,
            'quantity' => $quantity,
            'details' => [],
            'unit_price' => $total / $quantity,
            'line_total' => $total,
        ]);

        return $order;
    }

    private function user(string $email, string $role, ?int $restaurantId = null): User
    {
        return User::forceCreate([
            'name' => ucfirst($role), 'email' => $email, 'password' => Hash::make('password'),
            'role' => $role, 'restaurant_id' => $restaurantId,
        ]);
    }
}
