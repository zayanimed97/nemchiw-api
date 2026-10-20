<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A person, trip, review, photo (reviewId:hash) or place (kind:id) someone reported.
        // Request disputes (who cancelled) stay in trip_reports.
        Schema::create('reports', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('reporter_id')->constrained('users')->cascadeOnDelete();
            $table->string('target_type', 8);
            $table->string('target_id', 100);
            $table->string('reason', 20);
            $table->string('note', 500)->nullable();
            $table->string('status', 8)->default('open');
            $table->string('outcome', 12)->nullable();
            $table->timestamp('resolved_at', 3)->nullable();
            $table->ulid('resolved_by')->nullable(); // admins.id
            $table->timestamps(3);
            $table->index(['target_type', 'target_id', 'status']);
            $table->index(['reporter_id', 'target_type', 'target_id']);
        });

        // A written warning from the team, shown on the person's Profile until acknowledged.
        Schema::create('notices', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('user_id')->constrained('users')->cascadeOnDelete();
            $table->text('body');
            $table->ulid('report_id')->nullable();
            $table->timestamp('acknowledged_at', 3)->nullable();
            $table->timestamp('created_at', 3)->nullable();
            $table->index(['user_id', 'acknowledged_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notices');
        Schema::dropIfExists('reports');
    }
};
