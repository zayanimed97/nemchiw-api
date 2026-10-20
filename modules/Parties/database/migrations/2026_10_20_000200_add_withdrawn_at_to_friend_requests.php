<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('friend_requests', function (Blueprint $table) {
            // The sender cancelled: hidden from both lists, but asking again within the 30 days brings
            // the same request back silently (a declined one stays declined, no second push).
            $table->timestamp('withdrawn_at', 3)->nullable()->after('answered_at');
        });
    }

    public function down(): void
    {
        Schema::table('friend_requests', function (Blueprint $table) {
            $table->dropColumn('withdrawn_at');
        });
    }
};
