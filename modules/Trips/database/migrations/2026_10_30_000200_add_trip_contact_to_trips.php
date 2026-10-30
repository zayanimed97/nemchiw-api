<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Someone at base the organiser names: they get the group's hourly safety summary on WhatsApp.
    public function up(): void
    {
        Schema::table('trips', function (Blueprint $table) {
            $table->string('contact_name', 60)->nullable();
            $table->string('contact_phone', 16)->nullable();
            $table->string('contact_locale', 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('trips', function (Blueprint $table) {
            $table->dropColumn(['contact_name', 'contact_phone', 'contact_locale']);
        });
    }
};
