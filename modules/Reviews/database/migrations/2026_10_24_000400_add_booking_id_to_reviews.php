<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A review is of a trip (organiser + place) or of a centre stay (place only).
        Schema::table('reviews', function (Blueprint $table) {
            $table->ulid('trip_id')->nullable()->change();
            $table->ulid('organiser_id')->nullable()->change();
            $table->ulid('booking_id')->nullable();
            $table->unique(['booking_id', 'user_id']);
        });

        // The morning-after push for stays, once per person per booking.
        Schema::create('stay_review_invites', function (Blueprint $table) {
            $table->ulid('booking_id');
            $table->ulid('user_id');
            $table->timestamp('sent_at', 3);
            $table->primary(['booking_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stay_review_invites');
        Schema::table('reviews', function (Blueprint $table) {
            $table->dropUnique(['booking_id', 'user_id']);
            $table->dropColumn('booking_id');
        });
    }
};
