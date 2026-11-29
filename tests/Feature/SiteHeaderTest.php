<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Restaurant;
use App\Models\RestaurantProductStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Isti header (partials/site-header) na /pocetna, Mojim narudžbinama i Mom profilu.
 */
class SiteHeaderTest extends TestCase
{
    use RefreshDatabase;

    private Restaurant $restaurant;

    private User $customer;

    private Product $meal;

    protected function setUp(): void
    {
        parent::setUp();

        $this->restaurant = Restaurant::create(['name' => 'Miljakovac', 'slug' => 'miljakovac', 'is_active' => true]);
        Restaurant::create(['name' => 'Vračar', 'slug' => 'vracar', 'is_active' => true]);

        $category = Category::create(['name' => 'Jela sa mesom', 'slug' => 'jela-sa-mesom']);
        $this->meal = Product::create(['name' => 'Kung pao', 'price_delivery' => 1000, 'price_takeaway' => 900, 'category_id' => $category->id]);
        RestaurantProductStatus::create(['restaurant_id' => $this->restaurant->id, 'product_id' => $this->meal->id, 'is_available' => true]);

        $this->customer = User::forceCreate([
            'name' => 'Kupac', 'email' => 'kupac@example.test', 'password' => Hash::make('password'), 'role' => 'user',
        ]);
    }

    public function test_account_pages_use_the_same_header_as_order_page(): void
    {
        foreach (['user.orders.index', 'user.profile', 'index'] as $route) {
            $response = $this->actingAs($this->customer)
                ->withSession($this->headerSession())
                ->get(route($route))
                ->assertOk()
                ->assertSee('class="mw-header"', false)
                ->assertSee('mw-brand__name', false)
                ->assertSee('Miljakovac')
                ->assertSee('Vračar')                                   // izbor lokala
                ->assertSee('Dostava')
                ->assertSee('Preuzimanje')
                ->assertSee('class="mw-cart-btn"', false)
                ->assertSee('1.700 RSD')                                 // 2 × (1000 − 15%)
                ->assertSee(route('user.orders.index'), false)
                // stari Bootstrap navbar više nije na ovim stranicama
                ->assertDontSee('navbar-dark', false);

            $this->assertSame(1, substr_count($response->getContent(), '<header class="mw-header">'), "Jedan header na {$route}");
        }
    }

    public function test_account_page_header_has_its_own_behaviour_and_opens_cart_on_order_page(): void
    {
        $this->actingAs($this->customer)
            ->withSession($this->headerSession())
            ->get(route('user.orders.index'))
            ->assertSee('x-data="siteHeader(', false)
            ->assertSee('js/site-header.js', false)
            ->assertSee('pocetna#korpa', false)
            ->assertSee('Moje narudžbine');
    }

    /**
     * @return array<string, mixed>
     */
    private function headerSession(): array
    {
        return [
            'restaurant_id' => $this->restaurant->id,
            'order_type' => 'delivery',
            'cart' => [['product_id' => $this->meal->id, 'quantity' => 2, 'details' => []]],
        ];
    }
}
