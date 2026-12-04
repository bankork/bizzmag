<?php

namespace App\Http\Presenters;

use App\Domain\Bonus\Actions\CalculateBonusPeriod;
use App\Domain\Bonus\Models\BonusAdjustment;
use App\Domain\Bonus\Models\BonusCalculation;
use App\Domain\Bonus\Models\BonusRule;
use App\Domain\Bonus\Models\BonusRuleVersion;
use App\Domain\Bonus\Models\BonusRun;
use App\Domain\Bonus\Models\BonusStatus;
use App\Domain\Bonus\Support\BonusPeriod;
use App\Domain\Shared\Time\BusinessDay;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * API views of bonus rules, calculation runs, bonuses and adjustments
 * (SRS §4.18). A bonus shows the figures, who did what, and in full the
 * bills it used with the share of each that was paid (FR-BON-008, 021).
 */
final class BonusPresenter
{
    /**
     * @return array<string, mixed>
     */
    public function rule(BonusRule $rule, bool $withVersions = false): array
    {
        $rule->loadMissing('currentVersion');

        return [
            'id' => $rule->id,
            'name' => $rule->name,
            'is_active' => $rule->is_active,
            'version_no' => $rule->currentVersion?->version_no,
            'definition' => $rule->currentVersion?->definition,
            'updated_at' => $rule->updated_at->toIso8601String(),
        ] + ($withVersions ? [
            'versions' => $rule->versions()->with('creator')->get()->map(fn (BonusRuleVersion $version) => [
                'version_no' => $version->version_no,
                'definition' => $version->definition,
                'created_by' => $version->creator->name,
                'created_at' => $version->created_at->toIso8601String(),
            ])->values()->all(),
            'last_finished' => [
                'weekly' => $this->lastFinished('weekly', $rule->business_id),
                'monthly' => $this->lastFinished('monthly', $rule->business_id),
            ],
        ] : []);
    }

