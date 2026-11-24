<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        // What organisers can buy, edited in the admin. A purchase freezes its pack when sent.
        Schema::create('credit_packs', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->unsignedInteger('credits');
            $table->unsignedInteger('price_millimes');
            $table->unsignedSmallInteger('position')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps(3);
        });

        // Append-only. Credit-bearing rows (trial, purchase, grant, positive adjust, a refund to an
        // expired lot) are lots: `remaining` is what's left of them. Other rows leave it null.
        Schema::create('credit_entries', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('organiser_id')->index();
            $table->string('kind', 16); // trial, purchase, grant, spend, refund, adjust, expire
            $table->integer('delta');
            $table->unsignedInteger('remaining')->nullable();
            $table->timestamp('expires_at', 3)->nullable();
            $table->ulid('trip_id')->nullable()->index();
            $table->string('refund_reason', 16)->nullable(); // none_accepted, weather, system, date_change
            $table->ulid('payment_id')->nullable();
            $table->text('note')->nullable();
            $table->string('admin_id', 64)->nullable();
            $table->timestamp('created_at', 3);
        });

        // Which lots a spend took from, so a refund goes back where it came from.
        Schema::create('credit_takes', function (Blueprint $table) {
            $table->id();
            $table->ulid('spend_entry_id')->index();
            $table->ulid('lot_entry_id');
            $table->unsignedInteger('credits');
            $table->unsignedInteger('returned')->default(0);
        });

        $now = now()->format('Y-m-d H:i:s.v');
        foreach ([[2, 50000], [8, 180000], [20, 400000]] as $i => [$credits, $price]) {
            DB::table('credit_packs')->insert([
                'id' => strtolower((string) Str::ulid()), 'credits' => $credits, 'price_millimes' => $price,
                'position' => $i, 'active' => true, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_takes');
        Schema::dropIfExists('credit_entries');
        Schema::dropIfExists('credit_packs');
    }
};
