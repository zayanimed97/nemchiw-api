<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A centre takes asks through the app until `until` (a Tunis date, inclusive).
        Schema::create('centre_subscriptions', function (Blueprint $table) {
            $table->string('centre_id', 64)->primary();
            $table->date('until')->nullable();
            $table->date('reminded_7_for')->nullable(); // the `until` each reminder was sent for
            $table->date('reminded_1_for')->nullable();
            $table->date('lapsed_for')->nullable(); // the end the feed was told about
            $table->timestamps(3);
        });

        // What a manager can pay ahead, edited in the admin (placeholder prices at launch).
        Schema::create('subscription_options', function (Blueprint $table) {
            $table->unsignedSmallInteger('months')->primary();
            $table->unsignedInteger('price_millimes');
        });
        DB::table('subscription_options')->insert([
            ['months' => 1, 'price_millimes' => 60000],
            ['months' => 3, 'price_millimes' => 170000],
            ['months' => 12, 'price_millimes' => 600000],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_options');
        Schema::dropIfExists('centre_subscriptions');
    }
};
