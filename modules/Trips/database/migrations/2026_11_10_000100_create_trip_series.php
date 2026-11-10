<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\Trips\Models\TripSeries;

return new class extends Migration
{
    // A trip prepared once and run on many dates. Each date stays a trips row; the series holds
    // what every date shares (and, in S.3, the recorded route). Existing trips get one each.
    public function up(): void
    {
        Schema::create('trip_series', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('organiser_id')->index();
            $table->string('kind', 20);
            $table->string('destination_kind', 10);
            $table->string('destination_id', 64);
            $table->json('destination');
            $table->string('title', 80);
            $table->text('description');
            $table->string('contact_name', 60)->nullable();
            $table->string('contact_phone', 16)->nullable();
            $table->string('contact_locale', 2)->nullable();
            $table->timestamps();
        });
        Schema::table('trips', function (Blueprint $table) {
            $table->ulid('series_id')->nullable()->index();
            $table->string('note', 200)->nullable();
        });
        TripSeries::backfill();
    }

    public function down(): void
    {
        Schema::table('trips', function (Blueprint $table) {
            $table->dropIndex(['series_id']);
            $table->dropColumn(['series_id', 'note']);
        });
        Schema::dropIfExists('trip_series');
    }
};
