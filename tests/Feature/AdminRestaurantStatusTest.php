<?php

namespace Tests\Feature;

use App\Models\RadnoVreme;
use App\Models\Restaurant;
use App\Models\User;
use App\Services\RestaurantStatusService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminRestaurantStatusTest extends TestCase
{
    use RefreshDatabase;

    private Restaurant $firstRestaurant;

    private Restaurant $secondRestaurant;

    protected function setUp(): void
    {
        parent::setUp();

        // Ponedeljak u podne – oba lokala rade po radnom vremenu
        Carbon::setTestNow('2026-11-23 12:00:00');

        $this->firstRestaurant = Restaurant::create(['name' => 'Miljakovac', 'slug' => 'miljakovac', 'is_active' => true]);
        $this->secondRestaurant = Restaurant::create(['name' => 'Vračar', 'slug' => 'vracar', 'is_active' => true]);

        foreach ([$this->firstRestaurant, $this->secondRestaurant] as $restaurant) {
            $hours = new RadnoVreme(['dan' => 1, 'otvara_se' => '09:00:00', 'zatvara_se' => '21:00:00']);
            $hours->restaurant_id = $restaurant->id;
            $hours->save();
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_admin_toggle_closes_only_own_restaurant(): void
    {
        $admin = $this->createUser('admin', $this->firstRestaurant->id);
        $service = app(RestaurantStatusService::class);

        $this->actingAs($admin)
            ->from(route('admin.dashboard'))
            ->post(route('admin.restaurant.toggle'))
            ->assertRedirect(route('admin.dashboard'));

        $this->assertTrue($service->isManuallyClosed($this->firstRestaurant));
        $this->assertFalse($service->isRestaurantOpen($this->firstRestaurant));

        $this->assertFalse($service->isManuallyClosed($this->secondRestaurant));
        $this->assertTrue($service->isRestaurantOpen($this->secondRestaurant));

        // Ponovni klik otvara lokal
        $this->actingAs($admin)->post(route('admin.restaurant.toggle'));
        $this->assertTrue($service->isRestaurantOpen($this->firstRestaurant));
        $this->assertSame(1, DB::table('restaurant_status')->where('restaurant_id', $this->firstRestaurant->id)->count());
    }

    public function test_dashboard_shows_status_of_session_restaurant(): void
    {
        $admin = $this->createUser('admin', $this->firstRestaurant->id);
        app(RestaurantStatusService::class)->setManuallyOpen($this->secondRestaurant, false);

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            // Novi dashboard (Faza 1): naziv lokala i dugme prema ručnom statusu SVOG lokala (Vračar je zatvoren)
            ->assertSee('Miljakovac')
            ->assertSee('Otvoren – prima porudžbine.')
            ->assertSee('Zatvori lokal');
    }

    public function test_manually_closed_restaurant_blocks_ordering_regardless_of_hours(): void
    {
        app(RestaurantStatusService::class)->setManuallyOpen($this->firstRestaurant, false);

        $this->withSession([
            'restaurant_id' => $this->firstRestaurant->id,
            'cart' => [['product_id' => 1, 'quantity' => 1, 'details' => []]],
        ])
            ->get(route('order.checkout'))
            ->assertRedirect(route('order.cart'))
            ->assertSessionHas('error');
    }

    public function test_restaurant_without_status_row_is_not_manually_closed(): void
    {
        // Npr. stari red bez restaurant_id iz ranijeg seeder-a ne utiče ni na jedan lokal
        DB::table('restaurant_status')->insert(['restaurant_id' => null, 'is_open' => false]);

        $this->assertTrue(app(RestaurantStatusService::class)->isRestaurantOpen($this->firstRestaurant));
    }

    private function createUser(string $role, ?int $restaurantId): User
    {
        return User::forceCreate([
            'name' => ucfirst($role),
            'email' => $role.'@example.test',
            'password' => Hash::make('password'),
            'role' => $role,
            'restaurant_id' => $restaurantId,
        ]);
    }
}
