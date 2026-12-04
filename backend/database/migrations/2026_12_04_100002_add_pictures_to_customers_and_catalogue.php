<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An optional photo of a customer, so the desk and staff can greet them by
 * sight, and an optional menu image for a service or product. Files are kept
 * privately; only their paths live here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->string('photo_path', 255)->nullable()->after('notes');
        });

        Schema::table('catalogue_items', function (Blueprint $table) {
            $table->string('image_path', 255)->nullable()->after('description');
        });
    }

    public function down(): void
    {
        Schema::table('customers', fn (Blueprint $table) => $table->dropColumn('photo_path'));
        Schema::table('catalogue_items', fn (Blueprint $table) => $table->dropColumn('image_path'));
    }
};
