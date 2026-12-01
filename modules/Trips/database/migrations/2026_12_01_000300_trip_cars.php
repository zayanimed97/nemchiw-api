<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Campers who drive offer seats (cars); others ask for some (rides). No money in the app. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trip_cars', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('trip_id')->constrained('trips')->cascadeOnDelete();
            $table->foreignUlid('driver_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUlid('request_id')->constrained('trip_requests')->cascadeOnDelete();
            $table->unsignedTinyInteger('seats');
            $table->string('leaving_from', 60)->nullable();
            $table->timestamp('leaves_at')->nullable();
            $table->timestamp('removed_at')->nullable();
            $table->timestamps();
            $table->index(['trip_id', 'removed_at']);
        });
        Schema::create('trip_rides', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('car_id')->constrained('trip_cars')->cascadeOnDelete();
            $table->foreignUlid('request_id')->constrained('trip_requests')->cascadeOnDelete();
            $table->unsignedTinyInteger('seats');
            $table->string('status', 16);
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->index(['request_id', 'status']);
            $table->index(['car_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trip_rides');
        Schema::dropIfExists('trip_cars');
    }
};
