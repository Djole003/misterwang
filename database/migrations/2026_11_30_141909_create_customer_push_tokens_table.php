<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Uređaji kupaca za push obaveštenja o porudžbini (prihvaćena / odbijena).
 * Token se vezuje za porudžbinu (radi i za goste) i, ako je kupac prijavljen, za korisnika
 * (važi i za njegove buduće porudžbine). Nova tabela – postojeći podaci se ne menjaju.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_push_tokens', function (Blueprint $table) {
            $table->id();
            $table->string('token', 255);
            $table->unsignedBigInteger('order_id')->nullable()->index();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->timestamps();

            $table->unique(['token', 'order_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_push_tokens');
    }
};
