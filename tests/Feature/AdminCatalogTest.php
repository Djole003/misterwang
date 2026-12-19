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
 * Admin Faza 3: lokalne cene i dostupnost po lokalu, zajednički katalog, aktivne kategorije i redosled.
 */
class AdminCatalogTest extends TestCase
{
    use RefreshDatabase;

    private Restaurant $miljakovac;

    private Restaurant $vracar;

    private User $admin;

    private User $editor;

    private Category $meals;

    private Category $drinks;

    private Product $meal;

    protected function setUp(): void
    {
        parent::setUp();

        $this->miljakovac = Restaurant::create(['name' => 'Miljakovac', 'slug' => 'miljakovac', 'is_active' => true]);
        $this->vracar = Restaurant::create(['name' => 'Vračar', 'slug' => 'vracar', 'is_active' => true]);

        // Miljakovac radi 24h (za slanje porudžbine)
        foreach (range(0, 6) as $day) {
            $hours = new RadnoVreme(['dan' => $day, 'otvara_se' => '00:00:00', 'zatvara_se' => '00:00:00']);
            $hours->restaurant_id = $this->miljakovac->id;
            $hours->save();
        }

        $this->admin = $this->user('admin@example.test', 'admin', $this->miljakovac->id);
        $this->editor = $this->user('editor@example.test', 'editor');

        $this->meals = Category::create(['name' => 'Jela sa mesom', 'slug' => 'jela-sa-mesom', 'sort_order' => 20]);
        $this->drinks = Category::create(['name' => 'Piće', 'slug' => 'pice', 'sort_order' => 10]);

        $this->meal = Product::create(['name' => 'Kung pao', 'price_delivery' => 1000, 'price_takeaway' => 900, 'category_id' => $this->meals->id]);

        foreach ([$this->miljakovac, $this->vracar] as $restaurant) {
            RestaurantProductStatus::create([
                'restaurant_id' => $restaurant->id, 'product_id' => $this->meal->id,
                'is_available' => true, 'price_delivery' => 1000, 'price_takeaway' => 900,
            ]);
        }
    }

    /* ================= Lokalne cene ================= */

