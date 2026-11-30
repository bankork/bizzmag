<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Staff credit in money (DR-007, SRS §7.6.4). One row per contributor
     * per billed service line. Rows are never edited: when the work or the
     * bill changes, the line's rows are superseded and new ones written.
     * Reports read only rows that are not superseded.
     */
    public function up(): void
    {
        Schema::create('contribution_ledger', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->restrictOnDelete();
            $table->foreignId('invoice_revision_id')->constrained()->restrictOnDelete();
            $table->foreignId('invoice_line_id')->constrained()->restrictOnDelete();
            $table->foreignId('execution_id')->constrained()->restrictOnDelete();
            $table->foreignId('employee_id')->constrained('employee_profiles')->restrictOnDelete();
            $table->boolean('is_primary');
            $table->unsignedSmallInteger('share_bp');
            $table->unsignedBigInteger('allocated_kobo');
            $table->unsignedBigInteger('participated_kobo');
            $table->date('business_day');
            $table->timestamp('created_at');
            $table->timestamp('superseded_at')->nullable();
            $table->string('superseded_reason', 40)->nullable();

            $table->index(['employee_id', 'business_day', 'superseded_at']);
            $table->index(['invoice_line_id', 'superseded_at']);
            $table->index(['business_id', 'business_day']);
        });

        DB::statement('ALTER TABLE contribution_ledger ADD CONSTRAINT contribution_ledger_share CHECK (share_bp BETWEEN 1 AND 10000)');
    }

    public function down(): void
    {
        Schema::dropIfExists('contribution_ledger');
    }
};
