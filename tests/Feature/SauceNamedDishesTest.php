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
use App\Services\MenuService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Jela koja već u nazivu imaju sos ne traže izbor sosa; Peking jela traže ljutinu (sa "Neljuto").
 */
class SauceNamedDishesTest extends TestCase
{
    use RefreshDatabase;

    private const AJAX = ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];

    private const SPICE_FOUR = ['Neljuto', 'Blago ljuto', 'Srednje ljuto', 'Jako ljuto'];

    private Restaurant $restaurant;

    private Category $meals;

    private Product $curry;

    private Product $oyster;

    private Product $peking;

    private Product $mushrooms;

    private Product $sichuan;

    protected function setUp(): void
    {
        parent::setUp();

        $this->restaurant = Restaurant::create(['name' => 'Miljakovac', 'slug' => 'miljakovac', 'is_active' => true]);

        foreach (range(0, 6) as $day) {
            $hours = new RadnoVreme(['dan' => $day, 'otvara_se' => '00:00:00', 'zatvara_se' => '00:00:00']);
            $hours->restaurant_id = $this->restaurant->id;
            $hours->save();
        }

        $this->meals = Category::create(['name' => 'Jela sa mesom', 'slug' => 'jela-sa-mesom']);

        // Stanje kao u bazi pre migracije: sva jela iz kategorije imaju izbor sosa
        $this->curry = $this->product('Meso u kari sosu');
        $this->oyster = $this->product('Meso u ostriga sosu');
        $this->peking = $this->product('Meso sa paprikom u Peking sosu');
        $this->mushrooms = $this->product('Meso sa šampinjonima');
        $this->sichuan = $this->product('Meso u sečuan sosu', ['has_spice_level' => true]);

        $this->runSauceMigration();

        foreach ([$this->curry, $this->oyster, $this->peking, $this->mushrooms, $this->sichuan] as $product) {
            $product->refresh();
        }
    }

    public function test_migration_turns_off_sauce_choice_only_for_dishes_with_sauce_in_name(): void
    {
        $this->assertFalse((bool) $this->curry->has_sos);
        $this->assertFalse((bool) $this->oyster->has_sos);
        $this->assertFalse((bool) $this->peking->has_sos);
        $this->assertFalse((bool) $this->sichuan->has_sos);
        $this->assertTrue((bool) $this->mushrooms->has_sos);

        // Ostale opcije i cene se ne menjaju
        $this->assertTrue((bool) $this->curry->has_meat);
        $this->assertTrue((bool) $this->curry->has_rice_option);
        $this->assertEquals(1000, $this->curry->price_delivery);
        $this->assertEquals(900, $this->curry->price_takeaway);

        // Ljutina: Peking dobija četiri opcije, sečuan ostaje sa tri, ostala jela bez ljutine
        $this->assertTrue($this->peking->has_spice_level);
        $this->assertSame(self::SPICE_FOUR, $this->peking->spiceLevelOptions());
        $this->assertSame(['Blago ljuto', 'Srednje ljuto', 'Jako ljuto'], $this->sichuan->spiceLevelOptions());
        $this->assertFalse($this->curry->has_spice_level);
        $this->assertFalse($this->mushrooms->has_spice_level);
    }

    public function test_curry_dish_is_added_to_cart_without_sauce(): void
    {
        $this->orderSession()
            ->post(route('cart.add'), ['product_id' => $this->curry->id, 'quantity' => 1, 'meat' => 'Piletina', 'mix_rice' => 'da'], self::AJAX)
            ->assertOk()
            ->assertJsonPath('cart.items.0.options', ['Meso: Piletina', 'Pirinač: meša se']);
    }

    public function test_oyster_dish_is_added_to_cart_without_sauce_and_stale_sauce_is_dropped(): void
    {
        $this->orderSession()
            ->post(route('cart.add'), ['product_id' => $this->oyster->id, 'quantity' => 1, 'meat' => 'Svinjetina'], self::AJAX)
            ->assertOk()
            ->assertJsonPath('cart.items.0.options', ['Meso: Svinjetina']);

        // Sos poslat iz stare verzije stranice se ne čuva za jelo koje ga ima u nazivu
        $this->post(route('cart.add'), ['product_id' => $this->oyster->id, 'quantity' => 1, 'meat' => 'Svinjetina', 'sos' => 'Sečuan'], self::AJAX)
            ->assertOk()
            ->assertJsonPath('cart.items.1.options', ['Meso: Svinjetina']);

        $this->assertNull(session('cart')[1]['details']['sos']);
        $this->assertNull(session('cart')[1]['details']['spice']);
    }

    public function test_peking_dish_requires_spice_level_but_not_sauce(): void
    {
        $this->orderSession()
            ->post(route('cart.add'), ['product_id' => $this->peking->id, 'quantity' => 1, 'meat' => 'Piletina'], self::AJAX)
            ->assertUnprocessable()
            ->assertJsonPath('errors.spice.0', 'Izaberite ljutinu.');

        $this->assertSame([], session('cart', []));
    }

    public function test_all_four_peking_spice_levels_are_saved_in_cart_and_order(): void
    {
        $customer = User::forceCreate(['name' => 'Kupac', 'email' => 'kupac@example.test', 'password' => Hash::make('password'), 'role' => 'user']);

        foreach (self::SPICE_FOUR as $i => $level) {
            $this->actingAs($customer)
                ->orderSession()
                ->post(route('cart.add'), ['product_id' => $this->peking->id, 'quantity' => 1, 'meat' => 'Piletina', 'spice' => $level], self::AJAX)
                ->assertOk()
                ->assertJsonPath('cart.items.0.details.spice', $level)
                ->assertJsonPath('cart.items.0.details.sos', null)
                ->assertJsonPath('cart.items.0.options', ['Meso: Piletina', 'Ljutina: '.$level])
                ->assertJsonPath('cart.items.0.unit_price', 765);   // cena se ne menja (900 − 15%)

            $this->postJson(route('order.submit'), ['ime' => 'Kupac', 'order_token' => 'peking-'.$i])
                ->assertOk();

            $this->assertSame($level, OrderProduct::latest('id')->first()->details['spice']);
            session()->forget('cart');
        }

        $this->assertSame(4, Order::count());
    }

    public function test_none_spice_level_is_rejected_for_sichuan(): void
    {
        $this->orderSession()
            ->post(route('cart.add'), ['product_id' => $this->sichuan->id, 'quantity' => 1, 'meat' => 'Piletina', 'spice' => 'Neljuto'], self::AJAX)
            ->assertUnprocessable()
            ->assertJsonPath('errors.spice.0', 'Izaberite ljutinu.');
    }

    public function test_dishes_with_sauce_choice_still_work_as_before(): void
    {
        $this->orderSession()
            ->post(route('cart.add'), ['product_id' => $this->mushrooms->id, 'quantity' => 1, 'meat' => 'Piletina', 'sos' => 'Soja'], self::AJAX)
            ->assertOk()
            ->assertJsonPath('cart.items.0.options', ['Sos: Soja', 'Meso: Piletina']);

        // Sečuan sos i dalje traži ljutinu (bez "Neljuto")
        $this->post(route('cart.add'), ['product_id' => $this->mushrooms->id, 'quantity' => 1, 'meat' => 'Piletina', 'sos' => 'Sečuan'], self::AJAX)
            ->assertUnprocessable()
            ->assertJsonPath('errors.spice.0', 'Izaberite ljutinu.');

        $this->post(route('cart.add'), ['product_id' => $this->mushrooms->id, 'quantity' => 1, 'meat' => 'Piletina', 'sos' => 'Sečuan', 'spice' => 'Neljuto'], self::AJAX)
            ->assertUnprocessable();

        $this->post(route('cart.add'), ['product_id' => $this->mushrooms->id, 'quantity' => 1, 'meat' => 'Piletina', 'sos' => 'Sečuan', 'spice' => 'Jako ljuto'], self::AJAX)
            ->assertOk()
            ->assertJsonPath('cart.items.1.options', ['Sos: Sečuan', 'Meso: Piletina', 'Ljutina: Jako ljuto']);
    }

    public function test_order_page_sends_sauce_and_spice_options_per_dish(): void
    {
        $this->orderSession()->get(route('index'))->assertOk()->assertSee('spiceLevels()', false);

        // Podaci proizvoda za modal na /pocetna
        $menu = app(MenuService::class);
        $curry = $menu->productData($this->curry, $this->restaurant, 'takeaway');
        $peking = $menu->productData($this->peking, $this->restaurant, 'takeaway');
        $mushrooms = $menu->productData($this->mushrooms, $this->restaurant, 'takeaway');

        $this->assertFalse($curry['has_sos']);
        $this->assertFalse($curry['has_spice']);
        $this->assertTrue($curry['needs_options']);   // meso i pirinač ostaju

        $this->assertFalse($peking['has_sos']);
        $this->assertTrue($peking['has_spice']);
        $this->assertSame(self::SPICE_FOUR, $peking['spice_levels']);

        $this->assertTrue($mushrooms['has_sos']);
        $this->assertFalse($mushrooms['has_spice']);
    }

    public function test_checkout_and_admin_show_chosen_spice_level(): void
    {
        $customer = User::forceCreate(['name' => 'Kupac', 'email' => 'kupac@example.test', 'password' => Hash::make('password'), 'role' => 'user']);
        $admin = User::forceCreate(['name' => 'Admin', 'email' => 'admin@example.test', 'password' => Hash::make('password'), 'role' => 'admin', 'restaurant_id' => $this->restaurant->id]);

        $cart = ['cart' => [[
            'product_id' => $this->peking->id, 'quantity' => 1,
            'details' => ['meat' => 'Piletina', 'spice' => 'Neljuto'],
        ]]];

        // Checkout (pregled korpe pre slanja)
        $this->actingAs($customer)
            ->orderSession($cart)
            ->get(route('cart.data'))
            ->assertOk()
            ->assertJsonPath('cart.items.0.options', ['Meso: Piletina', 'Ljutina: Neljuto']);

        $this->actingAs($customer)
            ->orderSession($cart)
            ->postJson(route('order.submit'), ['ime' => 'Kupac', 'order_token' => 'peking-admin'])
            ->assertOk();

        $this->actingAs($customer)
            ->get(route('user.orders.index'))
            ->assertSee('Ljutina: Neljuto');

        $this->actingAs($admin)
            ->get(route('admin.orders.index'))
            ->assertSee('Ljutina:')
            ->assertSee('Neljuto');

        $this->actingAs($admin)
            ->get(route('admin.orders.details', Order::sole()->id))
            ->assertSeeText('Ljutina: Neljuto');
    }

    public function test_old_order_with_sauce_on_sauce_named_dish_still_displays(): void
    {
        $admin = User::forceCreate(['name' => 'Admin', 'email' => 'admin@example.test', 'password' => Hash::make('password'), 'role' => 'admin', 'restaurant_id' => $this->restaurant->id]);
        $customer = User::forceCreate(['name' => 'Kupac', 'email' => 'kupac@example.test', 'password' => Hash::make('password'), 'role' => 'user']);

        // Porudžbina sa sosom, zatim stavka prebačena na kari jelo (kao stara porudžbina iz vremena kada je imalo izbor sosa)
        $this->actingAs($customer)
            ->orderSession(['cart' => [[
                'product_id' => $this->mushrooms->id, 'quantity' => 1,
                'details' => ['meat' => 'Piletina', 'sos' => 'Tomato'],
            ]]])
            ->postJson(route('order.submit'), ['ime' => 'Kupac', 'order_token' => 'old-1'])
            ->assertOk();

        $item = OrderProduct::sole();
        $item->update(['product_id' => $this->curry->id]);

        $this->actingAs($admin)
            ->get(route('admin.orders.details', Order::sole()->id))
            ->assertOk()
            ->assertSee('Tomato');
    }

    public function test_admin_can_set_spice_options_and_update_without_them_keeps_spice(): void
    {
        $editor = User::forceCreate(['name' => 'Urednik', 'email' => 'urednik@example.test', 'password' => Hash::make('password'), 'role' => 'editor']);
        $base = ['name' => $this->peking->name, 'price_delivery' => 1000, 'price_takeaway' => 900, 'category_id' => $this->meals->id, 'has_meat' => '1', 'has_rice_option' => '1'];

        // Zahtev bez polja za ljutinu (npr. stara forma) ne briše ljutinu
        $this->actingAs($editor)->put(route('admin.products.update', $this->peking), $base)->assertSessionHasNoErrors();
        $this->assertTrue($this->peking->refresh()->has_spice_level);
        $this->assertTrue($this->peking->spice_allows_none);

        // Forma iz admina uključuje / isključuje ljutinu
        $this->actingAs($editor)->put(route('admin.products.update', $this->peking), [...$base, 'has_spice_level' => '1', 'spice_allows_none' => '0'])->assertSessionHasNoErrors();
        $this->assertTrue($this->peking->refresh()->has_spice_level);
        $this->assertFalse($this->peking->spice_allows_none);

        $this->actingAs($editor)->get(route('admin.products.edit', $this->peking))->assertOk()->assertSee('Izbor ljutine (obavezan)');
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function product(string $name, array $extra = []): Product
    {
        $product = Product::create([
            'name' => $name, 'price_delivery' => 1000, 'price_takeaway' => 900, 'category_id' => $this->meals->id,
            'has_sos' => true, 'has_meat' => true, 'has_rice_option' => true, ...$extra,
        ]);

        RestaurantProductStatus::create(['restaurant_id' => $this->restaurant->id, 'product_id' => $product->id, 'is_available' => true]);

        return $product;
    }

    /** Ponovo pokreće migraciju nad proizvodima koji postoje u bazi (kao na produkciji). */
    private function runSauceMigration(): void
    {
        $migration = require database_path('migrations/2026_12_19_120000_sauce_named_dishes_and_peking_spice_level.php');
        $migration->down();
        $migration->up();
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function orderSession(array $extra = []): static
    {
        return $this->withSession(['restaurant_id' => $this->restaurant->id, 'order_type' => 'takeaway', ...$extra]);
    }
}
