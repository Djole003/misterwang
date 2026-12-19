<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\OrderProduct;
use App\Models\Product;
use App\Models\Restaurant;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Ekran "Porudžbine uživo" (POS/KDS izgled): kolone, brojači, podaci porudžbine i dugmad za postojeće akcije.
 */
class AdminLiveOrdersPageTest extends TestCase
{
    use RefreshDatabase;

    private Restaurant $restaurant;

    private User $admin;

    private Product $meal;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-30 12:00:00');

        $this->restaurant = Restaurant::create(['name' => 'Miljakovac', 'slug' => 'miljakovac', 'is_active' => true]);
        $this->admin = User::forceCreate([
            'name' => 'Admin', 'email' => 'admin@example.test', 'password' => Hash::make('password'),
            'role' => 'admin', 'restaurant_id' => $this->restaurant->id,
        ]);

        $category = Category::create(['name' => 'Jela sa mesom', 'slug' => 'jela-sa-mesom']);
        $this->meal = Product::create(['name' => 'Meso u sečuan sosu', 'price_delivery' => 1000, 'price_takeaway' => 900, 'category_id' => $category->id]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_page_shows_both_columns_with_counters_and_mobile_tabs(): void
    {
        $this->order('primljena', '2026-11-30 11:50:00');
        $this->order('primljena', '2026-11-30 11:55:00');
        $this->order('u_pripremi', '2026-11-30 11:30:00', ['ready_at' => '2026-11-30 12:20:00']);

        $this->actingAs($this->admin)
            ->get(route('admin.orders.index'))
            ->assertOk()
            ->assertSee('id="waiting-column"', false)
            ->assertSee('id="preparing-column"', false)
            ->assertSee('data-kds-count="2"', false)
            ->assertSee('data-kds-count="1"', false)
            ->assertSee('data-kds-tab="waiting"', false)
            ->assertSee('data-kds-tab="preparing"', false)
            ->assertSeeInOrder(['Na čekanju', 'U pripremi']);
    }

    public function test_waiting_order_card_shows_all_details_and_accept_reject_actions(): void
    {
        $order = $this->order('primljena', '2026-11-30 11:52:00', [], [
            'ime' => 'Petar Petrović', 'telefon' => '064 123 4567', 'adresa' => 'Borska 45', 'napomena' => 'Zvono ne radi',
        ]);

        $this->actingAs($this->admin)
            ->get(route('admin.orders.index'))
            ->assertOk()
            ->assertSee('#'.$order->id)
            ->assertSee('11:52')
            ->assertSee('pre 8 min')
            ->assertSee('Petar Petrović')
            ->assertSee('href="tel:0641234567"', false)
            ->assertSee('Borska 45')
            ->assertSee('Zelena · +150 RSD')
            ->assertSee('Napomena kupca:')
            ->assertSee('Zvono ne radi')
            ->assertSee('2×')
            ->assertSee('Meso u sečuan sosu')
            ->assertSee('Ljutina:')
            ->assertSee('Jako ljuto')
            ->assertSee('Meso:')
            ->assertSee('Piletina')
            ->assertSee('Poruka kuvaru:')
            ->assertSee('1.850 RSD')
            ->assertSee('data-status="primljena"', false)
            ->assertSee('open-accept-modal', false)
            ->assertSee('open-reject-modal', false)
            ->assertSee('id="acceptOrderModal"', false)
            ->assertSee('id="rejectOrderModal"', false);
    }

    public function test_preparing_order_card_shows_countdown_and_ready_action(): void
    {
        $this->order('u_pripremi', '2026-11-30 11:30:00', ['ready_at' => '2026-11-30 12:20:00'], ['ime' => 'Ana', 'telefon' => '060 111 2222']);

        $this->actingAs($this->admin)
            ->get(route('admin.orders.index'))
            ->assertOk()
            ->assertSee('data-status="u_pripremi"', false)
            ->assertSee('data-countdown-box', false)
            ->assertSee('class="kds-countdown__time countdown"', false)
            ->assertSee('u 12:20')
            ->assertSee('late-badge', false)
            // Dostava: "Spremno za dostavu" otvara izbor vremena dostave
            ->assertSee('class="kds-btn is-ready open-delivery-modal"', false)
            ->assertDontSee('class="kds-btn is-accept open-accept-modal"', false);
    }

    public function test_order_details_modal_uses_readable_labels_and_formatting(): void
    {
        $order = $this->order('dostavlja_se', '2026-11-30 11:00:00', [], [
            'ime' => 'Petar Petrović', 'telefon' => '064 123 4567', 'adresa' => 'Borska 45', 'napomena' => 'Zvono ne radi',
        ]);

        $this->actingAs($this->admin)
            ->get(route('admin.orders.details', $order->id))
            ->assertOk()
            ->assertSee('Porudžbina #'.$order->id)
            ->assertSee('30.11.2026. u 11:00')
            ->assertSee('U dostavi')           // ne "dostavlja_se"
            ->assertDontSee('dostavlja_se')
            ->assertSee('Dostava')             // ne "delivery"
            ->assertDontSee('>delivery<', false)
            ->assertSee('Petar Petrović')
            ->assertSee('href="tel:0641234567"', false)
            ->assertSee('Borska 45')
            ->assertSee('Zelena')
            ->assertSee('Zvono ne radi')
            ->assertSeeText('Ljutina: Jako ljuto')
            ->assertSeeText('Meso: Piletina')
            ->assertSeeText('Poruka kuvaru: bez luka')
            ->assertSee('1.700 RSD')           // proizvodi (srpski format hiljada)
            ->assertSee('150 RSD')             // dostava
            ->assertSee('1.850 RSD');          // ukupno
    }

    public function test_order_details_escape_customer_input(): void
    {
        $order = $this->order('zavrsena', '2026-11-30 11:00:00', [], ['ime' => '<script>alert(1)</script>']);

        $this->actingAs($this->admin)
            ->get(route('admin.orders.details', $order->id))
            ->assertOk()
            ->assertSee('Završena')
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('&lt;script&gt;', false);
    }

    public function test_empty_columns_show_friendly_message(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.orders.index'))
            ->assertOk()
            ->assertSee('Nema novih narudžbina')
            ->assertSee('Nema porudžbina u pripremi');
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  array<string, mixed>  $customer
     */
    private function order(string $status, string $createdAt, array $attributes = [], array $customer = []): Order
    {
        $order = new Order([
            'restaurant_id' => $this->restaurant->id,
            'status' => $status,
            'order_type' => 'delivery',
            'total_price' => 1850,
            'delivery_zone' => 'Zelena',
            'delivery_price' => 150,
            'delivery_info' => $customer + ['ime' => 'Kupac', 'telefon' => '060 000 0000', 'adresa' => 'Adresa 1'],
        ]);
        $order->created_at = Carbon::parse($createdAt);
        $order->updated_at = Carbon::parse($createdAt);
        foreach ($attributes as $key => $value) {
            $order->{$key} = $value;
        }
        $order->save();

        OrderProduct::create([
            'order_id' => $order->id,
            'product_id' => $this->meal->id,
            'quantity' => 2,
            'details' => ['meat' => 'Piletina', 'spice' => 'Jako ljuto', 'notes' => 'bez luka'],
            'unit_price' => 850,
            'line_total' => 1700,
        ]);

        return $order;
    }
}
