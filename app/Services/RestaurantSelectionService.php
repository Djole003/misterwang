<?php

namespace App\Services;

use App\Models\Restaurant;

/**
 * Izbor lokala u sesiji: zadržava već izabran lokal, a ako ga nema bira podrazumevani
 * (config/ordering.php → default_restaurant_id, uz rezervu: prvi aktivan lokal po ID-u).
 */
class RestaurantSelectionService
{
    /**
     * Podrazumevani lokal – nikad neaktivan.
     */
    public function defaultRestaurant(): ?Restaurant
    {
        $configuredId = (int) config('ordering.default_restaurant_id');

        $configured = $configuredId
            ? Restaurant::where('id', $configuredId)->where('is_active', true)->first()
            : null;

        return $configured ?? Restaurant::where('is_active', true)->orderBy('id')->first();
    }

    /**
     * Obezbeđuje da sesija ima lokal. Postojeći izbor se zadržava ako lokal i dalje postoji.
     * Vraća ID lokala ili null ako nijedan aktivan lokal ne postoji.
     */
    public function ensureSelected(): ?int
    {
        $currentId = session('restaurant_id');

        if ($currentId && Restaurant::whereKey($currentId)->exists()) {
            return (int) $currentId;
        }

        $restaurant = $this->defaultRestaurant();

        if (! $restaurant) {
            session()->forget('restaurant_id');

            return null;
        }

        session(['restaurant_id' => $restaurant->id]);

        return (int) $restaurant->id;
    }
}
