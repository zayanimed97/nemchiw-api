<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Outings (S.4, review fixes): the roster is the leader's to sign. The outing keeps the leader's
 * pass key (the id is bound to it), each checked join keeps the joiner's pass key (their own
 * "left" and care notes are signed with it), and a departure is remembered so an old join never
 * brings someone back.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('outings', function (Blueprint $table) {
            $table->string('leader_key', 64)->nullable(); // base64 of 32 bytes
        });
        Schema::table('outing_joins', function (Blueprint $table) {
            $table->string('public_key', 64)->nullable(); // base64 of the joiner's pass key
            $table->unsignedInteger('joined_at')->nullable(); // epoch s of the join request
        });
        Schema::create('outing_departures', function (Blueprint $table) {
            $table->string('network_id', 26);
            $table->string('user_id', 26);
            $table->unsignedInteger('at'); // epoch s of the newest "left" or "removed"
            $table->primary(['network_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outing_departures');
        Schema::table('outing_joins', fn (Blueprint $table) => $table->dropColumn(['public_key', 'joined_at']));
        Schema::table('outings', fn (Blueprint $table) => $table->dropColumn('leader_key'));
    }
};
