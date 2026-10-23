<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A line is a scanned trip camper (trip + request) or a scanned centre stay (booking).
        // `organiser_id` is the account billed either way: an account is never both.
        Schema::table('billing_lines', function (Blueprint $table) {
            $table->ulid('trip_id')->nullable()->change();
            $table->ulid('request_id')->nullable()->change();
            $table->ulid('booking_id')->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('billing_lines', function (Blueprint $table) {
            $table->dropUnique(['booking_id']);
            $table->dropColumn('booking_id');
        });
    }
};
