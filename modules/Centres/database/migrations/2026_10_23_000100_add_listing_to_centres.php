<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('centres', function (Blueprint $table) {
            $table->char('checkin_from', 5)->nullable();
            $table->char('checkout_by', 5)->nullable();
            $table->json('rules')->nullable(); // localized house rules
            $table->json('activities')->default('[]');
            $table->json('own_activities')->default('[]'); // up to 3 of the centre's own words
            $table->timestamp('bookings_off_at', 3)->nullable(); // taken off bookings by the team
        });

        // Who runs a centre. One owner per centre and one centre per person, checked under lock;
        // `role` leaves room for staff later.
        Schema::create('centre_members', function (Blueprint $table) {
            $table->id();
            $table->string('centre_id', 64)->index();
            $table->foreignUlid('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('role', 8);
            $table->timestamps(3);
        });

        // Where people sleep. Deleted options only leave new requests: bookings keep a copy.
        Schema::create('stay_options', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('centre_id', 64)->index();
            $table->json('name');
            $table->json('included');
            $table->string('unit', 8); // person | unit
            $table->unsignedTinyInteger('capacity')->nullable(); // unit only
            $table->unsignedInteger('price_tnd'); // per night, per person or per whole unit
            $table->unsignedInteger('default_allocation');
            $table->boolean('breakfast_included')->default(false);
            $table->unsignedSmallInteger('position')->default(0);
            $table->softDeletes(precision: 3);
            $table->timestamps(3);
        });

        // Extras: a null price is "to order", a null stock is unlimited.
        Schema::create('centre_extras', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('centre_id', 64)->index();
            $table->json('name');
            $table->unsignedInteger('price_tnd')->nullable();
            $table->string('per', 8); // stay | night
            $table->unsignedInteger('stock')->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->softDeletes(precision: 3);
            $table->timestamps(3);
        });

        // Exceptions to the default allocation. The newest one covering a night wins.
        Schema::create('allocation_rules', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('centre_id', 64)->index();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->json('weekdays')->nullable(); // ISO 1–7; null = every day
            $table->json('option_ids')->nullable(); // null = all options
            $table->unsignedInteger('places');
            $table->string('note', 120)->nullable();
            $table->timestamps(3);
        });
    }

    public function down(): void
    {
        foreach (['allocation_rules', 'centre_extras', 'stay_options', 'centre_members'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('centres', function (Blueprint $table) {
            $table->dropColumn(['checkin_from', 'checkout_by', 'rules', 'activities', 'own_activities', 'bookings_off_at']);
        });
    }
};
