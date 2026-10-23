<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What a manager changed on their listing, for the team to read in the admin.
        Schema::create('centre_edits', function (Blueprint $table) {
            $table->id();
            $table->string('centre_id', 64)->index();
            $table->ulid('user_id');
            $table->string('field', 64);
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->timestamp('created_at', 3)->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('centre_edits');
    }
};
