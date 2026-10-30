<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One Bluetooth network per trip or stay, keyed so strangers nearby can't read or inject.
        Schema::create('safety_networks', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('kind', 8); // trip, stay
            $table->string('subject_id', 26);
            $table->string('organiser_id', 26)->nullable();
            $table->text('key'); // encrypted, 32 random bytes base64
            $table->timestamp('ends_at');
            $table->timestamp('ended_notified_at')->nullable();
            $table->timestamps();
            $table->unique(['kind', 'subject_id']);
            $table->index('ends_at');
        });

        Schema::create('safety_members', function (Blueprint $table) {
            $table->id();
            $table->string('network_id', 26);
            $table->string('user_id', 26);
            $table->unsignedTinyInteger('member_index');
            $table->timestamp('scanned_at')->nullable();
            $table->timestamp('last_nudged_at')->nullable();
            $table->unique(['network_id', 'user_id']);
            $table->unique(['network_id', 'member_index']);
            $table->index('user_id');
        });

        Schema::create('safety_settings', function (Blueprint $table) {
            $table->string('user_id', 26)->primary();
            $table->boolean('sharing')->default(true);
            $table->boolean('message_contact')->default(true);
            $table->boolean('families_can_call')->nullable();
            $table->string('contact_locale', 2)->default('ar');
            $table->timestamps();
        });

        // The newest status per member, whoever carried it to the server.
        Schema::create('safety_statuses', function (Blueprint $table) {
            $table->string('network_id', 26);
            $table->unsignedTinyInteger('member_index');
            $table->timestamp('status_at');
            $table->unsignedTinyInteger('battery')->nullable();
            $table->boolean('charging')->default(false);
            $table->boolean('has_data')->default(false);
            $table->boolean('sharing_off')->default(false);
            $table->decimal('lat', 8, 5)->nullable();
            $table->decimal('lng', 8, 5)->nullable();
            $table->unsignedSmallInteger('accuracy_m')->nullable();
            $table->timestamp('position_at')->nullable();
            $table->string('via_user_id', 26);
            $table->timestamp('received_at');
            $table->primary(['network_id', 'member_index']);
        });

        // A WhatsApp number we may message (or not), whoever's contact it is.
        Schema::create('safety_recipients', function (Blueprint $table) {
            $table->string('phone', 16)->primary();
            $table->string('state', 10); // pending, confirmed, declined, stopped
            $table->string('locale', 2)->nullable(); // the contact's own choice, over the camper's
            $table->timestamp('paused_until')->nullable();
            $table->timestamp('last_inbound_at')->nullable();
            $table->timestamps();
        });

        Schema::create('safety_links', function (Blueprint $table) {
            $table->id();
            $table->string('user_id', 26);
            $table->string('phone', 16);
            $table->string('name');
            $table->string('kind', 16); // emergency, trip_contact
            $table->string('subject_id', 26)->default(''); // trip id for a trip contact
            $table->string('locale', 2)->default('ar');
            $table->timestamps();
            $table->unique(['user_id', 'kind', 'subject_id']);
            $table->index('phone');
        });

        Schema::create('safety_messages', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('phone', 16);
            $table->string('direction', 3); // out, in
            $table->string('template', 32)->nullable();
            $table->string('locale', 2)->nullable();
            $table->text('body');
            $table->string('network_id', 26)->nullable();
            $table->string('member_user_id', 26)->nullable();
            $table->timestamp('created_at');
            $table->index(['phone', 'created_at']);
            $table->index('created_at');
        });

        Schema::create('safety_asks', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('phone', 16);
            $table->string('network_id', 26);
            $table->string('member_user_id', 26);
            $table->timestamp('asked_at');
            $table->timestamp('answered_at')->nullable();
            $table->index(['network_id', 'answered_at']);
        });
    }

    public function down(): void
    {
        foreach (['safety_asks', 'safety_messages', 'safety_links', 'safety_recipients', 'safety_statuses', 'safety_settings', 'safety_members', 'safety_networks'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
