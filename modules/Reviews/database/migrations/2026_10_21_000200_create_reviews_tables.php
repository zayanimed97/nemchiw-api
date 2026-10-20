<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One per camper per trip. The public reads the live version; the camper sees the latest.
        Schema::create('reviews', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('trip_id');
            $table->foreignUlid('user_id')->constrained('users')->cascadeOnDelete();
            $table->ulid('organiser_id')->index();
            $table->string('place_kind', 8);
            $table->string('place_id', 64);
            $table->ulid('live_version_id')->nullable();
            $table->ulid('latest_version_id')->nullable();
            $table->timestamp('removed_at', 3)->nullable(); // after a report: locked for good
            $table->timestamp('hidden_at', 3)->nullable(); // the author is banned
            $table->timestamps(3);
            $table->unique(['trip_id', 'user_id']);
            $table->index(['place_kind', 'place_id']);
        });

        // Every save is a version: pending, then approved or rejected; an older pending one is superseded.
        Schema::create('review_versions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('review_id')->constrained('reviews')->cascadeOnDelete();
            $table->unsignedTinyInteger('organiser_stars')->nullable();
            $table->text('organiser_text')->nullable();
            $table->unsignedTinyInteger('place_stars')->nullable();
            $table->text('place_text')->nullable();
            $table->json('photos');
            $table->string('status', 12)->index();
            $table->string('reason', 500)->nullable();
            $table->timestamp('decided_at', 3)->nullable();
            $table->ulid('decided_by')->nullable();
            $table->timestamp('created_at', 3)->nullable();
        });

        // Who uploaded which photo: a review may only use its author's uploads.
        Schema::create('review_uploads', function (Blueprint $table) {
            $table->char('hash', 32);
            $table->foreignUlid('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('created_at', 3)->nullable();
            $table->primary(['hash', 'user_id']);
        });

        // The morning-after push, once per person per trip.
        Schema::create('review_invites', function (Blueprint $table) {
            $table->ulid('trip_id');
            $table->ulid('user_id');
            $table->timestamp('sent_at', 3);
            $table->primary(['trip_id', 'user_id']);
        });

        // Recounted from live versions on every decision. Subjects: organiser, spot, trail, centre.
        Schema::create('ratings', function (Blueprint $table) {
            $table->string('subject_type', 10);
            $table->string('subject_id', 64);
            $table->unsignedInteger('stars_sum')->default(0);
            $table->unsignedInteger('stars_count')->default(0);
            $table->unsignedInteger('reviews_listed')->default(0);
            $table->unsignedInteger('went')->default(0);
            $table->timestamp('updated_at', 3)->nullable();
            $table->primary(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ratings');
        Schema::dropIfExists('review_invites');
        Schema::dropIfExists('review_uploads');
        Schema::dropIfExists('review_versions');
        Schema::dropIfExists('reviews');
    }
};