    public function test_admin_can_change_local_price_of_own_restaurant_only(): void
    {
        $this->actingAs($this->admin)
            ->withSession(['restaurant_id' => $this->vracar->id])        // pokušaj podmetanja tuđeg lokala
            ->patch(route('admin.products.localPrice', $this->meal), [
                'price_delivery' => 1200,
                'price_takeaway' => 1100,
                'restaurant_id' => $this->vracar->id,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertEquals(1200, $this->localStatus($this->miljakovac)->price_delivery);
        $this->assertEquals(1100, $this->localStatus($this->miljakovac)->price_takeaway);

        // Drugi lokal i zajednički katalog ostaju nepromenjeni
        $this->assertEquals(1000, $this->localStatus($this->vracar)->price_delivery);
        $this->assertEquals(1000, $this->meal->fresh()->price_delivery);
    }

    public function test_empty_local_price_falls_back_to_catalog_price_and_input_is_validated(): void
    {
        $this->actingAs($this->admin)
            ->patch(route('admin.products.localPrice', $this->meal), ['price_delivery' => '', 'price_takeaway' => ''])
            ->assertSessionHasNoErrors();

        $this->assertNull($this->localStatus($this->miljakovac)->price_delivery);

        $this->actingAs($this->admin)
            ->patch(route('admin.products.localPrice', $this->meal), ['price_delivery' => -5, 'price_takeaway' => 'abc'])
            ->assertSessionHasErrors(['price_delivery', 'price_takeaway']);
    }

    public function test_local_price_is_used_in_menu_cart_and_created_order(): void
    {
        $this->actingAs($this->admin)
            ->patch(route('admin.products.localPrice', $this->meal), ['price_delivery' => 2000, 'price_takeaway' => 1800]);

        $customer = $this->user('kupac@example.test', 'user');
        $session = ['restaurant_id' => $this->miljakovac->id, 'order_type' => 'takeaway'];

        // Jelovnik: 1800 − 15% = 1530
        $this->actingAs($customer)->withSession($session)->get(route('index'))->assertSee('1.530 RSD');

        // Korpa
        $this->actingAs($customer)
            ->post(route('cart.add'), ['product_id' => $this->meal->id, 'quantity' => 1, 'price' => 1], ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertJsonPath('cart_total', 1530);

        // Porudžbina (cena koju pošalje klijent se ignoriše)
        $this->actingAs($customer)
            ->postJson(route('order.submit'), ['ime' => 'Kupac', 'total' => 1, 'order_token' => 't1'])
            ->assertOk()
            ->assertJsonPath('order.total', 1530);

        $this->assertEquals(1530, (float) Order::sole()->total_price);
    }

    public function test_existing_orders_keep_saved_prices_after_local_price_change(): void
    {
        $order = Order::create([
            'restaurant_id' => $this->miljakovac->id, 'status' => 'zavrsena', 'order_type' => 'takeaway',
            'total_price' => 765, 'delivery_info' => ['ime' => 'Stari kupac'],
        ]);
        OrderProduct::create([
            'order_id' => $order->id, 'product_id' => $this->meal->id, 'quantity' => 1,
            'details' => [], 'unit_price' => 765, 'line_total' => 765,
        ]);

        $this->actingAs($this->admin)
            ->patch(route('admin.products.localPrice', $this->meal), ['price_delivery' => 5000, 'price_takeaway' => 5000]);

        $order->refresh();
        $this->assertEquals(765, (float) $order->total_price);
        $this->assertEquals(765, (float) $order->orderProducts->first()->line_total);
        $this->assertEquals(765, $order->calculateTotalPrice());
    }

    public function test_editor_catalog_update_does_not_touch_local_prices_or_availability(): void
    {
        RestaurantProductStatus::where('restaurant_id', $this->vracar->id)->update(['is_available' => false, 'price_delivery' => 1300]);

        $this->actingAs($this->editor)
            ->put(route('admin.products.update', $this->meal), [
                'name' => 'Kung pao piletina', 'price_delivery' => 999, 'price_takeaway' => 888,
                'category_id' => $this->meals->id,
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('Kung pao piletina', $this->meal->fresh()->name);
        $this->assertEquals(1300, $this->localStatus($this->vracar)->price_delivery);
        $this->assertFalse((bool) $this->localStatus($this->vracar)->is_available);
        $this->assertEquals(1000, $this->localStatus($this->miljakovac)->price_delivery);
    }

    public function test_admin_product_list_filters_and_shows_local_prices(): void
    {
        Product::create(['name' => 'Coca cola', 'price_delivery' => 150, 'price_takeaway' => 150, 'category_id' => $this->drinks->id]);
        RestaurantProductStatus::where('restaurant_id', $this->miljakovac->id)->update(['price_delivery' => 1111]);

        $this->actingAs($this->admin)
            ->get(route('admin.products.index', ['q' => 'kung']))
            ->assertOk()
            ->assertSee('Kung pao')
            ->assertDontSee('Coca cola')
            ->assertSee('value="1111"', false);

        $this->actingAs($this->admin)
            ->get(route('admin.products.index', ['category' => $this->drinks->id]))
            ->assertSee('Coca cola')
            ->assertDontSee('Kung pao');

        $this->actingAs($this->admin)
            ->get(route('admin.products.index', ['availability' => 'unavailable']))
            ->assertSee('Coca cola')           // nije u ponudi Miljakovca
            ->assertDontSee('Kung pao');
    }

    /* ================= Kategorije ================= */

    public function test_admin_cannot_create_update_or_delete_categories(): void
    {
        $this->actingAs($this->admin)->get(route('admin.categories.index'))->assertForbidden();
        $this->actingAs($this->admin)->post(route('admin.categories.store'), ['name' => 'X'])->assertForbidden();
        $this->actingAs($this->admin)->put(route('admin.categories.update', $this->meals), ['name' => 'X', 'is_active' => 0])->assertForbidden();
        $this->actingAs($this->admin)->delete(route('admin.categories.destroy', $this->drinks))->assertForbidden();

        $this->assertTrue($this->meals->fresh()->is_active);
    }

    public function test_editor_can_deactivate_category_and_change_order(): void
    {
        $this->actingAs($this->editor)
            ->put(route('admin.categories.update', $this->meals), [
                'name' => 'Jela sa mesom', 'slug' => 'jela-sa-mesom', 'sort_order' => 5, 'is_active' => 0,
            ])
            ->assertSessionHasNoErrors();

        $this->meals->refresh();
        $this->assertFalse($this->meals->is_active);
        $this->assertSame(5, $this->meals->sort_order);

        $this->actingAs($this->editor)->get(route('admin.categories.index'))->assertOk()->assertSee('Neaktivna');
    }

    public function test_new_category_goes_to_the_end_and_is_active(): void
    {
        $this->actingAs($this->editor)
            ->post(route('admin.categories.store'), ['name' => 'Dezerti', 'is_active' => 1])
            ->assertSessionHasNoErrors();

        $dessert = Category::where('slug', 'dezerti')->sole();
        $this->assertTrue($dessert->is_active);
        $this->assertSame(30, $dessert->sort_order);   // posle najvećeg (20)
    }

    public function test_menu_follows_category_order_and_hides_inactive_categories(): void
    {
        $drink = Product::create(['name' => 'Coca cola', 'price_delivery' => 150, 'price_takeaway' => 150, 'category_id' => $this->drinks->id]);
        RestaurantProductStatus::create([
            'restaurant_id' => $this->miljakovac->id, 'product_id' => $drink->id,
            'is_available' => true, 'price_delivery' => 150, 'price_takeaway' => 150,
        ]);

        $session = ['restaurant_id' => $this->miljakovac->id];

        // Piće (10) pre jela (20)
        $this->withSession($session)->get(route('index'))->assertSeeInOrder(['Piće', 'Jela sa mesom']);

        $this->meals->update(['sort_order' => 1]);
        $this->withSession($session)->get(route('index'))->assertSeeInOrder(['Jela sa mesom', 'Piće']);

        $this->meals->update(['is_active' => false]);
        $this->withSession($session)->get(route('index'))->assertDontSee('Kung pao')->assertSee('Coca cola');
        $this->withSession($session)->get(route('jelovnik.kategorija', 'jela-sa-mesom'))->assertNotFound();
        $this->withSession($session)->get(route('dish.showWithSuggestions', $this->meal->id))->assertNotFound();
    }

    public function test_products_from_inactive_category_cannot_be_added_or_ordered(): void
    {
        $session = ['restaurant_id' => $this->miljakovac->id, 'order_type' => 'takeaway'];
        $this->meals->update(['is_active' => false]);

        $this->withSession($session)
            ->post(route('cart.add'), ['product_id' => $this->meal->id, 'quantity' => 1], ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertUnprocessable()
            ->assertJsonPath('success', false);

        // Stavka koja je ranije ubačena u korpu ne može da prođe pri slanju
        $this->withSession($session + ['cart' => [['product_id' => $this->meal->id, 'quantity' => 1, 'details' => []]]])
            ->postJson(route('order.submit'), ['ime' => 'Kupac'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.cart.0', fn ($message) => str_contains($message, 'Kung pao'));

        $this->assertSame(0, Order::count());
    }

    public function test_unavailable_product_in_restaurant_cannot_be_added_to_cart(): void
    {
        RestaurantProductStatus::where('restaurant_id', $this->miljakovac->id)->update(['is_available' => false]);

        $this->withSession(['restaurant_id' => $this->miljakovac->id])
            ->post(route('cart.add'), ['product_id' => $this->meal->id, 'quantity' => 1], ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertUnprocessable();

        $this->assertNull(session('cart'));
    }

    private function localStatus(Restaurant $restaurant): RestaurantProductStatus
    {
        return RestaurantProductStatus::where('restaurant_id', $restaurant->id)->where('product_id', $this->meal->id)->sole();
    }

    private function user(string $email, string $role, ?int $restaurantId = null): User
    {
        return User::forceCreate([
            'name' => ucfirst($role), 'email' => $email, 'password' => Hash::make('password'),
            'role' => $role, 'restaurant_id' => $restaurantId,
        ]);
    }
}
