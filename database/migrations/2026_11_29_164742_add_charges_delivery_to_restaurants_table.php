<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Da li lokal naplaćuje cenu dostave iz zone – prelazi iz config/ordering.php
     * (delivery_charging_restaurant_ids = [1]) u bazu, da bi admin lokala mogao da ga menja.
     * Ponašanje ostaje isto: naplaćuje samo lokal sa ID 1 (Miljakovac).
     */
    public function up(): void
    {
        Schema::table('restaurants', function (Blueprint $table) {
            $table->boolean('charges_delivery')->default(false);
        });

        DB::table('restaurants')->where('id', 1)->update(['charges_delivery' => true]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('restaurants', function (Blueprint $table) {
            $table->dropColumn('charges_delivery');
        });
    }
};
