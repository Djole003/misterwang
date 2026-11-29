<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\Restaurant;
use App\Models\RestaurantProductStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminIsolationTest extends TestCase
{
    use RefreshDatabase;

    private Restaurant $miljakovac;

    private Restaurant $vracar;

    private User $adminMiljakovac;

    private User $editor;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->miljakovac = Restaurant::create(['name' => 'Miljakovac', 'slug' => 'miljakovac', 'is_active' => true]);
        $this->vracar = Restaurant::create(['name' => 'Vračar', 'slug' => 'vracar', 'is_active' => true]);

        $this->adminMiljakovac = $this->user('admin-m@example.test', 'admin', $this->miljakovac->id);
        $this->editor = $this->user('editor@example.test', 'editor');

        $category = Category::create(['name' => 'Jela sa mesom', 'slug' => 'jela-sa-mesom']);
        $this->product = Product::create(['name' => 'Kung pao', 'price_delivery' => 1000, 'price_takeaway' => 900, 'category_id' => $category->id]);

        foreach ([$this->miljakovac, $this->vracar] as $restaurant) {
            RestaurantProductStatus::create([
                'restaurant_id' => $restaurant->id, 'product_id' => $this->product->id,
                'is_available' => true, 'price_delivery' => 1000, 'price_takeaway' => 900,
            ]);
        }
    }

    public function test_restaurant_admin_cannot_create_edit_or_delete_shared_products(): void
    {
        $payload = [
            'name' => 'Hakovano', 'price_delivery' => 1, 'price_takeaway' => 1,
            'category_id' => $this->product->category_id,
        ];

        $this->actingAs($this->adminMiljakovac)->get('/admin/products/create')->assertForbidden();
        $this->actingAs($this->adminMiljakovac)->post('/admin/products', $payload)->assertForbidden();
        $this->actingAs($this->adminMiljakovac)->get("/admin/products/{$this->product->id}/edit")->assertForbidden();
        $this->actingAs($this->adminMiljakovac)->put("/admin/products/{$this->product->id}", $payload)->assertForbidden();
        $this->actingAs($this->adminMiljakovac)->delete("/admin/products/{$this->product->id}")->assertForbidden();

        $this->product->refresh();
        $this->assertSame('Kung pao', $this->product->name);
        $this->assertEquals(1000, $this->product->price_delivery);
        $this->assertSame(1, Product::count());
    }

    public function test_restaurant_admin_still_sees_product_list(): void
    {
        $this->actingAs($this->adminMiljakovac)->get(route('admin.products.index'))->assertOk()->assertSee('Kung pao');
    }

    public function test_editor_can_still_manage_shared_catalog(): void
    {
        $this->actingAs($this->editor)
            ->delete("/admin/products/{$this->product->id}")
            ->assertRedirect(route('admin.products.index'));

        $this->assertModelMissing($this->product);
    }

    public function test_availability_toggle_changes_only_admins_own_restaurant(): void
    {
        // Pokušaj podmetanja tuđeg lokala kroz request i sesiju
        $this->actingAs($this->adminMiljakovac)
            ->withSession(['restaurant_id' => $this->vracar->id])
            ->postJson(route('admin.products.toggleAvailability', $this->product), ['restaurant_id' => $this->vracar->id])
            ->assertOk()
            ->assertJson(['is_available' => false]);

        $this->assertFalse((bool) $this->productStatus($this->miljakovac)->is_available);
        $this->assertTrue((bool) $this->productStatus($this->vracar)->is_available);
    }

    public function test_admin_cannot_access_other_restaurants_orders(): void
    {
        $foreignOrder = Order::create([
            'restaurant_id' => $this->vracar->id, 'status' => 'primljena', 'order_type' => 'takeaway',
            'total_price' => 500, 'delivery_info' => ['ime' => 'Tuđi kupac'],
        ]);

        $this->actingAs($this->adminMiljakovac)->get(route('admin.orders.details', $foreignOrder->id))->assertNotFound();
        $this->actingAs($this->adminMiljakovac)->postJson(route('admin.orders.accept', $foreignOrder), ['minutes' => 20])->assertForbidden();
        $this->actingAs($this->adminMiljakovac)->post(route('admin.orders.reject', $foreignOrder), ['reason' => 'x'])->assertForbidden();
        $this->actingAs($this->adminMiljakovac)->postJson(route('admin.orders.ready', $foreignOrder))->assertForbidden();

        $this->assertSame('primljena', $foreignOrder->fresh()->status);

        $this->actingAs($this->adminMiljakovac)->get(route('admin.orders.index'))->assertOk()->assertDontSee('Tuđi kupac');
    }

    public function test_admin_can_accept_own_order(): void
    {
        $order = Order::create([
            'restaurant_id' => $this->miljakovac->id, 'status' => 'primljena', 'order_type' => 'takeaway',
            'total_price' => 500, 'delivery_info' => ['ime' => 'Moj kupac'],
        ]);

        $this->actingAs($this->adminMiljakovac)
            ->postJson(route('admin.orders.accept', $order), ['minutes' => 20])
            ->assertOk();

        $this->assertSame('u_pripremi', $order->fresh()->status);
    }

    public function test_admin_cannot_switch_to_another_restaurant(): void
    {
        $this->actingAs($this->adminMiljakovac)
            ->post(route('admin.switchRestaurant'), ['restaurant_id' => $this->vracar->id])
            ->assertForbidden();

        $this->actingAs($this->adminMiljakovac)
            ->post(route('select.restaurant.store'), ['restaurant_id' => $this->vracar->id]);

        $this->actingAs($this->adminMiljakovac)->get(route('admin.dashboard'))->assertOk();
        $this->assertSame($this->miljakovac->id, (int) session('restaurant_id'));
    }

    public function test_deactivated_user_cannot_log_in_and_is_logged_out(): void
    {
        $inactive = $this->user('neaktivan@example.test', 'user');
        $inactive->forceFill(['active' => false])->save();

        $this->post('/login', ['email' => 'neaktivan@example.test', 'password' => 'password'])
            ->assertSessionHasErrors(['email' => 'Ovaj nalog je deaktiviran. Obratite se administratoru.']);
        $this->assertGuest();

        // Već prijavljen korisnik koji bude deaktiviran se odjavljuje na sledećem zahtevu
        $this->actingAs($inactive)->get(route('user.orders.index'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_active_user_can_log_in(): void
    {
        $this->user('aktivan@example.test', 'user');

        $this->post('/login', ['email' => 'aktivan@example.test', 'password' => 'password'])
            ->assertSessionHasNoErrors();
        $this->assertAuthenticated();
    }

    public function test_admin_role_requires_restaurant(): void
    {
        $customer = $this->user('kupac@example.test', 'user');

        $this->actingAs($this->editor)
            ->post(route('admin.users.updateRole', $customer->id), ['role' => 'admin'])
            ->assertSessionHasErrors('restaurant_id');
        $this->assertSame('user', $customer->fresh()->role);

        $this->actingAs($this->editor)
            ->post(route('admin.users.updateRole', $customer->id), ['role' => 'admin', 'restaurant_id' => $this->vracar->id])
            ->assertSessionHasNoErrors();

        $customer->refresh();
        $this->assertSame('admin', $customer->role);
        $this->assertSame($this->vracar->id, (int) $customer->restaurant_id);

        // Vraćanje na kupca uklanja vezu sa lokalom
        $this->actingAs($this->editor)->post(route('admin.users.updateRole', $customer->id), ['role' => 'user']);
        $this->assertNull($customer->fresh()->restaurant_id);
    }

    public function test_editor_cannot_remove_own_editor_role_and_admin_cannot_manage_users(): void
    {
        $this->actingAs($this->editor)
            ->post(route('admin.users.updateRole', $this->editor->id), ['role' => 'user'])
            ->assertSessionHas('error');
        $this->assertSame('editor', $this->editor->fresh()->role);

        $this->actingAs($this->adminMiljakovac)->get(route('admin.users.index'))->assertForbidden();
    }

    private function productStatus(Restaurant $restaurant): RestaurantProductStatus
    {
        return RestaurantProductStatus::where('restaurant_id', $restaurant->id)->where('product_id', $this->product->id)->first();
    }

    private function user(string $email, string $role, ?int $restaurantId = null): User
    {
        return User::forceCreate([
            'name' => ucfirst($role), 'email' => $email, 'password' => Hash::make('password'),
            'role' => $role, 'restaurant_id' => $restaurantId,
        ]);
    }
}
