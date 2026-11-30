<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\OrderProduct;
use App\Models\Product;
use App\Models\RadnoVreme;
use App\Models\Restaurant;
use App\Models\RestaurantProductStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Obavezan izbor ljutine za sečuan jela: korpa, izmena stavke, porudžbina i prikaz kupcu i restoranu.
 */
class SichuanSpiceLevelTest extends TestCase
{
    use RefreshDatabase;

    private const AJAX = ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];

    private Restaurant $restaurant;

    private Product $sichuan;

    private Product $crispy;

    protected function setUp(): void
    {
        parent::setUp();

        $this->restaurant = Restaurant::create(['name' => 'Miljakovac', 'slug' => 'miljakovac', 'is_active' => true]);

        foreach (range(0, 6) as $day) {
            $hours = new RadnoVreme(['dan' => $day, 'otvara_se' => '00:00:00', 'zatvara_se' => '00:00:00']);
            $hours->restaurant_id = $this->restaurant->id;
            $hours->save();
        }

        $meals = Category::create(['name' => 'Jela sa mesom', 'slug' => 'jela-sa-mesom']);

        $this->sichuan = Product::create([
            'name' => 'Meso u sečuan sosu', 'price_delivery' => 1000, 'price_takeaway' => 900,
            'category_id' => $meals->id, 'has_meat' => true, 'has_spice_level' => true,
        ]);
        $this->crispy = Product::create([
            'name' => 'Hrskava piletina', 'price_delivery' => 1000, 'price_takeaway' => 900,
            'category_id' => $meals->id, 'has_sos' => true,
        ]);

        foreach ([$this->sichuan, $this->crispy] as $product) {
            RestaurantProductStatus::create(['restaurant_id' => $this->restaurant->id, 'product_id' => $product->id, 'is_available' => true]);
        }
    }

    public function test_spice_level_is_required_for_sichuan_dish(): void
    {
        $this->orderSession()
            ->post(route('cart.add'), ['product_id' => $this->sichuan->id, 'quantity' => 1, 'meat' => 'Piletina'], self::AJAX)
            ->assertUnprocessable()
            ->assertJsonPath('errors.spice.0', 'Izaberite ljutinu.');

        $this->assertSame([], session('cart', []));
    }

    public function test_only_offered_spice_levels_are_accepted(): void
    {
        $this->orderSession()
            ->post(route('cart.add'), ['product_id' => $this->sichuan->id, 'quantity' => 1, 'meat' => 'Piletina', 'spice' => 'Vatreno'], self::AJAX)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('spice');
    }

    public function test_spice_level_is_saved_in_cart_and_shown_in_drawer(): void
    {
        $this->orderSession()
            ->post(route('cart.add'), ['product_id' => $this->sichuan->id, 'quantity' => 1, 'meat' => 'Piletina', 'spice' => 'Jako ljuto'], self::AJAX)
            ->assertOk()
            ->assertJsonPath('cart.items.0.options', ['Meso: Piletina', 'Ljutina: Jako ljuto'])
            ->assertJsonPath('cart.items.0.details.spice', 'Jako ljuto')
            ->assertJsonPath('cart.items.0.unit_price', 765);   // preuzimanje 900 − 15%, ljutina ne menja cenu

        $this->assertSame('Jako ljuto', session('cart')[0]['details']['spice']);
    }

    public function test_sichuan_sauce_on_other_dish_requires_spice_and_other_sauces_drop_it(): void
    {
        // "Sečuan piletina": jelo sa izabranim sečuan sosom
        $this->orderSession()
            ->post(route('cart.add'), ['product_id' => $this->crispy->id, 'quantity' => 1, 'sos' => 'Sečuan'], self::AJAX)
            ->assertUnprocessable()
            ->assertJsonPath('errors.spice.0', 'Izaberite ljutinu.');

        $this->orderSession()
            ->post(route('cart.add'), ['product_id' => $this->crispy->id, 'quantity' => 1, 'sos' => 'Sečuan', 'spice' => 'Blago ljuto'], self::AJAX)
            ->assertOk()
            ->assertJsonPath('cart.items.0.options', ['Sos: Sečuan', 'Ljutina: Blago ljuto']);

        // Drugi sos – ljutina nije potrebna i ne čuva se
        $this->post(route('cart.add'), ['product_id' => $this->crispy->id, 'quantity' => 1, 'sos' => 'Soja', 'spice' => 'Jako ljuto'], self::AJAX)
            ->assertOk()
            ->assertJsonPath('cart.items.1.options', ['Sos: Soja']);

        $this->assertNull(session('cart')[1]['details']['spice']);
    }

    public function test_editing_cart_item_keeps_spice_required(): void
    {
        $this->orderSession(['cart' => [[
            'product_id' => $this->sichuan->id, 'quantity' => 1,
            'details' => ['meat' => 'Piletina', 'spice' => 'Blago ljuto'],
        ]]])
            ->putJson(route('cart.update', 0), ['quantity' => 2, 'meat' => 'Piletina'], self::AJAX)
            ->assertUnprocessable()
            ->assertJsonPath('errors.spice.0', 'Izaberite ljutinu.');

        $this->putJson(route('cart.update', 0), ['quantity' => 2, 'meat' => 'Svinjetina', 'spice' => 'Srednje ljuto'], self::AJAX)
            ->assertOk()
            ->assertJsonPath('cart.items.0.options', ['Meso: Svinjetina', 'Ljutina: Srednje ljuto']);
    }

    public function test_spice_level_is_stored_in_order_and_visible_to_customer_and_restaurant(): void
    {
        $customer = User::forceCreate(['name' => 'Kupac', 'email' => 'kupac@example.test', 'password' => Hash::make('password'), 'role' => 'user']);
        $admin = User::forceCreate(['name' => 'Admin', 'email' => 'admin@example.test', 'password' => Hash::make('password'), 'role' => 'admin', 'restaurant_id' => $this->restaurant->id]);

        $this->actingAs($customer)
            ->orderSession(['cart' => [[
                'product_id' => $this->sichuan->id, 'quantity' => 1,
                'details' => ['meat' => 'Piletina', 'spice' => 'Srednje ljuto'],
            ]]])
            ->postJson(route('order.submit'), ['ime' => 'Kupac', 'order_token' => 'spice-1'])
            ->assertOk();

        $item = OrderProduct::sole();
        $this->assertSame('Srednje ljuto', $item->details['spice']);
        $this->assertEquals(765, $item->unit_price);

        // Kupac – Moje narudžbine
        $this->actingAs($customer)
            ->get(route('user.orders.index'))
            ->assertSee('Ljutina: Srednje ljuto');

        // Restoran – porudžbine uživo
        $this->actingAs($admin)
            ->get(route('admin.orders.index'))
            ->assertSee('Ljutina:')
            ->assertSee('Srednje ljuto');

        // Restoran – detalji porudžbine
        $this->actingAs($admin)
            ->get(route('admin.orders.details', Order::sole()->id))
            ->assertSeeText('Ljutina: Srednje ljuto');
    }

    public function test_order_without_spice_level_is_rejected(): void
    {
        // Npr. korpa iz vremena pre uvođenja ljutine ili ponovljena stara porudžbina
        $this->orderSession(['cart' => [[
            'product_id' => $this->sichuan->id, 'quantity' => 1, 'details' => ['meat' => 'Piletina'],
        ]]])
            ->postJson(route('order.submit'), ['ime' => 'Kupac', 'order_token' => 'spice-2'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.cart', fn ($message) => str_contains(implode(' ', (array) $message), 'Izaberite ljutinu za: Meso u sečuan sosu'));

        $this->assertSame(0, Order::count());
    }

    public function test_spice_option_is_offered_on_order_page(): void
    {
        $this->orderSession()
            ->get(route('index'))
            ->assertOk()
            ->assertSee('Ljutina')
            ->assertSee('Srednje ljuto');
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function orderSession(array $extra = []): static
    {
        return $this->withSession(['restaurant_id' => $this->restaurant->id, 'order_type' => 'takeaway', ...$extra]);
    }
}
