<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\OrderProduct;
use App\Models\Product;
use App\Models\Restaurant;
use App\Models\RestaurantProductStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Mešanje pirinča: opcije "Da" / "Ne" ("Da" podrazumevano), bez doplate, vidljivo u korpi i adminu.
 */
class RiceMixOptionTest extends TestCase
{
    use RefreshDatabase;

    private const AJAX = ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];

    private Restaurant $restaurant;

    private Product $meal;

    protected function setUp(): void
    {
        parent::setUp();

        $this->restaurant = Restaurant::create(['name' => 'Miljakovac', 'slug' => 'miljakovac', 'is_active' => true]);
        $category = Category::create(['name' => 'Jela sa mesom', 'slug' => 'jela-sa-mesom']);
        $this->meal = Product::create([
            'name' => 'Kung pao piletina', 'price_delivery' => 1000, 'price_takeaway' => 900,
            'category_id' => $category->id, 'has_rice_option' => true,
        ]);
        RestaurantProductStatus::create(['restaurant_id' => $this->restaurant->id, 'product_id' => $this->meal->id, 'is_available' => true]);
    }

    public function test_modal_shows_simple_yes_no_options_with_yes_as_default(): void
    {
        $this->withSession(['restaurant_id' => $this->restaurant->id, 'order_type' => 'delivery'])
            ->get(route('index'))
            ->assertOk()
            ->assertSee('Mešanje pirinča')
            ->assertSee('<input type="radio" name="mw_rice" value="da" x-model="options.mix_rice"><span>Da</span>', false)
            ->assertSee('<input type="radio" name="mw_rice" value="ne" x-model="options.mix_rice"><span>Ne</span>', false)
            ->assertDontSee('Da, umešaj')
            ->assertDontSee('Ne, odvojeno');

        // "Da" se automatski bira pri dodavanju novog jela sa pirinčem
        $this->assertStringContainsString("this.options.mix_rice = 'da';", file_get_contents(public_path('js/order-app.js')));
    }

    public function test_choice_is_saved_in_cart_without_any_surcharge(): void
    {
        $session = ['restaurant_id' => $this->restaurant->id, 'order_type' => 'delivery'];

        $this->withSession($session)
            ->post(route('cart.add'), ['product_id' => $this->meal->id, 'quantity' => 1, 'mix_rice' => 'da'], self::AJAX)
            ->assertOk()
            ->assertJsonPath('cart.items.0.options', ['Pirinač: meša se'])
            ->assertJsonPath('cart.items.0.unit_price', 850);   // 1000 − 15%, bez doplate

        $this->post(route('cart.add'), ['product_id' => $this->meal->id, 'quantity' => 1, 'mix_rice' => 'ne'], self::AJAX)
            ->assertOk()
            ->assertJsonPath('cart.items.1.options', ['Pirinač: ne meša se'])
            ->assertJsonPath('cart.items.1.unit_price', 850);

        $this->assertSame(['da', 'ne'], array_column(array_column(session('cart'), 'details'), 'mix_rice'));
    }

    public function test_choice_is_visible_to_restaurant_in_admin_panel(): void
    {
        $admin = User::forceCreate([
            'name' => 'Admin', 'email' => 'admin@example.test', 'password' => Hash::make('password'),
            'role' => 'admin', 'restaurant_id' => $this->restaurant->id,
        ]);

        $yes = $this->order('da');
        $no = $this->order('ne');

        $this->actingAs($admin)
            ->get(route('admin.orders.index'))
            ->assertOk()
            ->assertSeeText('Pirinač: meša se')
            ->assertSeeText('Pirinač: ne meša se');

        $this->actingAs($admin)->get(route('admin.orders.details', $yes->id))->assertSeeText('Pirinač: meša se');
        $this->actingAs($admin)->get(route('admin.orders.details', $no->id))->assertSeeText('Pirinač: ne meša se');
    }

    private function order(string $mixRice): Order
    {
        $order = Order::create([
            'restaurant_id' => $this->restaurant->id,
            'status' => 'primljena',
            'order_type' => 'takeaway',
            'total_price' => 765,
            'delivery_info' => ['ime' => 'Kupac'],
        ]);

        OrderProduct::create([
            'order_id' => $order->id,
            'product_id' => $this->meal->id,
            'quantity' => 1,
            'details' => ['mix_rice' => $mixRice],
            'unit_price' => 765,
            'line_total' => 765,
        ]);

        return $order;
    }
}
