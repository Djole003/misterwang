<?php

namespace Tests\Feature;

use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Ispravke iz produkcijskog audita: "Remember me" prijava i /switch-restaurant za gosta.
 */
class ProductionFixesTest extends TestCase
{
    use RefreshDatabase;

    public function test_users_table_has_remember_token_column(): void
    {
        $this->assertTrue(Schema::hasColumn('users', 'remember_token'));
    }

    public function test_login_with_remember_me_works(): void
    {
        Restaurant::create(['name' => 'Miljakovac', 'slug' => 'miljakovac', 'is_active' => true]);

        $user = User::forceCreate([
            'name' => 'Kupac', 'email' => 'kupac@example.test', 'password' => Hash::make('password'), 'role' => 'user',
        ]);

        $this->post('/login', ['email' => 'kupac@example.test', 'password' => 'password', 'remember' => 'on'])
            ->assertRedirect();

        $this->assertAuthenticatedAs($user);
        $this->assertNotEmpty($user->fresh()->remember_token);
    }

    public function test_guest_cannot_switch_restaurant_and_gets_login_redirect(): void
    {
        $restaurant = Restaurant::create(['name' => 'Miljakovac', 'slug' => 'miljakovac', 'is_active' => true]);

        $this->withSession(['restaurant_id' => $restaurant->id])
            ->post(route('admin.switchRestaurant'), ['restaurant_id' => $restaurant->id])
            ->assertRedirect(route('login'));
    }

    public function test_customer_still_cannot_switch_restaurant(): void
    {
        $restaurant = Restaurant::create(['name' => 'Miljakovac', 'slug' => 'miljakovac', 'is_active' => true]);
        $customer = User::forceCreate([
            'name' => 'Kupac', 'email' => 'kupac@example.test', 'password' => Hash::make('password'), 'role' => 'user',
        ]);

        $this->actingAs($customer)
            ->withSession(['restaurant_id' => $restaurant->id])
            ->post(route('admin.switchRestaurant'), ['restaurant_id' => $restaurant->id])
            ->assertForbidden();
    }
}
