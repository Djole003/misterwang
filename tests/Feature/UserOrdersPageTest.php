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

class UserOrdersPageTest extends TestCase
{
    use RefreshDatabase;

    private Restaurant $restaurant;

    private User $customer;

    private User $otherCustomer;

    private Product $meal;

    protected function setUp(): void
    {
        parent::setUp();

        $this->restaurant = Restaurant::create(['name' => 'Miljakovac', 'slug' => 'miljakovac', 'is_active' => true]);
        $this->customer = $this->createUser('kupac@example.test');
        $this->otherCustomer = $this->createUser('drugi@example.test');

        $category = Category::create(['name' => 'Jela sa mesom', 'slug' => 'jela-sa-mesom']);
        $this->meal = Product::create(['name' => 'Kung pao', 'price_delivery' => 1000, 'price_takeaway' => 900, 'category_id' => $category->id, 'has_size' => true]);

        RestaurantProductStatus::create([
            'restaurant_id' => $this->restaurant->id,
            'product_id' => $this->meal->id,
            'is_available' => true,
            'price_delivery' => 1000,
            'price_takeaway' => 900,
        ]);
    }

    public function test_empty_state_links_to_order_page(): void
    {
        $this->actingAs($this->customer)
            ->get(route('user.orders.index'))
            ->assertOk()
            ->assertSee('Još nemate narudžbina')
            ->assertSee(route('index'), false);
    }

    public function test_user_sees_only_own_orders_and_spent_counts_only_accepted_orders(): void
    {
        $this->createOrder($this->customer, 'zavrsena', 1111);
        $this->createOrder($this->customer, 'rejected', 2222, ['rejection_reason' => 'Tehnički problem']);
        $this->createOrder($this->customer, 'Otkazana', 3333);
        $this->createOrder($this->customer, 'primljena', 444);   // na čekanju – ne računa se
        $this->createOrder($this->customer, 'u_pripremi', 555);  // prihvaćena – računa se
        $this->createOrder($this->otherCustomer, 'zavrsena', 9999);

        $response = $this->actingAs($this->customer)->get(route('user.orders.index'))->assertOk();

        $response
            ->assertSee('1.111 RSD')
            ->assertSee('Razlog: Tehnički problem')
            ->assertSee('Odbijena')
            ->assertSee('Otkazana')
            ->assertDontSee('9.999 RSD');

        $stats = $response->viewData('stats');
        $this->assertSame(5, $stats['total_orders']);
        $this->assertSame(1666.0, $stats['total_spent']);   // 1111 + 555
    }

    public function test_active_order_is_shown_separately_and_estimated_time_only_after_acceptance(): void
    {
        $this->createOrder($this->customer, 'primljena', 500, ['ready_at' => now()->addMinutes(30)]);

        $this->actingAs($this->customer)
            ->get(route('user.orders.index'))
            ->assertOk()
            ->assertSee('Trenutne porudžbine')
            ->assertSee('Čekamo da restoran prihvati porudžbinu')
            ->assertDontSee('Procenjeno vreme');

        Order::query()->update(['status' => 'u_pripremi', 'ready_at' => now()->setTime(18, 45)]);

        $this->actingAs($this->customer)
            ->get(route('user.orders.index'))
            ->assertSee('Procenjeno vreme')
            ->assertSee('18:45');
    }

    public function test_order_details_show_items_options_and_stored_prices(): void
    {
        $order = $this->createOrder($this->customer, 'zavrsena', 1800, ['order_type' => 'delivery', 'delivery_price' => 200, 'delivery_zone' => 'Zona 1']);

        OrderProduct::create([
            'order_id' => $order->id,
            'product_id' => $this->meal->id,
            'quantity' => 2,
            'details' => ['size' => 'velika', 'sos' => 'Soja', 'notes' => 'bez luka'],
            'unit_price' => 800,
            'line_total' => 1600,
        ]);

        $this->actingAs($this->customer)
            ->get(route('user.orders.index'))
            ->assertOk()
            ->assertSee('Kung pao')
            ->assertSee('Veličina: Velika')
            ->assertSee('Sos: Soja')
            ->assertSee('bez luka')
            ->assertSee('1.600 RSD')
            ->assertSee('Dostava (Zona 1)');
    }

    public function test_repeat_puts_items_back_in_cart_with_recalculated_prices(): void
    {
        $order = $this->createOrder($this->customer, 'rejected', 1000);
        OrderProduct::create([
            'order_id' => $order->id,
            'product_id' => $this->meal->id,
            'quantity' => 2,
            'details' => ['size' => 'mala'],
            'unit_price' => 1,
            'line_total' => 2,
        ]);

        $this->actingAs($this->customer)
            ->withSession(['restaurant_id' => $this->restaurant->id, 'order_type' => 'delivery'])
            ->post(route('orders.repeat', $order))
            ->assertRedirect(route('index').'#korpa')        // nova stranica sa otvorenom bočnom korpom
            ->assertSessionHas('success');

        $this->assertSame([[
            'product_id' => $this->meal->id,
            'quantity' => 2,
            'details' => ['size' => 'mala'],
        ]], session('cart'));

        // Cena u korpi se računa ponovo (1000 − 15% = 850 × 2), ne iz stare porudžbine
        $this->getJson(route('cart.data'))->assertJsonPath('cart_total', 1700);
    }

    public function test_user_cannot_repeat_someone_elses_order(): void
    {
        $order = $this->createOrder($this->otherCustomer, 'zavrsena', 1000);

        $this->actingAs($this->customer)
            ->post(route('orders.repeat', $order))
            ->assertForbidden();
    }

    private function createUser(string $email): User
    {
        return User::forceCreate([
            'name' => 'Kupac',
            'email' => $email,
            'password' => Hash::make('password'),
            'role' => 'user',
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createOrder(User $user, string $status, float $total, array $attributes = []): Order
    {
        $order = new Order(array_merge([
            'user_id' => $user->id,
            'restaurant_id' => $this->restaurant->id,
            'status' => $status,
            'order_type' => 'takeaway',
            'total_price' => $total,
            'delivery_info' => ['ime' => 'Kupac'],
        ], array_intersect_key($attributes, array_flip(['order_type', 'delivery_price', 'delivery_zone']))));

        foreach (array_diff_key($attributes, array_flip(['order_type', 'delivery_price', 'delivery_zone'])) as $key => $value) {
            $order->{$key} = $value;
        }

        $order->save();

        return $order;
    }
}
