<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The commission is gone: no fee lines, no invoices (never deployed, nothing to keep).
        Schema::dropIfExists('billing_payment_invoice');
        Schema::dropIfExists('billing_invoices');
        Schema::dropIfExists('billing_lines');

        Schema::table('billing_settings', fn (Blueprint $table) => $table->dropColumn('fee_bps'));

        // A payment now buys something chosen first: a pack of credits, or months of a centre's subscription.
        Schema::table('billing_payments', function (Blueprint $table) {
            $table->dropColumn('amount_millimes');
        });
        Schema::table('billing_payments', function (Blueprint $table) {
            $table->string('kind', 12)->default('credits'); // credits | subscription
            $table->ulid('pack_id')->nullable();
            $table->unsignedInteger('credits')->nullable();
            $table->unsignedSmallInteger('months')->nullable();
            $table->string('centre_id', 64)->nullable();
            $table->unsignedInteger('price_millimes')->default(0); // frozen when sent
            $table->string('reference', 20)->nullable()->index(); // the payer's own, the same on every transfer
        });

        Schema::table('credit_entries', function (Blueprint $table) {
            $table->timestamp('warned_at', 3)->nullable(); // the expiry push, once per lot
        });
    }

    public function down(): void
    {
        // Forward only: the commission tables are gone for good.
    }
};
