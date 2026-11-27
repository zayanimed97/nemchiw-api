<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Complaints round 4: how the group gets there, the organiser's vehicle, and the seats requests hold in it.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trips', function (Blueprint $table) {
            $table->string('transport')->default('on_site')->after('meetup_at');
            $table->string('drivers_meetup_url', 500)->nullable()->after('transport');
            $table->timestamp('drivers_meetup_at', 3)->nullable()->after('drivers_meetup_url');
        });
        // A list so several vehicles is a screens-only change later; one for now.
        Schema::create('trip_vehicles', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('trip_id')->constrained('trips')->cascadeOnDelete();
            $table->unsignedTinyInteger('position');
            $table->string('type');
            $table->unsignedSmallInteger('seats');
            $table->timestamps();
            $table->unique(['trip_id', 'position']);
        });
        Schema::table('trip_requests', function (Blueprint $table) {
            // How many of the request's people ride in the vehicle; held from accept until the request ends.
            $table->unsignedSmallInteger('vehicle_seats')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('trip_requests', fn (Blueprint $table) => $table->dropColumn('vehicle_seats'));
        Schema::dropIfExists('trip_vehicles');
        Schema::table('trips', fn (Blueprint $table) => $table->dropColumn(['transport', 'drivers_meetup_url', 'drivers_meetup_at']));
    }
};
