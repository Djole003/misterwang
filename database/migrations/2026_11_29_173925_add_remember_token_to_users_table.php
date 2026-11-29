<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kolona za "Remember me" prijavu (bez nje Laravel ne može da sačuva token → greška 500).
 * Dodaje se samo ako ne postoji, pa je bezbedna i za bazu koja kolonu već ima. Postojeći podaci se ne menjaju.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'remember_token')) {
            Schema::table('users', function (Blueprint $table) {
                $table->rememberToken();
            });
        }
    }

    /**
     * Namerno ne briše kolonu: na bazi gde je postojala pre ove migracije, down() ne sme da je ukloni.
     */
    public function down(): void
    {
        //
    }
};
