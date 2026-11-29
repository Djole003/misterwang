<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Obavezan izbor ljutine (Blago / Srednje / Jako ljuto) za sečuan jela.
 * Uključuje se za postojeće proizvode čiji naziv sadrži "sečuan" (npr. "Meso u sečuan sosu").
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->boolean('has_spice_level')->default(false)->after('has_rice_option');
        });

        $sichuanIds = DB::table('products')->get(['id', 'name'])
            ->filter(fn ($product) => str_contains(strtr(mb_strtolower((string) $product->name), ['č' => 'c', 'ć' => 'c']), 'secuan'))
            ->pluck('id');

        if ($sichuanIds->isNotEmpty()) {
            DB::table('products')->whereIn('id', $sichuanIds)->update(['has_spice_level' => true]);
        }
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('has_spice_level');
        });
    }
};
