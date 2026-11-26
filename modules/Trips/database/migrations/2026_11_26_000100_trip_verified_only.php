<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Lean plan L.2: only trips that ask for it need campers whose photo passed the check. Women-only implies it.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trips', function (Blueprint $table) {
            $table->boolean('verified_only')->default(false)->after('women_only');
        });
        DB::table('trips')->where('women_only', true)->update(['verified_only' => true]);
    }

    public function down(): void
    {
        Schema::table('trips', function (Blueprint $table) {
            $table->dropColumn('verified_only');
        });
    }
};
