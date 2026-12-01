<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Where the meeting points are (read from their links) and how far the camp is by road from each. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trips', function (Blueprint $table) {
            $table->decimal('meetup_lat', 9, 6)->nullable();
            $table->decimal('meetup_lng', 9, 6)->nullable();
            $table->decimal('drivers_meetup_lat', 9, 6)->nullable();
            $table->decimal('drivers_meetup_lng', 9, 6)->nullable();
            $table->unsignedSmallInteger('meetup_route_km')->nullable();
            $table->unsignedSmallInteger('meetup_route_min')->nullable();
            $table->unsignedSmallInteger('drivers_route_km')->nullable();
            $table->unsignedSmallInteger('drivers_route_min')->nullable();
            $table->boolean('route_estimated')->default(false);
            $table->timestamp('routed_at')->nullable();
            $table->unsignedTinyInteger('route_attempts')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('trips', function (Blueprint $table) {
            $table->dropColumn(['meetup_lat', 'meetup_lng', 'drivers_meetup_lat', 'drivers_meetup_lng', 'meetup_route_km',
                'meetup_route_min', 'drivers_route_km', 'drivers_route_min', 'route_estimated', 'routed_at', 'route_attempts']);
        });
    }
};
