<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trips', function (Blueprint $table) {
            $table->timestamp('first_accepted_at', 3)->nullable(); // set once, never cleared: dates lock, no "nobody accepted" refund
            $table->unsignedSmallInteger('credits_spent')->nullable(); // null: not on credits (community, or made before them)
            $table->text('cancel_reason')->nullable(); // the organiser's own words
            $table->string('cancelled_by', 12)->nullable(); // organiser | system | admin
        });

        // The forecast for the trip's days, saved when published, when the dates move, and at cancel.
        Schema::create('trip_weather_checks', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('trip_id')->index();
            $table->string('reason', 12); // create | date_change | cancel
            $table->json('days')->nullable(); // null: the forecast couldn't be fetched
            $table->timestamp('created_at', 3);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trip_weather_checks');
        Schema::table('trips', fn (Blueprint $table) => $table->dropColumn(['first_accepted_at', 'credits_spent', 'cancel_reason', 'cancelled_by']));
    }
};
