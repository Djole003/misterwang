<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckRestaurantOpen;
use App\Models\AddOn;
use App\Models\Category;
use App\Models\Product;
use App\Models\Restaurant;
use App\Models\RestaurantProductStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CartDrawerTest extends TestCase
{
    use RefreshDatabase;

    private const AJAX = ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];

    private Restaurant $restaurant;

    private Restaurant $otherRestaurant;

    private Product $meal;

    private Product $drink;

    private AddOn $addOn;

    protected function setUp(): void
    {
        parent::setUp();

        $this->restaurant = Restaurant::create(['name' => 'Miljakovac', 'slug' => 'miljakovac', 'is_active' => true]);
        $this->otherRestaurant = Restaurant::create(['name' => 'Vračar', 'slug' => 'vracar', 'is_active' => true]);

        $meals = Category::create(['name' => 'Jela sa mesom', 'slug' => 'jela-sa-mesom']);
        $drinks = Category::create(['name' => 'Piće', 'slug' => 'pice']);

        $this->addOn = AddOn::create(['name' => 'Pirinač', 'price' => 150]);
        $meals->addOns()->attach($this->addOn);

        $this->meal = Product::create([
            'name' => 'Kung pao piletina', 'price_delivery' => 1000, 'price_takeaway' => 900,
            'category_id' => $meals->id, 'has_size' => true, 'has_sos' => true,
        ]);
        $this->drink = Product::create([
            'name' => 'Coca cola', 'price_delivery' => 150, 'price_takeaway' => 150, 'category_id' => $drinks->id,
        ]);

        $this->localPrice($this->restaurant, $this->meal, 1000, 900);
        $this->localPrice($this->restaurant, $this->drink, 100, 100);
        $this->localPrice($this->otherRestaurant, $this->meal, 1200, 1100);
        $this->localPrice($this->otherRestaurant, $this->drink, 150, 150);
    }

    public function test_adding_dish_with_options_returns_server_priced_cart_and_ignores_client_price(): void
    {
        $this->withSession(['restaurant_id' => $this->restaurant->id, 'order_type' => 'delivery'])
            ->post(route('cart.add'), [
                'product_id' => $this->meal->id,
                'quantity' => 2,
                'size' => 'velika',
                'sos' => 'Soja',
                'addons' => [$this->addOn->id],
                'notes' => 'bez luka',
                'price' => 1,             // klijent ne sme da utiče na cenu
                'unit_price' => 1,
            ], self::AJAX)
            ->assertOk()
            ->assertJsonPath('cart_count', 1)
            ->assertJsonPath('cart.items.0.name', 'Kung pao piletina')
            ->assertJsonPath('cart.items.0.options', ['Veličina: Velika', 'Sos: Soja', 'Dodaci: Pirinač'])
            ->assertJsonPath('cart.items.0.notes', 'bez luka')
            // 1000 − 15% = 850 + 200 (velika) + 150 (dodatak) = 1200 × 2
            ->assertJsonPath('cart.items.0.unit_price', 1200)
            ->assertJsonPath('cart.items.0.line_total', 2400)
            ->assertJsonPath('cart.discount_total', 300)
            ->assertJsonPath('cart_total', 2400);
    }

    public function test_only_offered_sauces_and_meats_are_accepted(): void
    {
        $this->withSession(['restaurant_id' => $this->restaurant->id])
            ->post(route('cart.add'), [
                'product_id' => $this->meal->id,
                'quantity' => 1,
                'sos' => '<script>alert(1)</script>',
                'meat' => 'Nepostojeće meso',
            ], self::AJAX)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['sos', 'meat']);

        $this->assertNull(session('cart'));
    }

    public function test_cart_data_returns_items_and_totals(): void
    {
        $this->withSession([
            'restaurant_id' => $this->restaurant->id,
            'cart' => [
                ['product_id' => $this->drink->id, 'quantity' => 3, 'details' => []],
                ['product_id' => $this->meal->id, 'quantity' => 1, 'details' => ['size' => 'mala', 'sos' => 'Tomato']],
            ],
        ])
            ->getJson(route('cart.data'))
            ->assertOk()
            ->assertJsonPath('cart.count', 2)
            ->assertJsonPath('cart.items.0.line_total', 300)   // lokalna cena pića 100
            ->assertJsonPath('cart.items.1.unit_price', 850)
            ->assertJsonPath('cart.products_total', 1150);
    }

    public function test_quantity_can_be_changed_and_is_validated(): void
    {
        $session = [
            'restaurant_id' => $this->restaurant->id,
            'cart' => [['product_id' => $this->drink->id, 'quantity' => 1, 'details' => []]],
        ];

        $this->withSession($session)
            ->patchJson(route('cart.quantity', 0), ['quantity' => 4], self::AJAX)
            ->assertOk()
            ->assertJsonPath('cart.items.0.quantity', 4)
            ->assertJsonPath('cart_total', 400);

        $this->patchJson(route('cart.quantity', 0), ['quantity' => 0], self::AJAX)->assertUnprocessable();
        $this->patchJson(route('cart.quantity', 0), ['quantity' => 51], self::AJAX)->assertUnprocessable();
        $this->patchJson(route('cart.quantity', 7), ['quantity' => 2], self::AJAX)->assertNotFound();

        $this->assertSame(4, session('cart')[0]['quantity']);
    }

    public function test_item_can_be_edited_in_place(): void
    {
        $this->withSession([
            'restaurant_id' => $this->restaurant->id,
            'cart' => [['product_id' => $this->meal->id, 'quantity' => 1, 'details' => ['size' => 'mala', 'sos' => 'Tomato']]],
        ])
            ->putJson(route('cart.update', 0), [
                'quantity' => 2,
                'size' => 'velika',
                'sos' => 'Sečuan',
                'spice' => 'Srednje ljuto',          // uz sečuan sos ljutina je obavezna
                'addons' => [$this->addOn->id],
                'product_id' => $this->drink->id,  // proizvod se ne menja izmenom
            ], self::AJAX)
            ->assertOk()
            ->assertJsonPath('cart.items.0.product_id', $this->meal->id)
            ->assertJsonPath('cart.items.0.details.size', 'velika')
            ->assertJsonPath('cart.items.0.details.addons', [$this->addOn->id])
            ->assertJsonPath('cart.items.0.line_total', 2400);
    }

    public function test_item_can_be_removed_via_json_and_old_cart_page_still_redirects(): void
    {
        $cart = [
            ['product_id' => $this->drink->id, 'quantity' => 1, 'details' => []],
            ['product_id' => $this->meal->id, 'quantity' => 1, 'details' => ['size' => 'mala']],
        ];

        $this->withSession(['restaurant_id' => $this->restaurant->id, 'cart' => $cart])
            ->deleteJson(route('order.remove', 0), [], self::AJAX)
            ->assertOk()
            ->assertJsonPath('cart.count', 1)
            ->assertJsonPath('cart.items.0.product_id', $this->meal->id);

        $this->delete(route('order.remove', 0))
            ->assertRedirect(route('order.cart'));

        $this->assertSame([], session('cart'));

        $this->deleteJson(route('order.remove', 5), [], self::AJAX)->assertNotFound();
    }

    public function test_cart_prices_follow_order_type_and_restaurant(): void
    {
        $session = [
            'restaurant_id' => $this->restaurant->id,
            'order_type' => 'delivery',
            'cart' => [['product_id' => $this->meal->id, 'quantity' => 1, 'details' => ['size' => 'mala']]],
        ];

        $this->withSession($session)->getJson(route('cart.data'))->assertJsonPath('cart_total', 850);

        $this->get('/select-order-type/takeaway');
        $this->getJson(route('cart.data'))->assertJsonPath('cart_total', 765);       // 900 − 15%

        $this->withSession(['restaurant_id' => $this->otherRestaurant->id]);
        $this->getJson(route('cart.data'))->assertJsonPath('cart_total', 935);       // lokalna 1100 − 15%
    }

    public function test_page_renders_cart_drawer_and_checkout_still_works(): void
    {
        $this->withSession(['restaurant_id' => $this->restaurant->id])
            ->get(route('index'))
            ->assertOk()
            ->assertSee('id="cartDrawer"', false)
            ->assertSee('Korpa je prazna')
            ->assertSee(route('order.checkout'), false);

        $this->withoutMiddleware(CheckRestaurantOpen::class)
            ->withSession([
                'restaurant_id' => $this->restaurant->id,
                'order_type' => 'takeaway',
                'cart' => [['product_id' => $this->drink->id, 'quantity' => 2, 'details' => []]],
            ])
            ->get(route('order.checkout'))
            ->assertOk()
            ->assertSee('200 RSD');
    }

    private function localPrice(Restaurant $restaurant, Product $product, float $delivery, float $takeaway): void
    {
        RestaurantProductStatus::create([
            'restaurant_id' => $restaurant->id,
            'product_id' => $product->id,
            'is_available' => true,
            'price_delivery' => $delivery,
            'price_takeaway' => $takeaway,
        ]);
    }
}
