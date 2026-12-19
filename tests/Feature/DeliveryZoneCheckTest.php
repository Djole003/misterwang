<?php

namespace Tests\Feature;

use App\Models\DeliveryZone;
use App\Models\Restaurant;
use App\Services\GeocodingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class DeliveryZoneCheckTest extends TestCase
{
    use RefreshDatabase;

    private Restaurant $restaurant;

    protected function setUp(): void
    {
        parent::setUp();

        RateLimiter::clear('delivery-zone-check');

        $this->restaurant = Restaurant::create(['name' => 'Lokal 1', 'slug' => 'lokal-1']);

        DeliveryZone::create([
            'restaurant_id' => $this->restaurant->id,
            'name' => 'Zona 1',
            'price' => 200,
            'minimum_amount' => 1000,
            'polygon' => [
                ['lat' => 44.0, 'lng' => 20.0],
                ['lat' => 45.0, 'lng' => 20.0],
                ['lat' => 45.0, 'lng' => 21.0],
                ['lat' => 44.0, 'lng' => 21.0],
            ],
        ]);
    }

    public function test_geocoding_result_is_cached_by_normalized_address(): void
    {
        Http::fake([
            'nominatim.openstreetmap.org/*' => Http::response([['lat' => '44.75', 'lon' => '20.45']]),
        ]);

        $service = app(GeocodingService::class);

        $this->assertSame([44.75, 20.45], $service->coordinatesFor('Bulevar  Oslobođenja 10 '));
        $this->assertSame([44.75, 20.45], $service->coordinatesFor('bulevar oslobođenja 10'));

        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => str_contains($request->header('User-Agent')[0] ?? '', 'ordering/1.0'));
    }

    public function test_not_found_address_is_cached_and_service_errors_are_not(): void
    {
        Http::fakeSequence('nominatim.openstreetmap.org/*')
            ->push([], 200)
            ->push('error', 500)
            ->push([['lat' => '44.5', 'lon' => '20.5']], 200);

        $service = app(GeocodingService::class);

        $this->assertNull($service->coordinatesFor('Nepostojeća 1'));
        $this->assertNull($service->coordinatesFor('Nepostojeća 1'));   // iz keša, bez poziva

        $this->assertNull($service->coordinatesFor('Druga ulica 5'));   // 500 → ne kešira se
        $this->assertSame([44.5, 20.5], $service->coordinatesFor('Druga ulica 5'));

        Http::assertSentCount(3);
    }

    public function test_check_delivery_zone_returns_zone_and_price(): void
    {
        $this->restaurant->update(['charges_delivery' => true]);   // lokal naplaćuje dostavu (restaurants.charges_delivery)

        Http::fake([
            'nominatim.openstreetmap.org/*' => Http::response([['lat' => '44.5', 'lon' => '20.5']]),
        ]);

        $this->withSession(['restaurant_id' => $this->restaurant->id])
            ->postJson(route('delivery.zone.check'), ['address' => 'Knez Mihailova 5'])
            ->assertOk()
            ->assertJson(['success' => true, 'zone' => 'Zona 1', 'price' => 200, 'minimum' => 1000]);
    }

    public function test_short_address_is_not_sent_to_nominatim(): void
    {
        Http::fake();

        $this->withSession(['restaurant_id' => $this->restaurant->id])
            ->postJson(route('delivery.zone.check'), ['address' => 'ab'])
            ->assertOk()
            ->assertJson(['success' => false]);

        Http::assertNothingSent();
    }

    public function test_check_delivery_zone_is_rate_limited(): void
    {
        Http::fake([
            'nominatim.openstreetmap.org/*' => Http::response([['lat' => '44.5', 'lon' => '20.5']]),
        ]);

        for ($attempt = 1; $attempt <= 10; $attempt++) {
            $this->withSession(['restaurant_id' => $this->restaurant->id])
                ->postJson(route('delivery.zone.check'), ['address' => 'Knez Mihailova 5'])
                ->assertOk();
        }

        $this->withSession(['restaurant_id' => $this->restaurant->id])
            ->postJson(route('delivery.zone.check'), ['address' => 'Knez Mihailova 5'])
            ->assertStatus(429)
            ->assertJson(['success' => false]);
    }
}
