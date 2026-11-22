<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // An outing (S.4): friends going out with no organiser. Its id is its safety network's id.
        Schema::create('outings', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('kind', 4); // camp, hike
            $table->string('name', 60);
            $table->timestamp('starts_at');
            $table->decimal('place_lat', 9, 6)->nullable();
            $table->decimal('place_lng', 9, 6)->nullable();
            $table->string('created_by', 26);
            $table->unsignedInteger('end_changed_at')->nullable(); // epoch s of the newest kind-12 end/ended applied
            $table->timestamps();
        });

        // A join request the server checked: the member secret it opened, kept until the leader's
        // member event names an index (first one per person wins).
        Schema::create('outing_joins', function (Blueprint $table) {
            $table->id();
            $table->string('network_id', 26);
            $table->string('user_id', 26);
            $table->text('secret'); // encrypted, base64 of 32 bytes
            $table->timestamp('created_at')->nullable();
            $table->unique(['network_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outing_joins');
        Schema::dropIfExists('outings');
    }
};
