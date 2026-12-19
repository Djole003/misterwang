<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Čuva cenu stavke u trenutku poručivanja, da se istorijske porudžbine
     * ne menjaju kada se kasnije promene cene proizvoda, dodataka ili popust.
     * Kolone su nullable jer stare porudžbine nemaju sačuvanu cenu stavke.
     */
    public function up(): void
    {
        Schema::table('order_product', function (Blueprint $table) {
            $table->decimal('unit_price', 10, 2)->nullable();
            $table->decimal('line_total', 10, 2)->nullable();
            $table->json('price_breakdown')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('order_product', function (Blueprint $table) {
            $table->dropColumn(['unit_price', 'line_total', 'price_breakdown']);
        });
    }
};
