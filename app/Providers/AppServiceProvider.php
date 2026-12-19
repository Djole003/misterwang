<?php

namespace App\Providers;

use App\Models\AddOn;
use App\Models\DeliveryZone;
use App\Models\Restaurant;
use App\Models\RestaurantContact;
use App\Services\PriceService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Jedna instanca po zahtevu, da se lokalne cene i dodaci ne učitavaju za svaki proizvod posebno.
        $this->app->scoped(PriceService::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Provera zone dostave poziva Nominatim – najviše 10 provera u minuti po IP adresi
        RateLimiter::for('delivery-zone-check', function (Request $request) {
            return Limit::perMinute(10)
                ->by($request->ip())
                ->response(fn () => response()->json([
                    'success' => false,
                    'message' => 'Previše provera adrese. Sačekajte minut pa pokušajte ponovo.',
                ], 429));
        });

        View::composer('*', function ($view) {

            $restaurantId = session('restaurant_id');

            $currentRestaurant = $restaurantId
                ? Restaurant::find($restaurantId)
                : null;

            // 🔹 KONTAKT PODACI
            $restaurantContact = $restaurantId
                ? RestaurantContact::where('restaurant_id', $restaurantId)->first()
                : null;

            // 🔹 ZONE
            $deliveryZones = $restaurantId
                ? DeliveryZone::where('restaurant_id', $restaurantId)->get()
                : collect();

            // 🔥 SAFE ADDONS (NEĆE VIŠE PUCI)
            try {
                $addons = AddOn::all();
            } catch (\Exception $e) {
                $addons = collect();
            }

            $view->with([
                'currentRestaurant' => $currentRestaurant,
                'restaurantContact' => $restaurantContact,
                'deliveryZones' => $deliveryZones,
                'addons' => $addons,
            ]);
        });
    }
}
