<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Beleži kada je kupcu poslat email o prihvatanju/odbijanju porudžbine,
     * da se isti email nikad ne pošalje dva puta. Postojeće porudžbine ostaju NULL.
     */
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->timestamp('accepted_email_sent_at')->nullable();
            $table->timestamp('rejected_email_sent_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['accepted_email_sent_at', 'rejected_email_sent_at']);
        });
    }
};
