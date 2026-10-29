<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What every person pays to get in, per night, before where they sleep. 0 = none.
        Schema::table('centres', function (Blueprint $table) {
            $table->unsignedInteger('entry_fee_tnd')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('centres', function (Blueprint $table) {
            $table->dropColumn('entry_fee_tnd');
        });
    }
};
