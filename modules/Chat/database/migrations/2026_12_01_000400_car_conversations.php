<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** One group chat per car: the driver (camper_id) and the riders' leaders write, their parties read. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            $table->ulid('car_id')->nullable()->unique();
        });
        Schema::table('conversation_readers', function (Blueprint $table) {
            $table->boolean('can_write')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('conversation_readers', function (Blueprint $table) {
            $table->dropColumn('can_write');
        });
        Schema::table('conversations', function (Blueprint $table) {
            $table->dropUnique(['car_id']);
            $table->dropColumn('car_id');
        });
    }
};
