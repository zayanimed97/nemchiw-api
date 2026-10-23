<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A centre booking's conversation (camper ↔ the centre's manager). Trip columns hold the
        // centre's name and the check-in, so lists treat both alike.
        Schema::table('conversations', function (Blueprint $table) {
            $table->ulid('booking_id')->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            $table->dropUnique(['booking_id']);
            $table->dropColumn('booking_id');
        });
    }
};
