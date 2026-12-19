<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Redosled i aktivnost kategorija prelaze iz config/ordering.php u bazu (uređuje ih editor).
     * Sve postojeće kategorije ostaju aktivne, a redosled se popunjava tačno kao do sada.
     */
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
        });

        // Dosadašnji redosled sa jelovnika (bio je u config/ordering.php → category_order)
        $previousOrder = [
            'akcije',
            'predjela-i-salate',
            'jela-sa-mesom',
            'jela-bez-mesa',
            'morski-plodovi',
            'supe',
            'pirinac-i-nudle',
            'dezerti',
            'pice',
        ];

        $position = 0;

        foreach ($previousOrder as $slug) {
            DB::table('categories')->where('slug', $slug)->update(['sort_order' => (++$position) * 10]);
        }

        // Kategorije koje nisu bile na listi idu na kraj, po ID-u (kao i ranije)
        foreach (DB::table('categories')->whereNotIn('slug', $previousOrder)->orderBy('id')->pluck('id') as $id) {
            DB::table('categories')->where('id', $id)->update(['sort_order' => (++$position) * 10]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->dropColumn(['is_active', 'sort_order']);
        });
    }
};
