<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // A route recorded by the organiser on a real walk, for every date of a series. One live per
    // series; a newer one retires it (replaced). A community host's waits for the admin (pending).
    public function up(): void
    {
        Schema::create('trip_routes', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('series_id')->index();
            $table->ulid('organiser_id');
            $table->string('status', 10);
            $table->json('points');
            $table->json('meeting_points');
            $table->unsignedInteger('length_m');
            $table->unsignedInteger('climb_m');
            $table->timestamp('recorded_at', 3);
            $table->string('corridor_hash', 64)->nullable();
            $table->ulid('corridor_for')->nullable();
            $table->string('reviewed_by', 26)->nullable();
            $table->string('reject_reason', 200)->nullable();
            $table->timestamps(3);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trip_routes');
    }
};
