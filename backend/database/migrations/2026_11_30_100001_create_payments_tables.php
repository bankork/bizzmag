<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Payments, receipts, reversals, transfer checks and refunds (SRS §4.13
     * to §4.15, §6.6, §7.6.5), voids and amendments on invoices (§6.5).
     *
     * Payment history is never changed (DR-006, FR-PAY-011): a reversal, a
     * verification and a refund are rows of their own. Money is unsigned
     * kobo and every amount is above zero.
     */
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->restrictOnDelete();
            $table->foreignId('service_order_id')->constrained()->restrictOnDelete();
            $table->string('method', 10);
            $table->unsignedBigInteger('amount_kobo');
            $table->string('external_reference', 100)->nullable();
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('recorded_at');
            $table->date('business_day');
            $table->timestamp('created_at');

            $table->index(['service_order_id']);
            $table->index(['business_id', 'business_day', 'recorded_by']);
            $table->index(['business_id', 'method', 'recorded_at']);
        });

        DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_amount CHECK (amount_kobo > 0)');

        Schema::create('receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->restrictOnDelete();
            $table->foreignId('payment_id')->unique()->constrained()->restrictOnDelete();
            $table->string('number', 40);
            $table->string('order_reference', 40);
            $table->string('invoice_number', 50)->nullable();
            $table->unsignedInteger('invoice_revision_no')->nullable();
            $table->string('customer_name', 150);
            $table->boolean('part_payment');
            $table->unsignedBigInteger('total_kobo');
            $table->unsignedBigInteger('net_paid_kobo');
            $table->unsignedBigInteger('balance_kobo');
            $table->timestamp('created_at');

            $table->unique(['business_id', 'number']);
        });

        Schema::create('payment_reversals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->restrictOnDelete();
            $table->foreignId('payment_id')->unique()->constrained()->restrictOnDelete();
            $table->string('kind', 20);
            $table->string('reason', 500);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->date('business_day');
            $table->timestamp('created_at');

            $table->index(['business_id', 'business_day', 'created_by']);
        });

        Schema::create('transfer_verifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->restrictOnDelete();
            $table->foreignId('payment_id')->constrained()->restrictOnDelete();
            $table->string('status', 10);
            $table->string('reason', 500)->nullable();
            $table->foreignId('decided_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at');

            $table->index(['payment_id', 'id']);
        });

        Schema::create('refunds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->restrictOnDelete();
            $table->foreignId('service_order_id')->constrained()->restrictOnDelete();
            $table->foreignId('invoice_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('method', 10);
            $table->unsignedBigInteger('amount_kobo');
            $table->string('reason', 500);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->date('business_day');
            $table->timestamp('created_at');

            $table->index(['service_order_id']);
            $table->index(['business_id', 'business_day', 'created_by']);
        });

        DB::statement('ALTER TABLE refunds ADD CONSTRAINT refunds_amount CHECK (amount_kobo > 0)');

        // A voided invoice keeps its number; the visit can then be billed
        // again under a new one. "One invoice per visit" becomes "one live
        // invoice per visit", still enforced by the database.
        Schema::table('invoices', function (Blueprint $table) {
            $table->index('service_order_id', 'invoices_service_order_id_index');
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->dropUnique('invoices_service_order_id_unique');
            $table->unsignedBigInteger('live_order_id')->nullable()->storedAs("IF(status = 'voided', NULL, service_order_id)");
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('void_reason', 500)->nullable();

            $table->unique('live_order_id');
        });

        Schema::table('invoice_revisions', function (Blueprint $table) {
            $table->json('change_set')->nullable();
            $table->foreignId('refund_id')->nullable()->constrained()->restrictOnDelete();
        });

        Schema::create('shared_document_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->restrictOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->string('document_type', 10);
            $table->unsignedBigInteger('document_id');
            $table->timestamp('expires_at');
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('opened_count')->default(0);
            $table->timestamp('last_opened_at')->nullable();
            $table->timestamps();

            $table->index(['document_type', 'document_id']);
        });

        Schema::create('document_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->restrictOnDelete();
            $table->string('document_type', 10);
            $table->unsignedBigInteger('document_id');
            $table->unsignedBigInteger('service_order_id');
            $table->string('channel', 10);
            $table->string('recipient', 190);
            $table->string('status', 10);
            $table->string('error', 500)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['document_type', 'document_id']);
            $table->index('service_order_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_deliveries');
        Schema::dropIfExists('shared_document_links');

        Schema::table('invoice_revisions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('refund_id');
            $table->dropColumn('change_set');
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->dropUnique(['live_order_id']);
            $table->dropConstrainedForeignId('voided_by');
            $table->dropColumn(['live_order_id', 'voided_at', 'void_reason']);
            $table->unique('service_order_id');
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->dropIndex('invoices_service_order_id_index');
        });

        Schema::dropIfExists('refunds');
        Schema::dropIfExists('transfer_verifications');
        Schema::dropIfExists('payment_reversals');
        Schema::dropIfExists('receipts');
        Schema::dropIfExists('payments');
    }
};
