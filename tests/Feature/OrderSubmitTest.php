<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\DeliveryZone;
use App\Models\Order;
use App\Models\Product;
use App\Models\RadnoVreme;
use App\Models\Restaurant;
use App\Models\RestaurantProductStatus;
use App\Services\RestaurantStatusService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OrderSubmitTest extends TestCase
{
    use RefreshDatabase;

    private Restaurant $restaurant;

    private Product $meal;

    private Product $drink;

    protected function setUp(): void
    {
        parent::setUp();

        $this->restaurant = Restaurant::create(['name' => 'Miljakovac', 'slug' => 'miljakovac', 'is_active' => true]);

        // Radi 24h svaki dan
        foreach (range(0, 6) as $day) {
            $hours = new RadnoVreme(['dan' => $day, 'otvara_se' => '00:00:00', 'zatvara_se' => '00:00:00']);
            $hours->restaurant_id = $this->restaurant->id;
            $hours->save();
        }

        $meals = Category::create(['name' => 'Jela sa mesom', 'slug' => 'jela-sa-mesom']);
        $drinks = Category::create(['name' => 'Piće', 'slug' => 'pice']);

        $this->meal = Product::create(['name' => 'Kung pao', 'price_delivery' => 1000, 'price_takeaway' => 900, 'category_id' => $meals->id, 'has_size' => true]);
        $this->drink = Product::create(['name' => 'Coca cola', 'price_delivery' => 150, 'price_takeaway' => 150, 'category_id' => $drinks->id]);

        $this->setProductStatus($this->meal, true, 1000, 900);
        $this->setProductStatus($this->drink, true, 100, 100);

        $this->restaurant->update(['charges_delivery' => true]);   // lokal naplaćuje dostavu (restaurants.charges_delivery)

        DeliveryZone::create([
            'restaurant_id' => $this->restaurant->id,
            'name' => 'Zona 1',
            'price' => 200,
            'minimum_amount' => 1000,
            'polygon' => [
                ['lat' => 44.0, 'lng' => 20.0], ['lat' => 45.0, 'lng' => 20.0],
                ['lat' => 45.0, 'lng' => 21.0], ['lat' => 44.0, 'lng' => 21.0],
            ],
        ]);

    }

    /** Nominatim vraća koordinate unutar ili van zone (bez pravog poziva ka internetu). */
    private function fakeGeocoding(bool $insideZone = true): void
    {
        Http::fake(['nominatim.openstreetmap.org/*' => Http::response([
            $insideZone ? ['lat' => '44.5', 'lon' => '20.5'] : ['lat' => '10.0', 'lon' => '10.0'],
        ])]);
    }

    public function test_json_takeaway_order_is_created_with_server_prices_and_cart_is_cleared(): void
    {
        $this->withSession($this->orderSession('takeaway', [
            ['product_id' => $this->meal->id, 'quantity' => 2, 'details' => ['size' => 'velika']],
            ['product_id' => $this->drink->id, 'quantity' => 1, 'details' => []],
        ]))
            ->postJson(route('order.submit'), [
                'ime' => 'Marko',
                'napomena' => 'bez luka',
                'order_token' => 'token-1',
                'total' => 1,                       // klijent ne utiče na cenu
                'total_price' => 1,
            ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('order.order_type', 'takeaway')
            // 900 − 15% = 765 + 200 = 965 × 2 = 1930 + piće 100
            ->assertJsonPath('order.total', 2030)
            ->assertJsonPath('order.name', 'Marko')
            ->assertJsonPath('cart.count', 0);

        $order = Order::sole();
        $this->assertEquals(2030, (float) $order->total_price);
        $this->assertSame('bez luka', $order->delivery_info['napomena']);
        $this->assertNull(session('cart'));
    }

    public function test_json_delivery_order_includes_zone_price(): void
    {
        $this->fakeGeocoding();
        $this->withSession($this->orderSession('delivery', [
            ['product_id' => $this->meal->id, 'quantity' => 2, 'details' => ['size' => 'mala']],
        ]))
            ->postJson(route('order.submit'), ['ime' => 'Ana', 'telefon' => '0601234567', 'adresa' => 'Knez Mihailova 5', 'order_token' => 't'])
            ->assertOk()
            ->assertJsonPath('order.delivery_price', 200)
            ->assertJsonPath('order.total', 1900)          // 2 × 850 + 200
            ->assertJsonPath('order.delivery_zone', 'Zona 1');
    }

    public function test_validation_errors_keep_cart(): void
    {
        $cart = [['product_id' => $this->meal->id, 'quantity' => 1, 'details' => ['size' => 'mala']]];

        $this->withSession($this->orderSession('delivery', $cart))
            ->postJson(route('order.submit'), ['ime' => '', 'telefon' => '', 'adresa' => ''])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['ime', 'telefon', 'adresa']);

        $this->assertSame($cart, session('cart'));
        $this->assertSame(0, Order::count());
    }

    public function test_old_form_redirects_back_with_errors_and_input(): void
    {
        $this->fakeGeocoding();
        $this->withSession($this->orderSession('delivery', [['product_id' => $this->drink->id, 'quantity' => 1, 'details' => []]]))
            ->from(route('order.checkout'))
            ->post(route('order.submit'), ['ime' => 'Ana', 'telefon' => '06012', 'adresa' => 'Knez Mihailova 5'])
            ->assertRedirect(route('order.checkout'))
            ->assertSessionHasErrors('minimum')            // 100 < minimum 1000
            ->assertSessionHasInput('ime', 'Ana');

        $this->assertSame(0, Order::count());
    }

    public function test_old_form_success_still_redirects_to_thankyou(): void
    {
        $this->withSession($this->orderSession('takeaway', [['product_id' => $this->drink->id, 'quantity' => 1, 'details' => []]]))
            ->post(route('order.submit'), ['ime' => 'Ana'])
            ->assertRedirect(route('order.thankyou'));

        $this->assertSame(1, Order::count());
    }

    public function test_unavailable_product_blocks_order(): void
    {
        RestaurantProductStatus::where('product_id', $this->drink->id)->update(['is_available' => false]);

        $this->withSession($this->orderSession('takeaway', [['product_id' => $this->drink->id, 'quantity' => 1, 'details' => []]]))
            ->postJson(route('order.submit'), ['ime' => 'Ana'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.cart.0', fn ($message) => str_contains($message, 'Coca cola'));

        $this->assertSame(0, Order::count());
        $this->assertCount(1, session('cart'));
    }

    public function test_manually_closed_restaurant_blocks_order(): void
    {
        app(RestaurantStatusService::class)->setManuallyOpen($this->restaurant, false);

        $this->withSession($this->orderSession('takeaway', [['product_id' => $this->drink->id, 'quantity' => 1, 'details' => []]]))
            ->postJson(route('order.submit'), ['ime' => 'Ana'])
            ->assertUnprocessable()
            ->assertJsonStructure(['errors' => ['restaurant']]);

        $this->assertSame(0, Order::count());
    }

    public function test_address_outside_zone_is_rejected(): void
    {
        $this->fakeGeocoding(false);

        $this->withSession($this->orderSession('delivery', [['product_id' => $this->meal->id, 'quantity' => 2, 'details' => ['size' => 'mala']]]))
            ->postJson(route('order.submit'), ['ime' => 'Ana', 'telefon' => '0601234567', 'adresa' => 'Daleko 1'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.adresa.0', 'Ne vršimo dostavu na ovu adresu.');
    }

    public function test_double_submit_with_same_token_creates_only_one_order(): void
    {
        $cart = [['product_id' => $this->drink->id, 'quantity' => 1, 'details' => []]];

        $first = $this->withSession($this->orderSession('takeaway', $cart))
            ->postJson(route('order.submit'), ['ime' => 'Ana', 'order_token' => 'isti-token'])
            ->assertOk();

        // Drugi klik: korpa je već prazna, isti token → vraća istu porudžbinu
        $this->postJson(route('order.submit'), ['ime' => 'Ana', 'order_token' => 'isti-token'])
            ->assertOk()
            ->assertJsonPath('duplicate', true)
            ->assertJsonPath('order.id', $first->json('order.id'));

        $this->assertSame(1, Order::count());
    }

    public function test_empty_cart_is_rejected(): void
    {
        $this->withSession($this->orderSession('takeaway', []))
            ->postJson(route('order.submit'), ['ime' => 'Ana', 'order_token' => 'novi'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.cart.0', 'Korpa je prazna.');
    }

    /**
     * @param  array<int, array<string, mixed>>  $cart
     * @return array<string, mixed>
     */
    private function orderSession(string $orderType, array $cart): array
    {
        return ['restaurant_id' => $this->restaurant->id, 'order_type' => $orderType, 'cart' => $cart];
    }

    private function setProductStatus(Product $product, bool $available, float $delivery, float $takeaway): void
    {
        RestaurantProductStatus::create([
            'restaurant_id' => $this->restaurant->id,
            'product_id' => $product->id,
            'is_available' => $available,
            'price_delivery' => $delivery,
            'price_takeaway' => $takeaway,
        ]);
    }
}
