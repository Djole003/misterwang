<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Redosled jelovnika na /pocetna: Akcije, (Najprodavanija jela), Jela sa mesom, Jela bez mesa,
 * Predjela, Salate, pa ostale kategorije u dosadašnjem redosledu.
 *
 * Postojeća kategorija "Predjela i salate" postaje "Predjela", a salate (proizvodi čiji naziv
 * počinje sa "Salata") prelaze u novu kategoriju "Salate". Proizvodi, cene, dostupnost po lokalima
 * i stare porudžbine se ne menjaju (porudžbine pamte proizvod, ne kategoriju).
 * Na praznoj bazi (pre seed-a) migracija ne radi ništa.
 */
return new class extends Migration
{
    /**
     * Novi redosled po slug-u.
     *
     * @var array<string, int>
     */
    private const ORDER = [
        'akcije' => 10,
        'jela-sa-mesom' => 20,
        'jela-bez-mesa' => 30,
        'predjela' => 40,
        'salate' => 50,
        'morski-plodovi' => 60,
        'supe' => 70,
        'pirinac-i-nudle' => 80,
        'dezerti' => 90,
        'pice' => 100,
    ];

    /**
     * Redosled pre ove migracije (za down).
     *
     * @var array<string, int>
     */
    private const PREVIOUS_ORDER = [
        'akcije' => 10,
        'predjela-i-salate' => 20,
        'jela-sa-mesom' => 30,
        'jela-bez-mesa' => 40,
        'morski-plodovi' => 50,
        'supe' => 60,
        'pirinac-i-nudle' => 70,
        'dezerti' => 80,
        'pice' => 90,
    ];

    public function up(): void
    {
        $combined = DB::table('categories')->where('slug', 'predjela-i-salate')->first();

        if ($combined) {
            $saladsId = DB::table('categories')->where('slug', 'salate')->value('id')
                ?? DB::table('categories')->insertGetId([
                    'name' => 'Salate',
                    'slug' => 'salate',
                    'image' => $combined->image,
                    'is_active' => $combined->is_active,
                    'sort_order' => self::ORDER['salate'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

            DB::table('products')
                ->where('category_id', $combined->id)
                ->where('name', 'like', 'Salata%')
                ->update(['category_id' => $saladsId, 'updated_at' => now()]);

            // Dodaci kategorije (ako postoje) važe i za salate
            foreach (DB::table('category_add_on')->where('category_id', $combined->id)->pluck('add_on_id') as $addOnId) {
                $exists = DB::table('category_add_on')->where('category_id', $saladsId)->where('add_on_id', $addOnId)->exists();

                if (! $exists) {
                    DB::table('category_add_on')->insert([
                        'category_id' => $saladsId,
                        'add_on_id' => $addOnId,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }

            DB::table('categories')->where('id', $combined->id)->update([
                'name' => 'Predjela',
                'slug' => 'predjela',
                'updated_at' => now(),
            ]);
        }

        foreach (self::ORDER as $slug => $sortOrder) {
            DB::table('categories')->where('slug', $slug)->update(['sort_order' => $sortOrder]);
        }
    }

    public function down(): void
    {
        $appetizers = DB::table('categories')->where('slug', 'predjela')->first();
        $salads = DB::table('categories')->where('slug', 'salate')->first();

        if ($appetizers && $salads) {
            DB::table('products')->where('category_id', $salads->id)->update(['category_id' => $appetizers->id]);
            DB::table('category_add_on')->where('category_id', $salads->id)->delete();
            DB::table('categories')->where('id', $salads->id)->delete();
            DB::table('categories')->where('id', $appetizers->id)->update(['name' => 'Predjela i salate', 'slug' => 'predjela-i-salate']);
        }

        foreach (self::PREVIOUS_ORDER as $slug => $sortOrder) {
            DB::table('categories')->where('slug', $slug)->update(['sort_order' => $sortOrder]);
        }
    }
};
