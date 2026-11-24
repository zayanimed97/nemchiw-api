<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A fingerprint of every document ever uploaded, kept after the file is deleted, so the team
        // sees when someone sends papers that match another person's (the trial is once per person).
        Schema::create('organiser_document_prints', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('user_id')->index();
            $table->ulid('application_id')->index();
            $table->ulid('document_id')->nullable();
            $table->string('type', 16);
            $table->char('sha256', 64)->index();
            $table->char('dhash', 16)->nullable();
            $table->timestamp('created_at', 3);
        });

        Schema::table('organisers', function (Blueprint $table) {
            $table->timestamp('trial_granted_at', 3)->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organiser_document_prints');
        Schema::table('organisers', fn (Blueprint $table) => $table->dropColumn('trial_granted_at'));
    }
};
