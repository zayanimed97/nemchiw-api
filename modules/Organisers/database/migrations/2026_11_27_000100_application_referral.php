<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Lean plan L.4: the organiser who sent this one (their NMW reference), paid 4 credits on the first pack.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organiser_applications', function (Blueprint $table) {
            $table->ulid('referred_by')->nullable();
            // Set once, under a lock, when the referrer's credits are claimed: never paid twice.
            $table->timestamp('referral_paid_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('organiser_applications', function (Blueprint $table) {
            $table->dropColumn(['referred_by', 'referral_paid_at']);
        });
    }
};
