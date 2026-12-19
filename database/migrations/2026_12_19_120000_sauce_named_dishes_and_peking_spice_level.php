<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Jela koja već u nazivu imaju sos ("Meso u kari sosu", "Meso u ostriga sosu", "... u peking sosu"...)
 * ne traže izbor sosa: products.has_sos se isključuje (sve ostalo ostaje isto, cene se ne menjaju).
 *
 * Peking jela dobijaju obavezan izbor ljutine sa opcijom "Neljuto" (nova kolona products.spice_allows_none).
 * Sečuan jela zadržavaju dosadašnju ljutinu (Blago / Srednje / Jako ljuto, bez "Neljuto").
 *
 * Stare porudžbine se ne diraju (opcije su u order_product.details).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->boolean('spice_allows_none')->default(false)->after('has_spice_level');
        });

        $products = DB::table('products')->get(['id', 'name'])
            ->map(fn ($product) => ['id' => $product->id, 'name' => $this->normalize((string) $product->name)]);

        // "sos", "sosu", "sosom" kao zasebna reč u nazivu
        $sauceNamedIds = $products->filter(fn ($product) => preg_match('/\bsos(u|om|a)?\b/u', $product['name']))->pluck('id');

        if ($sauceNamedIds->isNotEmpty()) {
            DB::table('products')->whereIn('id', $sauceNamedIds)->update(['has_sos' => false]);
        }

        $pekingIds = $products->filter(fn ($product) => str_contains($product['name'], 'peking'))->pluck('id');

        if ($pekingIds->isNotEmpty()) {
            DB::table('products')->whereIn('id', $pekingIds)->update(['has_spice_level' => true, 'spice_allows_none' => true]);
        }
    }

    public function down(): void
    {
        // Izbor sosa i ljutine se po potrebi ponovo uključuje u adminu (Proizvodi → Izmeni).
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('spice_allows_none');
        });
    }

    private function normalize(string $name): string
    {
        $name = strtr(mb_strtolower(trim($name)), ['š' => 's', 'č' => 'c', 'ć' => 'c', 'ž' => 'z', 'đ' => 'dj']);

        return (string) preg_replace('/\s+/u', ' ', $name);
    }
};
