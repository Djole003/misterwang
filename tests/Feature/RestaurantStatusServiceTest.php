<?php

namespace Tests\Feature;

use App\Models\RadnoVreme;
use App\Models\Restaurant;
use App\Services\RestaurantStatusService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RestaurantStatusServiceTest extends TestCase
{
    use RefreshDatabase;

    private RestaurantStatusService $service;

    private Restaurant $restaurant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = new RestaurantStatusService;
        $this->restaurant = Restaurant::create(['name' => 'Lokal 1', 'slug' => 'lokal-1', 'is_active' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_open_during_regular_hours_and_closed_outside(): void
    {
        // 2026-11-23 je ponedeljak (dan 1)
        $this->setHours(1, '09:00:00', '21:40:00');

        $this->assertOpenAt('2026-11-23 09:00:00', true);
        $this->assertOpenAt('2026-11-23 15:00:00', true);
        $this->assertOpenAt('2026-11-23 08:59:00', false);
        $this->assertOpenAt('2026-11-23 21:40:00', false);
    }

    public function test_closing_after_midnight_counts_as_same_working_day(): void
    {
        // Petak 18:00 – 02:00 (subota ujutru), subota ne radi
        $this->setHours(5, '18:00:00', '02:00:00');
        $this->setHours(6, null, null);

        $this->assertOpenAt('2026-11-27 23:30:00', true);   // petak uveče
        $this->assertOpenAt('2026-11-28 01:30:00', true);   // subota posle ponoći → petkovo radno vreme
        $this->assertOpenAt('2026-11-28 02:00:00', false);  // zatvoreno u 02:00
        $this->assertOpenAt('2026-11-27 17:00:00', false);  // pre otvaranja
    }

    public function test_closing_exactly_at_midnight(): void
    {
        $this->setHours(1, '10:00:00', '00:00:00');

        $this->assertOpenAt('2026-11-23 23:59:00', true);
        $this->assertOpenAt('2026-11-24 00:00:00', false);
    }

    public function test_day_without_hours_and_inactive_restaurant_are_closed(): void
    {
        $this->setHours(6, null, null);
        $this->setHours(1, '09:00:00', '21:00:00');

        $this->assertOpenAt('2026-11-28 12:00:00', false);

        $this->restaurant->update(['is_active' => false]);
        $this->assertOpenAt('2026-11-23 12:00:00', false);
    }

    public function test_closed_message_for_banner(): void
    {
        $this->setHours(1, '09:00:00', '21:40:00');
        $this->setHours(6, null, null);

        Carbon::setTestNow('2026-11-23 12:00:00');
        $this->assertNull($this->service->getClosedMessage($this->restaurant));

        Carbon::setTestNow('2026-11-23 22:00:00');
        $this->assertSame(
            'Nažalost, lokal je trenutno zatvoren. Radno vreme danas je 09:00 - 21:40h.',
            $this->service->getClosedMessage($this->restaurant)
        );

        Carbon::setTestNow('2026-11-28 12:00:00');
        $this->assertSame('Nažalost, lokal danas ne radi.', $this->service->getClosedMessage($this->restaurant));
    }

    public function test_banner_is_shown_on_site_when_restaurant_is_closed(): void
    {
        $this->setHours(1, '09:00:00', '21:40:00');
        Carbon::setTestNow('2026-11-23 22:00:00');

        $this->withSession(['restaurant_id' => $this->restaurant->id])
            ->get(route('order.cart'))
            ->assertOk()
            ->assertSee('Radno vreme danas je 09:00 - 21:40h.');
    }

    private function assertOpenAt(string $dateTime, bool $expected): void
    {
        Carbon::setTestNow($dateTime);

        $this->assertSame($expected, $this->service->isRestaurantOpen($this->restaurant), 'Očekivano '.($expected ? 'otvoreno' : 'zatvoreno')." u {$dateTime}");
    }

    private function setHours(int $day, ?string $opens, ?string $closes): void
    {
        $hours = new RadnoVreme(['dan' => $day, 'otvara_se' => $opens, 'zatvara_se' => $closes]);
        $hours->restaurant_id = $this->restaurant->id;
        $hours->save();
    }
}
