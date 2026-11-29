<?php

namespace Tests\Feature;

use App\Models\AddOn;
use App\Models\Category;
use App\Models\Product;
use App\Models\Restaurant;
use App\Models\RestaurantProductStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class OrderPageTest extends TestCase
{
    use RefreshDatabase;

    private Restaurant $restaurant;

    private Restaurant $otherRestaurant;

    private Category $meals;

    private Category $drinks;

    protected function setUp(): void
    {
        parent::setUp();

        $this->restaurant = Restaurant::create(['name' => 'Miljakovac', 'slug' => 'miljakovac', 'is_active' => true]);
        $this->otherRestaurant = Restaurant::create(['name' => 'Vračar', 'slug' => 'vracar', 'is_active' => true]);

        $this->meals = Category::create(['name' => 'Jela sa mesom', 'slug' => 'jela-sa-mesom']);
        $this->drinks = Category::create(['name' => 'Piće', 'slug' => 'pice']);
    }

    public function test_page_shows_available_products_of_selected_restaurant_with_prices(): void
    {
        $meal = $this->createProduct($this->meals, 'Kung pao piletina', 1000, 900);
        $drink = $this->createProduct($this->drinks, 'Coca cola', 150, 150);
        $hidden = $this->createProduct($this->drinks, 'Monster', 250, 250);
        $otherRestaurantOnly = $this->createProduct($this->meals, 'Samo Vračar', 500, 500);

        $this->attach($this->restaurant, $meal, 1000, 900);
        $this->attach($this->restaurant, $drink, 100, 100);
        $this->attach($this->restaurant, $hidden, 250, 250, false);
        $this->attach($this->otherRestaurant, $otherRestaurantOnly, 500, 500);

        $this->withSession(['restaurant_id' => $this->restaurant->id, 'order_type' => 'delivery'])
            ->get(route('index'))
            ->assertOk()
            ->assertSeeInOrder(['Jela sa mesom', 'Piće'])          // redosled iz config/ordering.php
            ->assertSee('Kung pao piletina')
            ->assertSee('850 RSD')                                  // 1000 − 15%
            ->assertSee('1.000 RSD')                                // precrtana osnovna cena
            ->assertSee('Preuzimanje: 765 RSD')                     // 900 − 15%
            ->assertSee('Coca cola')
            ->assertSee('100 RSD')                                  // lokalna cena pića, bez popusta
            ->assertDontSee('Monster')                              // nedostupno u ovom lokalu
            ->assertDontSee('Samo Vračar');                         // nije u ponudi lokala
    }

    public function test_order_type_switch_changes_prices(): void
    {
        $meal = $this->createProduct($this->meals, 'Kung pao piletina', 1000, 900);
        $this->attach($this->restaurant, $meal, 1000, 900);

        $this->withSession(['restaurant_id' => $this->restaurant->id])
            ->get('/select-order-type/takeaway')
            ->assertOk();

        $this->get(route('index'))
            ->assertOk()
            ->assertSee('765 RSD')
            ->assertSee('Dostava: 850 RSD');
    }

    public function test_product_options_and_addons_are_passed_to_modal(): void
    {
        $meal = $this->createProduct($this->meals, 'Kung pao piletina', 1000, 900, hasSize: true);
        $addOn = AddOn::create(['name' => 'Pirinač', 'price' => 150]);
        $this->meals->addOns()->attach($addOn);
        $this->attach($this->restaurant, $meal, 1000, 900);

        $this->withSession(['restaurant_id' => $this->restaurant->id])
            ->get(route('index'))
            ->assertOk()
            ->assertSee('Izaberi')
            ->assertSee('Pirina', false)                      // dodatak u JSON-u za modal (č je JSON-escape-ovano)
            ->assertSee('largeSurcharge', false);
    }

    public function test_header_shows_cart_count_and_total(): void
    {
        $drink = $this->createProduct($this->drinks, 'Coca cola', 150, 150);
        $this->attach($this->restaurant, $drink, 100, 100);

        $this->withSession([
            'restaurant_id' => $this->restaurant->id,
            'cart' => [['product_id' => $drink->id, 'quantity' => 3, 'details' => []]],
        ])
            ->get(route('index'))
            ->assertOk()
            ->assertSee('300 RSD');
    }

    public function test_ajax_add_to_cart_returns_count_and_total(): void
    {
        $drink = $this->createProduct($this->drinks, 'Coca cola', 150, 150);
        $this->attach($this->restaurant, $drink, 100, 100);

        $this->withSession(['restaurant_id' => $this->restaurant->id])
            ->post(route('cart.add'), ['product_id' => $drink->id, 'quantity' => 2], ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertJson(['success' => true, 'cart_count' => 1, 'cart_total' => 200]);
    }

    public function test_without_selected_restaurant_default_restaurant_is_selected(): void
    {
        // Ranije: preusmerenje na izbor lokala. Sada se automatski bira podrazumevani lokal.
        config(['ordering.default_restaurant_id' => $this->restaurant->id]);

        $this->get(route('index'))
            ->assertOk()
            ->assertSee('Miljakovac');

        $this->assertSame($this->restaurant->id, session('restaurant_id'));
    }

    public function test_admin_redirect_from_root_still_works(): void
    {
        $admin = User::forceCreate([
            'name' => 'Admin',
            'email' => 'admin@example.test',
            'password' => Hash::make('password'),
            'role' => 'admin',
            'restaurant_id' => $this->restaurant->id,
        ]);

        $this->actingAs($admin)->get('/')->assertRedirect(route('index'));
        $this->actingAs($admin)->get(route('index'))->assertOk()->assertSee('Miljakovac');
    }

    private function createProduct(Category $category, string $name, float $delivery, float $takeaway, bool $hasSize = false): Product
    {
        return Product::create([
            'name' => $name,
            'price_delivery' => $delivery,
            'price_takeaway' => $takeaway,
            'category_id' => $category->id,
            'has_size' => $hasSize,
        ]);
    }

    private function attach(Restaurant $restaurant, Product $product, float $delivery, float $takeaway, bool $isAvailable = true): void
    {
        RestaurantProductStatus::create([
            'restaurant_id' => $restaurant->id,
            'product_id' => $product->id,
            'is_available' => $isAvailable,
            'price_delivery' => $delivery,
            'price_takeaway' => $takeaway,
        ]);
    }
}
