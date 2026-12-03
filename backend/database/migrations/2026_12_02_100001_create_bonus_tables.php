<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 7: bonus rules and calculations (SRS §4.18, §6.9, §7.6.7).
 *
 * A rule has immutable versions (DR-009). Each calculation of a rule for a
 * finished period is a run; a run has one line per person (a calculation),
 * the ledger rows and collected ratios it used (FR-BON-008, FR-BON-021),
 * and at most one payment. Differences found after a line was approved or
 * paid are adjustments, carried into a later calculation (FR-BON-020).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bonus_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->restrictOnDelete();
            $table->string('name', 80);
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('current_version_id')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['business_id', 'name']);
        });

        Schema::create('bonus_rule_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->restrictOnDelete();
            $table->foreignId('bonus_rule_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('version_no');
            $table->json('definition');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at');

            $table->unique(['bonus_rule_id', 'version_no']);
        });

        Schema::table('bonus_rules', function (Blueprint $table) {
            $table->foreign('current_version_id')->references('id')->on('bonus_rule_versions')->restrictOnDelete();
        });

        Schema::create('bonus_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->restrictOnDelete();
            $table->foreignId('bonus_rule_id')->constrained()->restrictOnDelete();
            $table->foreignId('bonus_rule_version_id')->constrained()->restrictOnDelete();
            $table->date('period_start');
            $table->date('period_end');
            $table->json('not_qualified');
            $table->foreignId('calculated_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('calculated_at');
            $table->timestamp('replaced_at')->nullable();

            $table->index(['bonus_rule_id', 'period_start']);
        });

        Schema::create('bonus_calculations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->restrictOnDelete();
            $table->foreignId('bonus_run_id')->constrained()->restrictOnDelete();
            $table->foreignId('bonus_rule_id')->constrained()->restrictOnDelete();
            $table->foreignId('bonus_rule_version_id')->constrained()->restrictOnDelete();
            $table->foreignId('employee_id')->constrained('employee_profiles')->restrictOnDelete();
            $table->date('period_start');
            $table->date('period_end');
            $table->unsignedBigInteger('basis_value');
            $table->unsignedBigInteger('formula_kobo');
            $table->bigInteger('adjustments_kobo');
            $table->unsignedBigInteger('payable_kobo');
            $table->bigInteger('carry_forward_kobo');
            $table->json('breakdown');
            $table->string('status', 12);
            $table->foreignId('calculated_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('calculated_at');
            $table->timestamp('inputs_changed_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->boolean('approval_sod_exempt')->default(false);
            $table->foreignId('voided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->string('void_reason', 500)->nullable();
            $table->foreignId('paid_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('paid_at')->nullable();
            // One live line per rule, person and period (FR-BON-018).
            $table->unsignedBigInteger('live_key')->nullable()
                ->storedAs("IF(status <> 'voided', employee_id, NULL)");
            $table->timestamps();

            $table->unique(['bonus_rule_id', 'period_start', 'live_key'], 'bonus_calculations_one_live');
            $table->index(['business_id', 'status']);
            $table->index(['employee_id', 'status']);
            $table->index(['business_id', 'period_start', 'period_end']);
        });

        Schema::create('bonus_calculation_inputs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bonus_calculation_id')->constrained()->restrictOnDelete();
            $table->foreignId('ledger_id')->constrained('contribution_ledger')->restrictOnDelete();
            $table->foreignId('invoice_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('allocated_kobo');
            $table->unsignedBigInteger('collected_kobo');
            $table->unsignedBigInteger('ratio_numerator');
            $table->unsignedBigInteger('ratio_denominator');

            $table->index('bonus_calculation_id');
            $table->index(['invoice_id', 'bonus_calculation_id']);
        });

        Schema::create('bonus_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->restrictOnDelete();
            $table->foreignId('bonus_rule_id')->constrained()->restrictOnDelete();
            $table->foreignId('employee_id')->constrained('employee_profiles')->restrictOnDelete();
            $table->string('kind', 16);
            $table->date('origin_period_start');
            $table->date('origin_period_end');
            $table->foreignId('origin_calculation_id')->nullable()->constrained('bonus_calculations')->restrictOnDelete();
            $table->bigInteger('amount_kobo');
            $table->string('reason', 500);
            $table->foreignId('linked_calculation_id')->nullable()->constrained('bonus_calculations')->restrictOnDelete();
            $table->foreignId('consumed_by_calculation_id')->nullable()->constrained('bonus_calculations')->restrictOnDelete();
            $table->timestamp('created_at');

            $table->index(['bonus_rule_id', 'employee_id', 'consumed_by_calculation_id'], 'bonus_adjustments_open');
            $table->index(['bonus_rule_id', 'employee_id', 'origin_period_start'], 'bonus_adjustments_origin');
        });

        Schema::create('bonus_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->restrictOnDelete();
            $table->foreignId('bonus_calculation_id')->unique()->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('amount_kobo');
            $table->date('paid_on');
            $table->string('method', 10);
            $table->string('reference', 100)->nullable();
            $table->foreignId('paid_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at');
        });

        DB::statement('ALTER TABLE bonus_adjustments ADD CONSTRAINT bonus_adjustments_not_zero CHECK (amount_kobo <> 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('bonus_payments');
        Schema::dropIfExists('bonus_adjustments');
        Schema::dropIfExists('bonus_calculation_inputs');
        Schema::dropIfExists('bonus_calculations');
        Schema::dropIfExists('bonus_runs');
        Schema::table('bonus_rules', fn (Blueprint $table) => $table->dropForeign(['current_version_id']));
        Schema::dropIfExists('bonus_rule_versions');
        Schema::dropIfExists('bonus_rules');
    }
};
