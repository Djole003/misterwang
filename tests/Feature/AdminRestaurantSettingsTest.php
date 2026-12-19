<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\DeliveryZone;
use App\Models\Product;
use App\Models\RadnoVreme;
use App\Models\Restaurant;
use App\Models\RestaurantContact;
use App\Models\RestaurantProductStatus;
use App\Models\User;
use App\Services\PriceService;
use App\Services\RestaurantStatusService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Admin Faza 4: podaci lokala, radno vreme i dostava – samo za sopstveni lokal.
 */
class AdminRestaurantSettingsTest extends TestCase
{
    use RefreshDatabase;

    private Restaurant $miljakovac;

    private Restaurant $vracar;

    private User $admin;

    private User $editor;

    private DeliveryZone $ownZone;

    private DeliveryZone $foreignZone;

    protected function setUp(): void
    {
        parent::setUp();

        $this->miljakovac = Restaurant::create(['name' => 'Miljakovac', 'slug' => 'miljakovac', 'is_active' => true, 'charges_delivery' => true]);
        $this->vracar = Restaurant::create(['name' => 'Vračar', 'slug' => 'vracar', 'is_active' => true]);

        $this->admin = $this->user('admin@example.test', 'admin', $this->miljakovac->id);
        $this->editor = $this->user('editor@example.test', 'editor');

        RestaurantContact::create(['restaurant_id' => $this->miljakovac->id, 'address' => 'Borska 45', 'phone' => '064 111 222']);
        RestaurantContact::create(['restaurant_id' => $this->vracar->id, 'address' => 'Vračar 1', 'phone' => '064 333 444']);

        $polygon = [['lat' => 44.0, 'lng' => 20.0], ['lat' => 45.0, 'lng' => 20.0], ['lat' => 45.0, 'lng' => 21.0], ['lat' => 44.0, 'lng' => 21.0]];
        $this->ownZone = DeliveryZone::create(['restaurant_id' => $this->miljakovac->id, 'name' => 'Zelena', 'price' => 100, 'minimum_amount' => 1100, 'polygon' => $polygon]);
        $this->foreignZone = DeliveryZone::create(['restaurant_id' => $this->vracar->id, 'name' => 'Vračar zona', 'price' => 0, 'minimum_amount' => 1300, 'polygon' => $polygon]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_admin_sees_settings_of_own_restaurant(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.restaurant.settings'))
            ->assertOk()
            ->assertSee('Borska 45')
            ->assertSee('Zelena')
            ->assertDontSee('Vračar zona')
            ->assertSee('Podešavanja lokala');
    }

    public function test_admin_updates_details_of_own_restaurant_only_even_with_tampered_id(): void
    {
        $this->actingAs($this->admin)
            ->withSession(['restaurant_id' => $this->vracar->id])
            ->put(route('admin.restaurant.settings.details'), [
                'restaurant_id' => $this->vracar->id,
                'name' => 'Miljakovac Centar',
                'address' => 'Nova 10',
                'phone' => '+381 64 555-666',
                'email' => 'lokal@example.test',
                'working_hours' => '10–22',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame('Miljakovac Centar', $this->miljakovac->fresh()->name);
        $this->assertSame('Nova 10', RestaurantContact::where('restaurant_id', $this->miljakovac->id)->value('address'));

        $this->assertSame('Vračar', $this->vracar->fresh()->name);
        $this->assertSame('Vračar 1', RestaurantContact::where('restaurant_id', $this->vracar->id)->value('address'));
    }

    public function test_details_are_validated(): void
    {
        $this->actingAs($this->admin)
            ->put(route('admin.restaurant.settings.details'), ['name' => '', 'address' => '', 'phone' => 'abc<script>', 'email' => 'nije-email'])
            ->assertSessionHasErrors(['name', 'address', 'phone', 'email']);
    }

    public function test_admin_saves_opening_hours_including_after_midnight_and_closed_day(): void
    {
        $hours = [];
        foreach ([1, 2, 3, 4, 5, 6, 0] as $day) {
            $hours[$day] = ['closed' => 0, 'opens' => '10:00', 'closes' => '22:00'];
        }
        $hours[5] = ['closed' => 0, 'opens' => '18:00', 'closes' => '02:00'];   // petak do 02:00
        $hours[0] = ['closed' => 1];                                             // nedelja ne radi

        $this->actingAs($this->admin)
            ->put(route('admin.restaurant.settings.hours'), ['hours' => $hours])
            ->assertSessionHasNoErrors();

        $friday = RadnoVreme::where('restaurant_id', $this->miljakovac->id)->where('dan', 5)->first();
        $this->assertSame('18:00:00', $friday->otvara_se);
        $this->assertSame('02:00:00', $friday->zatvara_se);
        $this->assertNull(RadnoVreme::where('restaurant_id', $this->miljakovac->id)->where('dan', 0)->value('otvara_se'));
        $this->assertSame(0, RadnoVreme::where('restaurant_id', $this->vracar->id)->count());

        $service = app(RestaurantStatusService::class);
        $restaurant = $this->miljakovac->fresh();

        $this->assertTrue($service->isRestaurantOpen($restaurant, Carbon::parse('2026-11-28 01:30:00')));   // subota posle ponoći = petak
        $this->assertFalse($service->isRestaurantOpen($restaurant, Carbon::parse('2026-11-28 02:30:00')));
        $this->assertFalse($service->isRestaurantOpen($restaurant, Carbon::parse('2026-11-29 12:00:00')));  // nedelja ne radi
    }

    public function test_hours_are_validated(): void
    {
        // Neispravan format vremena
        $this->actingAs($this->admin)
            ->put(route('admin.restaurant.settings.hours'), ['hours' => [1 => ['closed' => 0, 'opens' => '25:00', 'closes' => 'abc']]])
            ->assertSessionHasErrors(['hours.1.opens', 'hours.1.closes']);

        // Dan koji radi mora imati oba vremena
        $this->actingAs($this->admin)
            ->put(route('admin.restaurant.settings.hours'), ['hours' => [2 => ['closed' => 0, 'opens' => '10:00']]])
            ->assertSessionHasErrors(['hours.2.opens']);

        $this->assertSame(0, RadnoVreme::count());
    }

    public function test_closed_day_blocks_ordering(): void
    {
        Carbon::setTestNow('2026-11-29 12:00:00');   // nedelja

        $hours = [];
        foreach ([1, 2, 3, 4, 5, 6] as $day) {
            $hours[$day] = ['closed' => 0, 'opens' => '10:00', 'closes' => '22:00'];
        }
        $hours[0] = ['closed' => 1];

        $this->actingAs($this->admin)->put(route('admin.restaurant.settings.hours'), ['hours' => $hours]);

        $category = Category::create(['name' => 'Piće', 'slug' => 'pice']);
        $product = Product::create(['name' => 'Voda', 'price_delivery' => 100, 'price_takeaway' => 100, 'category_id' => $category->id]);
        RestaurantProductStatus::create(['restaurant_id' => $this->miljakovac->id, 'product_id' => $product->id, 'is_available' => true]);

        $this->actingAs($this->user('kupac@example.test', 'user'))
            ->withSession(['restaurant_id' => $this->miljakovac->id, 'order_type' => 'takeaway', 'cart' => [['product_id' => $product->id, 'quantity' => 1, 'details' => []]]])
            ->postJson(route('order.submit'), ['ime' => 'Kupac'])
            ->assertUnprocessable()
            ->assertJsonStructure(['errors' => ['restaurant']]);
    }

    public function test_admin_updates_delivery_only_for_own_zones(): void
    {
        $this->actingAs($this->admin)
            ->put(route('admin.restaurant.settings.delivery'), [
                'charges_delivery' => 0,
                'zones' => [
                    $this->ownZone->id => ['price' => 250, 'minimum' => 1500],
                    $this->foreignZone->id => ['price' => 999, 'minimum' => 1],   // tuđa zona – ignoriše se
                ],
            ])
            ->assertSessionHasNoErrors();

        $this->ownZone->refresh();
        $this->assertEquals(250, $this->ownZone->price);
        $this->assertSame(1500, (int) $this->ownZone->minimum_amount);
        $this->assertNotNull($this->ownZone->polygon);                       // granice zone ostaju
        $this->assertFalse($this->miljakovac->fresh()->charges_delivery);

        $this->foreignZone->refresh();
        $this->assertEquals(0, $this->foreignZone->price);
        $this->assertSame(1300, (int) $this->foreignZone->minimum_amount);
    }

    public function test_delivery_values_are_validated(): void
    {
        $this->actingAs($this->admin)
            ->put(route('admin.restaurant.settings.delivery'), ['zones' => [$this->ownZone->id => ['price' => -1, 'minimum' => 'x']]])
            ->assertSessionHasErrors(["zones.{$this->ownZone->id}.price", "zones.{$this->ownZone->id}.minimum"]);
    }

    public function test_charges_delivery_drives_checkout_delivery_price(): void
    {
        Http::fake(['nominatim.openstreetmap.org/*' => Http::response([['lat' => '44.5', 'lon' => '20.5']])]);
        $prices = app(PriceService::class);
        $zone = ['name' => 'Zelena', 'price' => 100, 'minimum' => 1100];

        $this->assertSame(100.0, $prices->deliveryPrice($this->miljakovac->id, $zone));
        $this->assertSame(0.0, $prices->deliveryPrice($this->vracar->id, $zone));

        // Provera zone na checkout-u vraća cenu prema podešavanju lokala
        $this->withSession(['restaurant_id' => $this->miljakovac->id])
            ->postJson(route('delivery.zone.check'), ['address' => 'Borska 45'])
            ->assertJsonPath('price', 100);

        $this->actingAs($this->admin)->put(route('admin.restaurant.settings.delivery'), ['charges_delivery' => 0]);

        $this->withSession(['restaurant_id' => $this->miljakovac->id])
            ->postJson(route('delivery.zone.check'), ['address' => 'Borska 45'])
            ->assertJsonPath('price', 0);
    }

    public function test_editor_edits_selected_restaurant(): void
    {
        $this->actingAs($this->editor)
            ->withSession(['restaurant_id' => $this->vracar->id])
            ->put(route('admin.restaurant.settings.delivery'), [
                'charges_delivery' => 1,
                'zones' => [$this->foreignZone->id => ['price' => 120, 'minimum' => 1400]],
            ])
            ->assertSessionHasNoErrors();

        $this->assertTrue($this->vracar->fresh()->charges_delivery);
        $this->assertEquals(120, $this->foreignZone->fresh()->price);
        $this->assertEquals(100, $this->ownZone->fresh()->price);
    }

    public function test_customer_cannot_access_restaurant_settings(): void
    {
        $this->actingAs($this->user('kupac2@example.test', 'user'))
            ->get(route('admin.restaurant.settings'))
            ->assertForbidden();
    }

    private function user(string $email, string $role, ?int $restaurantId = null): User
    {
        return User::forceCreate([
            'name' => ucfirst($role), 'email' => $email, 'password' => Hash::make('password'),
            'role' => $role, 'restaurant_id' => $restaurantId,
        ]);
    }
}
