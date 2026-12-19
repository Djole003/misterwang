<?php

namespace Tests\Feature;

use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class HomeRedirectTest extends TestCase
{
    use RefreshDatabase;

    private Restaurant $first;

    private Restaurant $second;

    protected function setUp(): void
    {
        parent::setUp();

        $this->first = Restaurant::create(['name' => 'Miljakovac', 'slug' => 'miljakovac', 'is_active' => true]);
        $this->second = Restaurant::create(['name' => 'Vračar', 'slug' => 'vracar', 'is_active' => true]);
    }

    public function test_root_redirects_to_order_page_and_selects_configured_default(): void
    {
        config(['ordering.default_restaurant_id' => $this->second->id]);

        $this->get('/')->assertRedirect(route('index'));

        $this->assertSame($this->second->id, session('restaurant_id'));
    }

    public function test_root_keeps_restaurant_already_in_session(): void
    {
        config(['ordering.default_restaurant_id' => $this->first->id]);

        $this->withSession(['restaurant_id' => $this->second->id])
            ->get('/')
            ->assertRedirect(route('index'));

        $this->assertSame($this->second->id, session('restaurant_id'));
    }

    public function test_inactive_or_missing_default_falls_back_to_first_active_restaurant(): void
    {
        $this->first->update(['is_active' => false]);
        config(['ordering.default_restaurant_id' => $this->first->id]);

        $this->get('/')->assertRedirect(route('index'));
        $this->assertSame($this->second->id, session('restaurant_id'));

        session()->forget('restaurant_id');
        config(['ordering.default_restaurant_id' => 999]);

        $this->get('/')->assertRedirect(route('index'));
        $this->assertSame($this->second->id, session('restaurant_id'));
    }

    public function test_without_any_active_restaurant_old_selection_page_is_shown(): void
    {
        Restaurant::query()->update(['is_active' => false]);

        $this->get('/')->assertRedirect(route('select.restaurant'));
        $this->get(route('select.restaurant'))->assertOk();
    }

    public function test_old_restaurant_selection_page_and_switch_still_work(): void
    {
        $this->get(route('select.restaurant'))
            ->assertOk()
            ->assertSee('Vračar');

        $this->post(route('select.restaurant.store'), ['restaurant_id' => $this->second->id])
            ->assertRedirect(route('index'));

        $this->assertSame($this->second->id, (int) session('restaurant_id'));
    }

    public function test_admin_root_redirect_is_unchanged(): void
    {
        $admin = User::forceCreate([
            'name' => 'Admin',
            'email' => 'admin@example.test',
            'password' => Hash::make('password'),
            'role' => 'admin',
            'restaurant_id' => $this->second->id,
        ]);

        $this->actingAs($admin)->get('/')->assertRedirect(route('index'));
        $this->actingAs($admin)->get(route('select.restaurant'))->assertRedirect(route('index'));
        $this->actingAs($admin)->get(route('index'))->assertOk();

        // Admin je i dalje vezan za svoj lokal
        $this->assertSame($this->second->id, (int) session('restaurant_id'));
    }
}
