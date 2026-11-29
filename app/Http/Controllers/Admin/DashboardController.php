<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Restaurant;
use App\Services\RestaurantStatsService;
use App\Services\RestaurantStatusService;
use Illuminate\View\View;

/**
 * Kontrolna tabla lokala. Admin uvek vidi svoj lokal (RestrictAdminToRestaurant),
 * editor vidi lokal izabran u header-u.
 */
class DashboardController extends Controller
{
    public function index(RestaurantStatsService $stats, RestaurantStatusService $restaurantStatusService): View
    {
        $restaurant = Restaurant::find(session('restaurant_id'));

        if (! $restaurant) {
            return view('admin.dashboard', ['restaurant' => null]);
        }

        $revenueByDay = $stats->revenueByDay($restaurant->id, 14);

        return view('admin.dashboard', [
            'restaurant' => $restaurant,
            // Ručni status (dugme otvori/zatvori) i stvarni status (uključuje radno vreme)
            'restaurantOpen' => ! $restaurantStatusService->isManuallyClosed($restaurant),
            'acceptingOrders' => $restaurantStatusService->isRestaurantOpen($restaurant),
            'summary' => $stats->summary($restaurant->id),
            'pendingOrders' => $stats->pendingOrders($restaurant->id),
            'recentOrders' => $stats->recentOrders($restaurant->id),
            'topProducts' => $stats->topProducts($restaurant->id),
            'revenueByDay' => $revenueByDay,
            'revenueMax' => max(1.0, (float) $revenueByDay->max('revenue')),
            'revenue14Days' => (float) $revenueByDay->sum('revenue'),
        ]);
    }
}
