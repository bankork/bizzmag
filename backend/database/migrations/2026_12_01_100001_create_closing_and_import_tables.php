<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 6: cashier closings (SRS §4.16, §7.6.6) and data imports (§4.21).
 *
 * A closing is one person's end of day. Its expected figures are worked out
 * live from payments, reversals and refunds until it is submitted; then they
 * are frozen as lines (one set per submission, never changed). Returns and
 * reopenings are kept as closing events.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cashier_closings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->date('business_day');
            $table->string('status', 12);
            $table->unsignedBigInteger('opening_float_kobo')->nullable();
            $table->unsignedBigInteger('declared_cash_kobo')->nullable();
            $table->bigInteger('declared_pos_kobo')->nullable();
            $table->boolean('transfers_confirmed')->default(false);
            $table->string('note', 1000)->nullable();
            $table->unsignedInteger('submission_no')->default(0);
            $table->foreignId('submitted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();

            $table->unique(['business_id', 'user_id', 'business_day']);
            $table->index(['business_id', 'business_day', 'status']);
            $table->index(['business_id', 'status']);
        });

        Schema::create('cashier_closing_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cashier_closing_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('submission_no');
            $table->string('method', 10);
            $table->bigInteger('expected_kobo');
            $table->bigInteger('declared_kobo');
            $table->bigInteger('discrepancy_kobo');
            $table->timestamp('created_at');

            $table->unique(['cashier_closing_id', 'submission_no', 'method'], 'closing_lines_submission_method_unique');
        });

        Schema::create('closing_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->restrictOnDelete();
            $table->foreignId('cashier_closing_id')->constrained()->restrictOnDelete();
            $table->string('kind', 12);
            $table->string('reason', 500)->nullable();
            $table->boolean('sod_exempt')->default(false);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at');

            $table->index(['cashier_closing_id', 'id']);
        });

        Schema::create('import_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->restrictOnDelete();
            $table->string('type', 12);
            $table->string('original_name', 200);
            $table->string('stored_path', 300)->nullable();
            $table->string('status', 12);
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('valid_rows')->default(0);
            $table->unsignedInteger('invalid_rows')->default(0);
            $table->unsignedInteger('duplicate_rows')->default(0);
            $table->unsignedInteger('created_count')->default(0);
            $table->unsignedInteger('skipped_count')->default(0);
            $table->boolean('create_duplicates')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('finished_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'id']);
        });

        Schema::create('import_row_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_batch_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('row_no');
            $table->string('outcome', 12);
            $table->json('errors')->nullable();
            $table->json('values');
            $table->string('duplicate_of', 200)->nullable();
            $table->unsignedBigInteger('created_id')->nullable();

            $table->unique(['import_batch_id', 'row_no']);
            $table->index(['import_batch_id', 'outcome']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_row_results');
        Schema::dropIfExists('import_batches');
        Schema::dropIfExists('closing_events');
        Schema::dropIfExists('cashier_closing_lines');
        Schema::dropIfExists('cashier_closings');
    }
};
