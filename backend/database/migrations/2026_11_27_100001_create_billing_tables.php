<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Discounts, over-limit approvals, invoices and the records the
     * reconciliation keeps (SRS §4.9 to §4.11, §6.4, §6.5, §6.7, §7.6.8).
     *
     * Invoice revisions, invoice lines, finalisation exceptions and R4
     * decisions are append-only (§7.7.5): the code has no path that updates
     * or deletes them. Money is unsigned kobo, rates are basis points.
     */
    public function up(): void
    {
        Schema::create('approval_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->restrictOnDelete();
            $table->foreignId('service_order_id')->constrained()->restrictOnDelete();
            $table->string('subject_type', 20);
            $table->unsignedBigInteger('subject_id');
            $table->string('status', 12);
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_reason', 500)->nullable();
            $table->timestamps();

            $table->index(['business_id', 'status', 'created_at']);
            $table->index(['subject_type', 'subject_id']);
        });

        Schema::create('discounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->restrictOnDelete();
            $table->foreignId('service_order_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_item_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('kind', 10);
            $table->unsignedBigInteger('value_kobo')->nullable();
            $table->unsignedSmallInteger('value_bp')->nullable();
            $table->string('reason', 500);
            $table->string('status', 12);
            $table->string('active_scope_key', 40)->nullable()
                ->storedAs("IF(status = 'active', CONCAT(service_order_id, ':', COALESCE(order_item_id, 0)), NULL)");
            $table->foreignId('applied_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('approval_request_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('removed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('removed_at')->nullable();
            $table->string('removed_reason', 500)->nullable();
            $table->timestamps();

            $table->unique('active_scope_key');
            $table->index(['service_order_id', 'status']);
        });

        DB::statement("ALTER TABLE discounts ADD CONSTRAINT discounts_value CHECK ((kind = 'fixed' AND value_kobo > 0 AND value_bp IS NULL) OR (kind = 'percent' AND value_bp BETWEEN 1 AND 10000 AND value_kobo IS NULL))");

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->restrictOnDelete();
            $table->foreignId('service_order_id')->unique()->constrained()->restrictOnDelete();
            $table->string('number', 40);
            $table->unsignedInteger('current_revision_no');
            $table->string('status', 12);
            $table->timestamps();

            $table->unique(['business_id', 'number']);
            $table->index(['business_id', 'created_at']);
        });

        Schema::create('invoice_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->restrictOnDelete();
            $table->foreignId('invoice_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('revision_no');
            $table->unsignedBigInteger('subtotal_kobo');
            $table->unsignedBigInteger('line_discount_kobo');
            $table->unsignedBigInteger('invoice_discount_kobo');
            $table->string('invoice_discount_kind', 10)->nullable();
            $table->unsignedBigInteger('invoice_discount_value')->nullable();
            $table->unsignedBigInteger('tax_kobo');
            $table->unsignedBigInteger('net_kobo');
            $table->unsignedBigInteger('total_kobo');
            $table->boolean('tax_enabled');
            $table->string('tax_name', 30);
            $table->unsignedSmallInteger('tax_rate_bp');
            $table->string('tax_mode', 10);
            $table->string('reason', 500)->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->date('business_day');
            $table->timestamp('created_at');

            $table->unique(['invoice_id', 'revision_no']);
            $table->index(['business_id', 'business_day']);
        });

        Schema::create('invoice_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_revision_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_item_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('type', 10);
            $table->string('description', 200);
            $table->unsignedInteger('quantity');
            $table->unsignedBigInteger('unit_price_kobo');
            $table->unsignedBigInteger('original_price_kobo')->nullable();
            $table->unsignedBigInteger('line_value_kobo');
            $table->unsignedBigInteger('line_discount_kobo');
            $table->unsignedBigInteger('invoice_discount_share_kobo');
            $table->unsignedBigInteger('net_kobo');
            $table->unsignedBigInteger('tax_kobo');
            $table->unsignedBigInteger('line_total_kobo');
            $table->boolean('taxable');
            $table->timestamp('created_at');

            $table->unique(['invoice_revision_id', 'order_item_id']);
            $table->index('order_item_id');
        });

        Schema::create('finalisation_exceptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->restrictOnDelete();
            $table->foreignId('service_order_id')->constrained()->restrictOnDelete();
            $table->foreignId('invoice_id')->constrained()->restrictOnDelete();
            $table->string('reason', 500);
            $table->json('discrepancies');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at');

            $table->unique(['service_order_id', 'created_at']);
            $table->index(['business_id', 'created_at']);
        });

        Schema::create('reconciliation_decisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_item_id')->constrained()->restrictOnDelete();
            $table->foreignId('execution_id')->constrained()->restrictOnDelete();
            $table->string('decision', 24);
            $table->string('reason', 500);
            $table->foreignId('decided_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at');

            $table->index(['order_item_id', 'execution_id']);
        });

        Schema::create('exception_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->restrictOnDelete();
            $table->string('subject_type', 24);
            $table->unsignedBigInteger('subject_id');
            $table->foreignId('reviewed_by')->constrained('users')->restrictOnDelete();
            $table->string('note', 500)->nullable();
            $table->timestamp('created_at');

            $table->unique(['business_id', 'subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exception_reviews');
        Schema::dropIfExists('reconciliation_decisions');
        Schema::dropIfExists('finalisation_exceptions');
        Schema::dropIfExists('invoice_lines');
        Schema::dropIfExists('invoice_revisions');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('discounts');
        Schema::dropIfExists('approval_requests');
    }
};
