<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('friend_requests', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('from_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUlid('to_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->char('contact_hash', 64)->nullable(); // a placeholder: HMAC of the phone or email
            $table->string('contact_masked', 80)->nullable();
            $table->string('state', 10)->default('pending'); // pending, accepted, declined, cancelled
            $table->timestamp('created_at', 3)->nullable();
            $table->timestamp('answered_at', 3)->nullable();
            $table->index(['to_id', 'state']);
            $table->index(['from_id', 'state']);
            $table->index('contact_hash');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('friend_requests');
    }
};
