<?php

namespace App\Http\Middleware;

use App\Models\Restaurant;
use App\Services\RestaurantStatusService;
use Closure;
use Illuminate\Http\Request;

class CheckRestaurantOpen
{
    protected $restaurantStatusService;

    public function __construct(RestaurantStatusService $restaurantStatusService)
    {
        $this->restaurantStatusService = $restaurantStatusService;
    }

    public function handle(Request $request, Closure $next)
    {
        $restaurantId = session('restaurant_id');

        // Ako nije izabran restoran – dozvoli prolaz
        if (! $restaurantId) {
            return $next($request);
        }

        $restaurant = Restaurant::find($restaurantId);

        // Ako restoran ne postoji – dozvoli prolaz
        if (! $restaurant) {
            return $next($request);
        }

        // Provera da li je restoran otvoren
        if (! $this->restaurantStatusService->isRestaurantOpen($restaurant)) {

            // Checkout na /pocetna (AJAX) dobija JSON poruku umesto redirect-a
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => '⏰ Restoran trenutno ne radi. Poručivanje je onemogućeno.',
                    'errors' => ['restaurant' => ['⏰ Restoran trenutno ne radi. Poručivanje je onemogućeno.']],
                ], 422);
            }

            return redirect()
                ->route('order.cart')
                ->with(
                    'error',
                    '⏰ Restoran trenutno ne radi. Poručivanje je onemogućeno.'
                );
        }

        return $next($request);
    }
}
