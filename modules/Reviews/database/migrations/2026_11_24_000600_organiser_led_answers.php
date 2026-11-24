<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // "Was {name} there leading the trip?": private, for the team only, never in ratings or reviews.
        Schema::create('organiser_led_answers', function (Blueprint $table) {
            $table->id();
            $table->ulid('trip_id');
            $table->ulid('user_id');
            $table->ulid('organiser_id')->index();
            $table->boolean('led');
            $table->timestamps(3);
            $table->unique(['trip_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organiser_led_answers');
    }
};
