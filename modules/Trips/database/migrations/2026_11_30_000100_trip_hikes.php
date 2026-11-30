<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Trips\Models\TripHike;

// Complaints round 4, item 2: hikes inside any trip (one a day), each with its own route; activities on trips.
return new class extends Migration
{
    public function up(): void
    {
        // What every date of a series shares about a hike, and the owner of its recorded route.
        Schema::create('series_hikes', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('series_id')->index();
            $table->unsignedTinyInteger('day');
            $table->char('starts_time', 5);
            $table->char('ends_time', 5);
            $table->string('difficulty', 8)->nullable();
            $table->unsignedInteger('distance_m')->nullable();
            $table->unsignedInteger('climb_m')->nullable();
            $table->timestamps(3);
            $table->unique(['series_id', 'day']);
        });
        // The hike on one date: real times, which the organiser may move for the weather.
        Schema::create('trip_hikes', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('trip_id')->constrained('trips')->cascadeOnDelete();
            $table->ulid('series_hike_id')->index();
            $table->unsignedTinyInteger('day');
            $table->timestamp('starts_at', 3);
            $table->timestamp('ends_at', 3);
            $table->boolean('times_edited')->default(false);
            $table->string('difficulty', 8)->nullable();
            $table->unsignedInteger('distance_m')->nullable();
            $table->unsignedInteger('climb_m')->nullable();
            $table->timestamp('woken_at', 3)->nullable();
            $table->timestamps(3);
            $table->unique(['trip_id', 'day']);
        });
        // Nullable (MySQL has no JSON defaults); the models default to [] and older rows are set here.
        Schema::table('trips', fn (Blueprint $table) => $table->json('activities')->nullable());
        Schema::table('trip_series', fn (Blueprint $table) => $table->json('activities')->nullable());
        DB::table('trips')->update(['activities' => '[]']);
        DB::table('trip_series')->update(['activities' => '[]']);
        // Routes belong to a hike now; series_id stays for the history of older rows.
        Schema::table('trip_routes', fn (Blueprint $table) => $table->ulid('series_hike_id')->nullable()->index());

        TripHike::backfill();
    }

    public function down(): void
    {
        Schema::table('trip_routes', function (Blueprint $table) {
            $table->dropIndex(['series_hike_id']);
            $table->dropColumn('series_hike_id');
        });
        Schema::table('trip_series', fn (Blueprint $table) => $table->dropColumn('activities'));
        Schema::table('trips', fn (Blueprint $table) => $table->dropColumn('activities'));
        Schema::dropIfExists('trip_hikes');
        Schema::dropIfExists('series_hikes');
    }
};
