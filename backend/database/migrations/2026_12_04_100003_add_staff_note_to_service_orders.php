<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A short note for staff, given when the visit is opened ("wants light
 * tension at the edges"). Preferences only, shown on the visit.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_orders', function (Blueprint $table) {
            $table->string('staff_note', 300)->nullable()->after('guest_phone_e164');
        });
    }

    public function down(): void
    {
        Schema::table('service_orders', fn (Blueprint $table) => $table->dropColumn('staff_note'));
    }
};
