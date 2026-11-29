<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Restaurant;
use App\Services\RestaurantStatusService;
use Illuminate\Http\RedirectResponse;

class RestaurantStatusController extends Controller
{
    /**
     * Ručno otvara/zatvara SAMO lokal iz sesije (admin je uvek vezan za svoj lokal,
     * editor menja lokal koji je trenutno izabrao). Zatvoren lokal ne prima porudžbine
     * bez obzira na radno vreme.
     */
    public function toggle(RestaurantStatusService $restaurantStatusService): RedirectResponse
    {
        $restaurant = Restaurant::find(session('restaurant_id'));

        if (! $restaurant) {
            return redirect()->back()->with('error', 'Prvo izaberite lokal.');
        }

        $isManuallyClosed = $restaurantStatusService->isManuallyClosed($restaurant);

        $restaurantStatusService->setManuallyOpen($restaurant, $isManuallyClosed);

        return redirect()->back()->with(
            'success',
            $isManuallyClosed
                ? "✅ Lokal {$restaurant->name} je otvoren"
                : "⛔ Lokal {$restaurant->name} je zatvoren"
        );
    }
}
