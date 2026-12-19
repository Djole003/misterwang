<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckRestaurantOpen;
use App\Models\AddOn;
use App\Models\Category;
use App\Models\Order;
use App\Models\OrderProduct;
use App\Models\Product;
use App\Models\RadnoVreme;
use App\Models\Restaurant;
use App\Models\RestaurantProductStatus;
use App\Services\PriceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PriceServiceTest extends TestCase
{
    use RefreshDatabase;

    private PriceService $priceService;

    private Restaurant $restaurantWithLocalPrices;

    private Restaurant $otherRestaurant;

    private Category $mealCategory;

    private Category $drinkCategory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->priceService = new PriceService;

        $this->restaurantWithLocalPrices = Restaurant::create(['name' => 'Lokal 1', 'slug' => 'lokal-1', 'is_active' => true]);
        $this->otherRestaurant = Restaurant::create(['name' => 'Lokal 2', 'slug' => 'lokal-2', 'is_active' => true]);

        // Lokal radi 24h svaki dan (slanje porudžbine sada proverava i radno vreme na serveru)
        foreach (range(0, 6) as $day) {
            $hours = new RadnoVreme(['dan' => $day, 'otvara_se' => '00:00:00', 'zatvara_se' => '00:00:00']);
            $hours->restaurant_id = $this->restaurantWithLocalPrices->id;
            $hours->save();
        }

        $this->mealCategory = Category::create(['name' => 'Jela sa mesom', 'slug' => 'jela-sa-mesom']);
        $this->drinkCategory = Category::create(['name' => 'Piće', 'slug' => 'pice']);
    }

    public function test_base_price_uses_local_restaurant_price_when_present(): void
    {
        $product = $this->createProduct($this->mealCategory, 1000, 900);
        $this->setLocalPrice($this->restaurantWithLocalPrices, $product, 800, 700);

        $this->assertSame(800.0, $this->priceService->basePrice($product, $this->restaurantWithLocalPrices->id, 'delivery'));
        $this->assertSame(700.0, $this->priceService->basePrice($product, $this->restaurantWithLocalPrices->id, 'takeaway'));
    }

    public function test_base_price_falls_back_to_general_price_without_local_price(): void
    {
        $product = $this->createProduct($this->mealCategory, 1000, 900);
        $this->setLocalPrice($this->restaurantWithLocalPrices, $product, null, null);

        $this->assertSame(1000.0, $this->priceService->basePrice($product, $this->restaurantWithLocalPrices->id, 'delivery'));
        $this->assertSame(900.0, $this->priceService->basePrice($product, $this->otherRestaurant->id, 'takeaway'));
        $this->assertSame(1000.0, $this->priceService->basePrice($product, null, 'delivery'));
    }

    public function test_discount_is_applied_and_rounded_after_discount(): void
    {
        $product = $this->createProduct($this->mealCategory, 790, 790);

        // 790 × 0.85 = 671.5 → 672 (isto kao stara logika round($cena * 0.85))
        $this->assertSame(672.0, $this->priceService->discountedPrice($product, null, 'delivery'));
        $this->assertSame(15, $this->priceService->discountPercent($product));
    }

    public function test_drinks_are_excluded_from_discount(): void
    {
        $drink = $this->createProduct($this->drinkCategory, 150, 150);
        $this->setLocalPrice($this->restaurantWithLocalPrices, $drink, 70, 70);

        $this->assertSame(0, $this->priceService->discountPercent($drink));
        $this->assertSame(70.0, $this->priceService->discountedPrice($drink, $this->restaurantWithLocalPrices->id, 'delivery'));
        $this->assertSame(150.0, $this->priceService->discountedPrice($drink, $this->otherRestaurant->id, 'delivery'));
    }

    public function test_unit_price_adds_large_portion_surcharge_and_only_allowed_addons(): void
    {
        $product = $this->createProduct($this->mealCategory, 1000, 1000);
        $allowedAddOn = AddOn::create(['name' => 'Pirinač', 'price' => 150]);
        $notAllowedAddOn = AddOn::create(['name' => 'Tuđi dodatak', 'price' => 999]);
        $this->mealCategory->addOns()->attach($allowedAddOn);

        $unitPrice = $this->priceService->unitPrice($product, null, 'delivery', [
            'size' => 'velika',
            'addons' => [$allowedAddOn->id, $notAllowedAddOn->id, 123456],
        ]);

        // 1000 × 0.85 = 850 + 200 (velika) + 150 (dozvoljen dodatak); nepostojeći i nedozvoljen se ignorišu
        $this->assertSame(1200.0, $unitPrice);
    }

    public function test_cart_summary_returns_breakdown_and_totals(): void
    {
        $meal = $this->createProduct($this->mealCategory, 1000, 1000);
        $drink = $this->createProduct($this->drinkCategory, 150, 150);
        $this->setLocalPrice($this->restaurantWithLocalPrices, $drink, 70, 70);

        $summary = $this->priceService->cartSummary([
            ['product_id' => $meal->id, 'quantity' => 2, 'details' => ['size' => 'mala']],
            ['product_id' => $drink->id, 'quantity' => 3, 'details' => []],
            ['product_id' => 999999, 'quantity' => 1, 'details' => []],
        ], $this->restaurantWithLocalPrices->id, 'delivery');

        $this->assertCount(2, $summary['items']);
        $this->assertSame(850.0, $summary['items'][0]['breakdown']['unit_price']);
        $this->assertSame(210.0, $summary['items'][1]['breakdown']['line_total']);
        $this->assertSame(1910.0, $summary['products_total']);
        $this->assertSame(300.0, $summary['discount_total']);
    }

    public function test_delivery_price_is_charged_only_by_configured_restaurants(): void
    {
        $this->restaurantWithLocalPrices->update(['charges_delivery' => true]);   // samo ovaj lokal naplaćuje dostavu

        $zone = ['name' => 'Zona 1', 'price' => 250, 'minimum' => 1000];

        $this->assertSame(250.0, $this->priceService->deliveryPrice($this->restaurantWithLocalPrices->id, $zone));
        $this->assertSame(0.0, $this->priceService->deliveryPrice($this->otherRestaurant->id, $zone));
        $this->assertSame(0.0, $this->priceService->deliveryPrice($this->restaurantWithLocalPrices->id, null));
    }

    public function test_cart_page_shows_local_price_instead_of_general_price(): void
    {
        $drink = $this->createProduct($this->drinkCategory, 150, 150, 'Voda');
        $this->setLocalPrice($this->restaurantWithLocalPrices, $drink, 70, 70);

        $this->withSession([
            'restaurant_id' => $this->restaurantWithLocalPrices->id,
            'order_type' => 'delivery',
            'cart' => [['product_id' => $drink->id, 'quantity' => 2, 'details' => []]],
        ])->get(route('order.cart'))
            ->assertOk()
            ->assertSee('140 RSD')
            ->assertDontSee('300 RSD');
    }

    public function test_submitted_order_stores_item_prices_and_total_equal_to_cart_summary(): void
    {
        $meal = $this->createProduct($this->mealCategory, 1000, 900);
        $drink = $this->createProduct($this->drinkCategory, 150, 150);
        $addOn = AddOn::create(['name' => 'Pirinač', 'price' => 150]);
        $this->mealCategory->addOns()->attach($addOn);
        $this->setLocalPrice($this->restaurantWithLocalPrices, $meal, 1100, 800);
        $this->setLocalPrice($this->restaurantWithLocalPrices, $drink, 100, 100);

        $cart = [
            ['product_id' => $meal->id, 'quantity' => 2, 'details' => ['size' => 'velika', 'addons' => [$addOn->id]]],
            ['product_id' => $drink->id, 'quantity' => 1, 'details' => []],
        ];

        $expected = $this->priceService->cartSummary($cart, $this->restaurantWithLocalPrices->id, 'takeaway');

        $this->withoutMiddleware(CheckRestaurantOpen::class)
            ->withSession([
                'restaurant_id' => $this->restaurantWithLocalPrices->id,
                'order_type' => 'takeaway',
                'cart' => $cart,
            ])
            ->post(route('order.submit'), ['ime' => 'Test kupac'])
            ->assertRedirect(route('order.thankyou'));

        $order = Order::with('orderProducts')->sole();

        // takeaway: 800 × 0.85 = 680 + 200 + 150 = 1030 × 2 = 2060; piće 100 → ukupno 2160
        $this->assertSame(2160.0, $expected['products_total']);
        $this->assertEquals($expected['products_total'], (float) $order->total_price);

        $mealItem = $order->orderProducts->firstWhere('product_id', $meal->id);
        $this->assertEquals(1030, (float) $mealItem->unit_price);
        $this->assertEquals(2060, (float) $mealItem->line_total);
        $this->assertSame('Pirinač', $mealItem->price_breakdown['addons'][0]['name']);

        // Kasnija promena cena ne menja sačuvanu porudžbinu
        $addOn->update(['price' => 500]);
        $this->setLocalPrice($this->restaurantWithLocalPrices, $meal, 5000, 5000);

        $this->assertEquals(2160, $order->fresh()->calculateTotalPrice());
    }

    public function test_order_without_stored_item_prices_is_calculated_for_its_own_restaurant_and_type(): void
    {
        $drink = $this->createProduct($this->drinkCategory, 150, 150);
        $this->setLocalPrice($this->restaurantWithLocalPrices, $drink, 70, 70);

        $order = Order::create([
            'restaurant_id' => $this->restaurantWithLocalPrices->id,
            'status' => 'zavrsena',
            'order_type' => 'delivery',
            'delivery_price' => 250,
            'total_price' => 0,
        ]);

        OrderProduct::create(['order_id' => $order->id, 'product_id' => $drink->id, 'quantity' => 2, 'details' => []]);

        // 2 × 70 (lokalna cena pića) + 250 dostava
        $this->assertEquals(390, $order->calculateTotalPrice());
    }

    private function createProduct(Category $category, float $priceDelivery, float $priceTakeaway, string $name = 'Proizvod'): Product
    {
        return Product::create([
            'name' => $name,
            'price_delivery' => $priceDelivery,
            'price_takeaway' => $priceTakeaway,
            'category_id' => $category->id,
        ]);
    }

    private function setLocalPrice(Restaurant $restaurant, Product $product, ?float $priceDelivery, ?float $priceTakeaway): void
    {
        RestaurantProductStatus::updateOrCreate(
            ['restaurant_id' => $restaurant->id, 'product_id' => $product->id],
            ['is_available' => true, 'price_delivery' => $priceDelivery, 'price_takeaway' => $priceTakeaway]
        );
    }
}
