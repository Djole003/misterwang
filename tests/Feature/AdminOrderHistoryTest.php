<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Restaurant;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Admin → "Sve porudžbine": pretraga, filteri, izolacija po lokalu i promet.
 */
class AdminOrderHistoryTest extends TestCase
{
    use RefreshDatabase;

    private Restaurant $miljakovac;

    private Restaurant $vracar;

    private User $editor;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->miljakovac = Restaurant::create(['name' => 'Miljakovac', 'slug' => 'miljakovac', 'is_active' => true]);
        $this->vracar = Restaurant::create(['name' => 'Vračar', 'slug' => 'vracar', 'is_active' => true]);

        $this->editor = User::forceCreate([
            'name' => 'Editor', 'email' => 'editor@example.test', 'password' => Hash::make('password'), 'role' => 'editor',
        ]);
        $this->admin = User::forceCreate([
            'name' => 'Admin', 'email' => 'admin@example.test', 'password' => Hash::make('password'),
            'role' => 'admin', 'restaurant_id' => $this->miljakovac->id,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_all_statuses_are_listed_and_revenue_counts_only_accepted_orders(): void
    {
        $this->order($this->miljakovac, 'zavrsena', 1000, 'Ana');
        $cancelled = $this->order($this->miljakovac, 'Otkazana', 700, 'Bojan');
        $this->order($this->miljakovac, 'primljena', 333, 'Ceca');
        $this->order($this->miljakovac, 'rejected', 450, 'Dejan', ['rejection_reason' => 'Tehnički problem']);
        $this->order($this->miljakovac, 'u_pripremi', 200, 'Eva', ['ready_at' => Carbon::parse('2026-11-23 18:45:00')]);

        $response = $this->actingAs($this->editor)
            ->get(route('admin.orders.history'))
            ->assertOk()
            ->assertSee('#'.$cancelled->id)
            ->assertSee('Otkazana')
            ->assertSee('Odbijena')
            ->assertSee('Razlog: Tehnički problem')
            ->assertSee('Na čekanju')
            ->assertSee('Spremno oko 18:45')
            ->assertSee('1.000 RSD');

        // Promet: završena + u pripremi (bez čekanja, odbijenih i otkazanih)
        $this->assertEquals(1200, $response->viewData('totalRevenue'));
        $this->assertSame(5, $response->viewData('resultCount'));
    }

    public function test_search_by_order_number_name_and_phone(): void
    {
        $marko = $this->order($this->miljakovac, 'zavrsena', 500, 'Marko Marković', ['telefon' => '064 123-4567']);
        $this->order($this->miljakovac, 'zavrsena', 600, 'Jovana Jović', ['telefon' => '0601112233']);

        $this->assertResultIds(['q' => '#'.$marko->id], [$marko->id]);
        $this->assertResultIds(['q' => 'marković'], [$marko->id]);
        $this->assertResultIds(['q' => 'MARKO'], [$marko->id]);
        $this->assertResultIds(['q' => '0641234567'], [$marko->id]);   // telefon bez razmaka i crtica
        $this->assertResultIds(['q' => 'nepostojeći kupac'], []);
    }

    public function test_status_type_and_date_filters(): void
    {
        Carbon::setTestNow('2026-11-23 15:00:00');

        $today = $this->order($this->miljakovac, 'zavrsena', 500, 'Danas', ['order_type' => 'delivery']);
        $old = $this->order($this->miljakovac, 'rejected', 500, 'Staro', ['created_at' => Carbon::parse('2026-11-01 12:00:00')]);
        $cancelled = $this->order($this->miljakovac, 'Otkazana', 500, 'Otkazano');

        $this->assertResultIds(['status' => 'rejected'], [$old->id]);
        $this->assertResultIds(['status' => 'otkazana'], [$cancelled->id]);
        $this->assertResultIds(['type' => 'delivery'], [$today->id]);
        $this->assertResultIds(['period' => 'today'], [$today->id, $cancelled->id]);
        $this->assertResultIds(['from' => '2026-11-01', 'to' => '2026-11-02'], [$old->id]);
    }

    public function test_invalid_filter_values_are_rejected(): void
    {
        $this->actingAs($this->editor)
            ->get(route('admin.orders.history', ['status' => 'hack', 'type' => 'x']))
            ->assertSessionHasErrors(['status', 'type']);
    }

    public function test_admin_sees_only_own_restaurant_even_with_restaurant_parameter(): void
    {
        $own = $this->order($this->miljakovac, 'zavrsena', 500, 'Moj Kupac');
        $foreign = $this->order($this->vracar, 'zavrsena', 900, 'Tuđi Kupac');

        $response = $this->actingAs($this->admin)
            ->get(route('admin.orders.history', ['restaurant' => $this->vracar->id]))
            ->assertOk()
            ->assertSee('Moj Kupac')
            ->assertDontSee('Tuđi Kupac');

        $this->assertSame([$own->id], collect($response->viewData('orders')->items())->pluck('id')->all());

        // Pretraga po broju tuđe porudžbine ne vraća ništa
        $this->actingAs($this->admin)
            ->get(route('admin.orders.history', ['q' => (string) $foreign->id]))
            ->assertDontSee('Tuđi Kupac');
    }

    public function test_editor_can_filter_by_restaurant(): void
    {
        $this->order($this->miljakovac, 'zavrsena', 500, 'Kupac M');
        $foreign = $this->order($this->vracar, 'zavrsena', 900, 'Kupac V');

        $this->assertResultIds(['restaurant' => $this->vracar->id], [$foreign->id]);

        $this->actingAs($this->editor)
            ->get(route('admin.orders.history'))
            ->assertSee('Svi lokali')
            ->assertSee('Kupac M')
            ->assertSee('Kupac V');
    }

    public function test_pagination_keeps_filters_in_query_string(): void
    {
        foreach (range(1, 22) as $i) {
            $this->order($this->miljakovac, 'zavrsena', 100, 'Kupac '.$i);
        }

        $response = $this->actingAs($this->editor)
            ->get(route('admin.orders.history', ['status' => 'zavrsena', 'type' => 'takeaway']))
            ->assertOk();

        $this->assertSame(22, $response->viewData('resultCount'));
        $this->assertStringContainsString('status=zavrsena', $response->viewData('orders')->nextPageUrl());
        $this->assertStringContainsString('type=takeaway', $response->viewData('orders')->nextPageUrl());
    }

    /**
     * @param  array<string, mixed>  $query
     * @param  list<int>  $expectedIds
     */
    private function assertResultIds(array $query, array $expectedIds): void
    {
        $orders = $this->actingAs($this->editor)
            ->get(route('admin.orders.history', $query))
            ->assertOk()
            ->viewData('orders');

        $this->assertEqualsCanonicalizing($expectedIds, collect($orders->items())->pluck('id')->all(), 'Filter: '.json_encode($query));
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function order(Restaurant $restaurant, string $status, float $total, string $name, array $extra = []): Order
    {
        $order = new Order([
            'restaurant_id' => $restaurant->id,
            'status' => $status,
            'order_type' => $extra['order_type'] ?? 'takeaway',
            'total_price' => $total,
            'delivery_info' => ['ime' => $name, 'telefon' => $extra['telefon'] ?? null],
        ]);

        foreach (['rejection_reason', 'ready_at', 'created_at'] as $field) {
            if (array_key_exists($field, $extra)) {
                $order->{$field} = $extra[$field];
            }
        }

        $order->save();

        return $order;
    }
}
