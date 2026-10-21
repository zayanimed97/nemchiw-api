<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row (id 1), edited in the admin: the fee rate and where organisers pay.
        Schema::create('billing_settings', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->unsignedInteger('fee_bps')->default(1000); // 1000 = 10%
            $table->string('rib', 20)->nullable();
            $table->string('holder_name', 120)->nullable();
            $table->timestamps(3);
        });

        // One per scanned person, written at the scan with the price and rate of that moment.
        Schema::create('billing_lines', function (Blueprint $table) {
            $table->id();
            $table->ulid('organiser_id');
            $table->ulid('trip_id');
            $table->ulid('request_id');
            $table->ulid('user_id');
            $table->unsignedInteger('price_tnd');
            $table->unsignedInteger('fee_bps');
            $table->unsignedInteger('fee_millimes');
            $table->char('month', 7); // Tunis calendar month of the scan
            $table->timestamp('scanned_at', 3);
            $table->ulid('invoice_id')->nullable()->index();
            $table->timestamp('voided_at', 3)->nullable();
            $table->string('void_reason')->nullable();
            $table->unique(['request_id', 'user_id']);
            $table->index(['organiser_id', 'month']);
        });

        Schema::create('billing_invoices', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('organiser_id');
            $table->char('month', 7);
            $table->unsignedInteger('campers');
            $table->unsignedInteger('total_millimes');
            $table->string('status', 8); // open | paid
            $table->string('reference', 20)->unique();
            $table->timestamp('due_at', 3);
            $table->timestamp('reminded_at', 3)->nullable();
            $table->timestamp('paid_at', 3)->nullable();
            $table->string('paid_by', 8)->nullable(); // payment | admin
            $table->timestamps(3);
            $table->unique(['organiser_id', 'month']);
        });

        Schema::create('billing_payments', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('organiser_id')->index();
            $table->unsignedInteger('amount_millimes');
            $table->char('receipt_hash', 32);
            $table->string('status', 9); // pending | accepted | rejected | replaced
            $table->text('reason')->nullable();
            $table->timestamp('decided_at', 3)->nullable();
            $table->string('decided_by')->nullable();
            $table->timestamps(3);
        });

        // The invoices a payment covers, frozen when it was sent.
        Schema::create('billing_payment_invoice', function (Blueprint $table) {
            $table->ulid('payment_id');
            $table->ulid('invoice_id')->index();
            $table->primary(['payment_id', 'invoice_id']);
        });
    }

    public function down(): void
    {
        foreach (['billing_payment_invoice', 'billing_payments', 'billing_invoices', 'billing_lines', 'billing_settings'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
