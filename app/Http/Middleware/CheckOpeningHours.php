<?php

namespace App\Http\Middleware;

use App\Models\Restaurant;
use App\Services\RestaurantStatusService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Deli poruku $openingMessage sa view-ovima (baner u layouts/app.blade.php) kada izabrani lokal ne radi.
 * Ne blokira zahtev – blokiranje poručivanja radi CheckRestaurantOpen ('restaurant.open').
 * Oba koriste RestaurantStatusService kao jedini izvor istine.
 */
class CheckOpeningHours
{
    public function __construct(private RestaurantStatusService $restaurantStatusService) {}

    public function handle(Request $request, Closure $next): Response
    {
        $restaurantId = session('restaurant_id');

        // Ako korisnik još nije izabrao lokal, nema provere
        if (! $restaurantId) {
            return $next($request);
        }

        $restaurant = Restaurant::find($restaurantId);

        if ($restaurant) {
            view()->share('openingMessage', $this->restaurantStatusService->getClosedMessage($restaurant));
        }

        return $next($request);
    }
}
