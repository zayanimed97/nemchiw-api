<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A camper's ask for more seats in the organiser's vehicle, waiting for the organiser's yes. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trip_requests', function (Blueprint $table) {
            $table->unsignedTinyInteger('pending_vehicle_seats')->nullable();
            $table->timestamp('pending_vehicle_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('trip_requests', function (Blueprint $table) {
            $table->dropColumn(['pending_vehicle_seats', 'pending_vehicle_at']);
        });
    }
};
