<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('facilities', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('osm_ref', 32)->nullable()->unique(); // node/123, way/45; null when the team added it
            $table->string('name_ar')->nullable();
            $table->string('name_fr')->nullable();
            $table->string('name_en')->nullable();
            $table->string('kind', 20); // emergency_24h, hospital, health_centre, clinic, civil_protection
            $table->decimal('latitude', 9, 6);
            $table->decimal('longitude', 9, 6);
            $table->string('phone', 32)->nullable();
            $table->string('governorate', 32)->nullable();
            $table->string('source', 10); // osm, team, ministry
            $table->string('status', 10)->default('live'); // live, hidden
            $table->timestamp('checked_at')->nullable();
            $table->string('checked_by', 26)->nullable(); // the admin's id
            $table->timestamp('created_at', 3)->nullable();
            $table->timestamp('updated_at', 3)->nullable()->index();
            $table->timestamp('deleted_at', 3)->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('facilities');
    }
};
