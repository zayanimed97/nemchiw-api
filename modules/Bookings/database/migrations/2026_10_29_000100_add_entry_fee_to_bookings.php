<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The centre's entry fee when asked, frozen like the lines' prices.
        Schema::table('bookings', function (Blueprint $table) {
            $table->unsignedInteger('entry_fee_tnd')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn('entry_fee_tnd');
        });
    }
};
