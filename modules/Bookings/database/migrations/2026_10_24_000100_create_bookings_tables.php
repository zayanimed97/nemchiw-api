<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A stay asked of a centre. It belongs to the centre, not to whoever runs it: the code
        // secret, the chat and the fee follow the centre's owner at the time.
        Schema::create('bookings', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('centre_id', 64);
            $table->foreignUlid('leader_id')->constrained('users')->cascadeOnDelete();
            $table->ulid('party_id')->nullable()->index();
            $table->date('check_in');
            $table->unsignedTinyInteger('nights');
            $table->unsignedTinyInteger('people');
            $table->text('note')->nullable();
            $table->string('status', 12);
            $table->string('withdrawn_from', 12)->nullable();
            $table->boolean('after_changes')->default(false); // accepted with changes: a withdrawal doesn't count
            $table->unsignedInteger('total_tnd')->nullable(); // frozen at accept
            $table->text('code_secret')->nullable();
            $table->timestamp('accepted_at', 3)->nullable();
            $table->timestamp('joined_at', 3)->nullable();
            $table->timestamp('ended_at', 3)->nullable();
            $table->string('ended_by', 8)->nullable(); // camper | centre | admin | system
            $table->timestamp('reminded_at', 3)->nullable();
            $table->unsignedTinyInteger('scan_failures')->default(0);
            $table->timestamp('scan_window_started_at', 3)->nullable();
            $table->timestamp('scan_locked_until', 3)->nullable();
            $table->timestamps(3);
            $table->index(['centre_id', 'check_in', 'status']);
            $table->index(['leader_id', 'status']);
        });

        // One per option used; the copy keeps the name and price the centre accepted.
        Schema::create('booking_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('booking_id')->constrained('bookings')->cascadeOnDelete();
            $table->ulid('option_id');
            $table->json('name');
            $table->string('unit', 8);
            $table->unsignedTinyInteger('capacity')->nullable();
            $table->unsignedInteger('price_tnd');
            $table->unsignedSmallInteger('quantity'); // people (person) or units (unit)
            $table->unsignedSmallInteger('asked_quantity');
        });

        Schema::create('booking_extras', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('booking_id')->constrained('bookings')->cascadeOnDelete();
            $table->ulid('extra_id');
            $table->json('name');
            $table->string('per', 8);
            $table->unsignedInteger('price_tnd')->nullable(); // null = to order, priced at accept
            $table->unsignedSmallInteger('quantity');
            $table->unsignedSmallInteger('asked_quantity');
            $table->boolean('limited');
        });

        // The accounts on a booking: the leader, and party members when a party booked.
        Schema::create('booking_members', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('booking_id')->constrained('bookings')->cascadeOnDelete();
            $table->foreignUlid('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('scanned_at', 3)->nullable();
            $table->unique(['booking_id', 'user_id']);
        });
    }

    public function down(): void
    {
        foreach (['booking_members', 'booking_extras', 'booking_lines', 'bookings'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
