<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Each member signs their own alarm events with a secret only their phone and the server hold.
        Schema::table('safety_members', function (Blueprint $table) {
            $table->text('secret')->nullable();
        });

        // Alarm events as phones made them (raised, confirmed, request, take, untake, solved).
        Schema::create('safety_events', function (Blueprint $table) {
            $table->string('id', 16)->primary();
            $table->string('network_id', 26);
            $table->unsignedTinyInteger('kind');
            $table->unsignedTinyInteger('author_index');
            $table->unsignedTinyInteger('target_index');
            $table->string('ref', 16);
            $table->timestamp('at');
            $table->text('text')->nullable();
            $table->binary('bytes');
            $table->string('uploaded_by', 26);
            $table->timestamp('received_at');
            $table->index(['network_id', 'at']);
        });

        // What was sent about an alarm, so WhatsApp goes out once.
        Schema::create('safety_alarm_notices', function (Blueprint $table) {
            $table->id();
            $table->string('alarm_id', 16);
            $table->string('kind', 10);
            $table->timestamp('sent_at');
            $table->unique(['alarm_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('safety_alarm_notices');
        Schema::dropIfExists('safety_events');
        Schema::table('safety_members', fn (Blueprint $table) => $table->dropColumn('secret'));
    }
};