    /**
     * A calculation run with every live bonus of its rule and period.
     *
     * @return array<string, mixed>
     */
    public function run(BonusRun $run): array
    {
        $run->loadMissing(['rule', 'version', 'calculator']);
        $lines = BonusCalculation::query()->with(['employee', 'rule', 'version', 'approver', 'voider', 'payment.payer'])
            ->where('bonus_rule_id', $run->bonus_rule_id)->where('period_start', $run->period_start)->orderBy('id')->get();
        $live = $lines->where('status', '!=', BonusStatus::Voided);

        return [
            'id' => $run->id,
            'rule' => ['id' => $run->rule->id, 'name' => $run->rule->name, 'is_active' => $run->rule->is_active],
            'version_no' => $run->version->version_no,
            'definition' => $run->version->definition,
            'period' => $this->period($run->period_start, $run->period_end),
            'calculated_by' => $run->calculator->name,
            'calculated_by_id' => $run->calculated_by,
            'calculated_at' => $run->calculated_at->toIso8601String(),
            'replaced' => $run->replaced_at !== null,
            'lines' => $live->map(fn (BonusCalculation $line) => $this->calculation($line))->values()->all(),
            'voided' => $lines->where('status', BonusStatus::Voided)->where('void_reason', '!=', CalculateBonusPeriod::RECALCULATED)
                ->map(fn (BonusCalculation $line) => $this->calculation($line))->values()->all(),
            'not_qualified' => $run->not_qualified,
            'totals' => [
                'payable_kobo' => (int) $live->sum('payable_kobo'),
                'calculated' => $live->where('status', BonusStatus::Calculated)->count(),
                'approved' => $live->where('status', BonusStatus::Approved)->count(),
                'paid' => $live->where('status', BonusStatus::Paid)->count(),
                'inputs_changed' => $live->whereNotNull('inputs_changed_at')->where('status', BonusStatus::Calculated)->count(),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function runBrief(BonusRun $run): array
    {
        $run->loadMissing(['rule', 'calculator']);
        $live = BonusCalculation::query()->where('bonus_rule_id', $run->bonus_rule_id)->where('period_start', $run->period_start)
            ->where('status', '!=', BonusStatus::Voided)->get(['status', 'payable_kobo', 'inputs_changed_at']);

        return [
            'id' => $run->id,
            'rule' => ['id' => $run->rule->id, 'name' => $run->rule->name],
            'period' => $this->period($run->period_start, $run->period_end),
            'calculated_by' => $run->calculator->name,
            'calculated_at' => $run->calculated_at->toIso8601String(),
            'lines' => $live->count(),
            'payable_kobo' => (int) $live->sum('payable_kobo'),
            'calculated' => $live->where('status', BonusStatus::Calculated)->count(),
            'approved' => $live->where('status', BonusStatus::Approved)->count(),
            'paid' => $live->where('status', BonusStatus::Paid)->count(),
            'inputs_changed' => $live->whereNotNull('inputs_changed_at')->where('status', BonusStatus::Calculated)->count(),
            'not_qualified' => count($run->not_qualified),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function calculation(BonusCalculation $line, bool $full = false): array
    {
        $line->loadMissing(['employee', 'rule', 'version', 'approver', 'voider', 'payment.payer']);
        $payment = $line->payment;

        $view = [
            'id' => $line->id,
            'run_id' => $line->bonus_run_id,
            'rule' => ['id' => $line->rule->id, 'name' => $line->rule->name],
            'version_no' => $line->version->version_no,
            'basis' => $line->version->definition['basis'] ?? null,
            'employee' => ['id' => $line->employee->id, 'name' => $line->employee->display_name],
            'period' => $this->period($line->period_start, $line->period_end),
            'basis_value' => $line->basis_value,
            'formula_kobo' => $line->formula_kobo,
            'adjustments_kobo' => $line->adjustments_kobo,
            'payable_kobo' => $line->payable_kobo,
            'carry_forward_kobo' => $line->carry_forward_kobo,
            'status' => $line->status->value,
            'status_label' => $line->status->label(),
            'inputs_changed' => $line->inputs_changed_at !== null && $line->status === BonusStatus::Calculated,
            'calculated_by_id' => $line->calculated_by,
            'calculated_at' => $line->calculated_at->toIso8601String(),
            'approved_by' => $line->approver?->name,
            'approved_at' => $line->approved_at?->toIso8601String(),
            'approval_sod_exempt' => $line->approval_sod_exempt,
            'voided_by' => $line->voider?->name,
            'voided_at' => $line->voided_at?->toIso8601String(),
            'void_reason' => $line->void_reason,
            'paid_at' => $line->paid_at?->toIso8601String(),
            'payment' => $payment === null ? null : [
                'amount_kobo' => $payment->amount_kobo,
                'paid_on' => $payment->paid_on,
                'method' => $payment->method->value,
                'method_label' => $payment->method->label(),
                'reference' => $payment->reference,
                'paid_by' => $payment->payer->name,
            ],
        ];

        if (! $full) {
            return $view;
        }

        return $view + [
            'definition' => $line->version->definition,
            'breakdown' => $line->breakdown,
            'adjustments' => $line->linkedAdjustments()->get()->map(fn (BonusAdjustment $adjustment) => $this->adjustment($adjustment))->values()->all(),
            'inputs_summary' => $this->inputsSummary($line),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function adjustment(BonusAdjustment $adjustment): array
    {
        $adjustment->loadMissing(['employee', 'rule', 'linkedCalculation', 'consumedBy']);
        $state = $adjustment->consumed_by_calculation_id !== null ? 'used' : ($adjustment->linked_calculation_id !== null ? 'included' : 'waiting');
        $target = $adjustment->consumedBy ?? $adjustment->linkedCalculation;

        return [
            'id' => $adjustment->id,
            'employee' => ['id' => $adjustment->employee->id, 'name' => $adjustment->employee->display_name],
            'rule' => ['id' => $adjustment->rule->id, 'name' => $adjustment->rule->name, 'is_active' => $adjustment->rule->is_active],
            'kind' => $adjustment->kind->value,
            'origin_period' => $this->period($adjustment->origin_period_start, $adjustment->origin_period_end),
            'origin_calculation_id' => $adjustment->origin_calculation_id,
            'amount_kobo' => $adjustment->amount_kobo,
            'reason' => $adjustment->reason,
            'state' => $state,
            'used_in' => $target === null ? null : [
                'calculation_id' => $target->id,
                'run_id' => $target->bonus_run_id,
                'period' => $this->period($target->period_start, $target->period_end),
                'status' => $target->status->value,
            ],
            'created_at' => $adjustment->created_at->toIso8601String(),
        ];
    }

    /**
     * @return array{start: string, end: string, label: string}
     */
    public function period(string $start, string $end): array
    {
        return ['start' => $start, 'end' => $end, 'label' => BonusPeriod::labelFor($start, $end)];
    }

    /**
     * How many bills a bonus used and what they came to, with the services
     * behind them grouped (biggest first), so the person approving can see
     * what the bonus rests on without paging through every bill. The bills
     * themselves come a page at a time from inputsPage.
     *
     * @return array{count: int, allocated_kobo: int, collected_kobo: int, by_service: list<array{service: string, bills: int, allocated_kobo: int}>}
     */
    private function inputsSummary(BonusCalculation $line): array
    {
        $row = DB::table('bonus_calculation_inputs')->where('bonus_calculation_id', $line->id)
            ->selectRaw('COUNT(*) AS rows_count, COALESCE(SUM(allocated_kobo), 0) AS allocated, COALESCE(SUM(collected_kobo), 0) AS collected')->first();

        $services = DB::table('bonus_calculation_inputs as input')
            ->join('contribution_ledger as ledger', 'ledger.id', '=', 'input.ledger_id')
            ->join('invoice_lines as invoice_line', 'invoice_line.id', '=', 'ledger.invoice_line_id')
            ->where('input.bonus_calculation_id', $line->id)
            ->groupBy('invoice_line.description')
            ->selectRaw('invoice_line.description AS service, COUNT(*) AS bills, COALESCE(SUM(input.allocated_kobo), 0) AS allocated')
            ->orderByDesc('allocated')->orderBy('service')
            ->limit(12)
            ->get()
            ->map(fn (object $service) => ['service' => (string) $service->service, 'bills' => (int) $service->bills, 'allocated_kobo' => (int) $service->allocated])
            ->values()->all();

        return ['count' => (int) ($row->rows_count ?? 0), 'allocated_kobo' => (int) ($row->allocated ?? 0), 'collected_kobo' => (int) ($row->collected ?? 0), 'by_service' => $services];
    }

    /**
     * One page of the bills a bonus used, one row per bill, with its paid share.
     *
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function inputsPage(BonusCalculation $line, int $page, int $perPage): LengthAwarePaginator
    {
        $rows = DB::table('bonus_calculation_inputs as input')
            ->join('contribution_ledger as ledger', 'ledger.id', '=', 'input.ledger_id')
            ->join('invoice_lines as invoice_line', 'invoice_line.id', '=', 'ledger.invoice_line_id')
            ->join('invoices', 'invoices.id', '=', 'input.invoice_id')
            ->join('service_orders as visit', 'visit.id', '=', 'invoices.service_order_id')
            ->where('input.bonus_calculation_id', $line->id)
            ->orderBy('input.id')
            ->select(['input.allocated_kobo', 'input.collected_kobo', 'input.ratio_numerator', 'input.ratio_denominator',
                'invoices.number', 'invoices.service_order_id', 'visit.reference', 'invoice_line.description', 'ledger.share_bp', 'ledger.participated_kobo'])
            ->paginate($perPage, page: $page);

        $rows->through(fn (object $row): array => [
            'invoice_number' => (string) $row->number,
            'order_id' => (int) $row->service_order_id,
            'visit_reference' => (string) $row->reference,
            'service' => (string) $row->description,
            'share_bp' => (int) $row->share_bp,
            'line_net_kobo' => (int) $row->participated_kobo,
            'allocated_kobo' => (int) $row->allocated_kobo,
            'collected_kobo' => (int) $row->collected_kobo,
            'paid_kobo' => (int) $row->ratio_numerator,
            'total_kobo' => (int) $row->ratio_denominator,
        ]);

        /** @var LengthAwarePaginator<int, array<string, mixed>> $rows */
        return $rows;
    }

    /**
     * @return array{start: string, end: string, label: string}
     */
    private function lastFinished(string $kind, int $businessId): array
    {
        $timezone = (string) DB::table('businesses')->where('id', $businessId)->value('timezone');
        $period = BonusPeriod::lastFinished($kind, (string) BusinessDay::today($timezone));

        return $this->period($period->start, $period->end);
    }
}
