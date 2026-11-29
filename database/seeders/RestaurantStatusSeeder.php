<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class RestaurantStatusSeeder extends Seeder
{
    /**
     * Jedan red po lokalu (ručni status iz admin panela). Svi lokali počinju kao otvoreni –
     * da li primaju porudžbine i dalje određuje radno vreme.
     */
    public function run(): void
    {
        DB::table('restaurant_status')->truncate();

        $now = now();

        DB::table('restaurant_status')->insert(
            DB::table('restaurants')->pluck('id')->map(fn ($restaurantId) => [
                'restaurant_id' => $restaurantId,
                'is_open' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ])->all()
        );
    }
}
