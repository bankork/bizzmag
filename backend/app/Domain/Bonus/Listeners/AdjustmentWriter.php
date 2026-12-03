<?php

namespace App\Domain\Bonus\Listeners;

use App\Domain\Bonus\Actions\CalculateBonusPeriod;
use App\Domain\Bonus\Engine\BasisFigures;
use App\Domain\Bonus\Engine\BonusEngine;
use App\Domain\Bonus\Models\AdjustmentKind;
use App\Domain\Bonus\Models\BonusAdjustment;
use App\Domain\Bonus\Models\BonusCalculation;
use App\Domain\Bonus\Models\BonusCalculationInput;
use App\Domain\Bonus\Models\BonusRule;
use App\Domain\Bonus\Models\BonusRuleVersion;
use App\Domain\Bonus\Models\BonusStatus;
use App\Domain\Bonus\Support\BonusPeriod;
use App\Domain\Bonus\Support\EligiblePeople;
use App\Domain\Bonus\Support\RuleFigures;
use App\Domain\Business\Models\Business;
use App\Domain\Performance\Events\LedgerChanged;
use App\Domain\Shared\Audit\AuditEntry;
use App\Domain\Shared\Audit\AuditRecorder;
use App\Domain\Shared\Time\BusinessDay;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Turns changes to the staff credit of periods already calculated into
 * the right follow-up (FR-BON-020, SRS §6.9), inside the transaction that
 * changed the credit:
 *
 * - a bonus still Calculated for that period is marked "inputs changed",
 *   so it cannot be approved until the period is calculated again;
 * - for each person touched whose bonus for that period is Approved or
 *   Paid (or who had nothing in a period that is otherwise settled), the
 *   stored rule version is run again on the corrected credit with the
 *   saved collected ratios (FR-BON-021). The difference from what that
 *   period has already accounted for (its formula amount plus earlier
 *   corrections) is written as an adjustment for the next calculation.
 *
 * Bills dated in a period that cannot have been calculated yet (the
 * current week and month) are skipped without any locking, so billing at
 * the desk is not slowed. Otherwise the business's rules are locked in ID
 * order, the same lock a calculation takes, so a correction and a
 * calculation of the same period never interleave.
 */
final class AdjustmentWriter
{
    public function __construct(
        private readonly BonusEngine $engine,
        private readonly RuleFigures $figures,
        private readonly EligiblePeople $people,
        private readonly AuditRecorder $audit,
    ) {}

    public function handle(LedgerChanged $event): void
    {
        $day = DB::table('invoice_revisions')->where('invoice_id', $event->invoiceId)->where('revision_no', 1)->value('business_day');

        if ($day === null || $this->tooRecent($event->businessId, (string) $day)) {
            return;
        }

        $day = (string) $day;
        $rules = BonusRule::query()->withoutGlobalScopes()->where('business_id', $event->businessId)->orderBy('id')->lockForUpdate()->pluck('id');

        if ($rules->isEmpty()) {
            return;
        }

        $periods = BonusCalculation::query()->withoutGlobalScopes()->whereIn('bonus_rule_id', $rules)
            ->where('period_start', '<=', $day)->where('period_end', '>=', $day)
            ->lockForUpdate()->get()->groupBy(fn (BonusCalculation $line) => $line->bonus_rule_id.'|'.$line->period_start);

        foreach ($periods as $lines) {
            $this->flagCalculated($lines);
            $this->adjustSettled($event, $lines);
        }
    }

    /**
     * @param  Collection<int, BonusCalculation>  $lines
     */
    private function flagCalculated(Collection $lines): void
    {
        $lines->where('status', BonusStatus::Calculated)->whereNull('inputs_changed_at')
            ->each(fn (BonusCalculation $line) => $line->forceFill(['inputs_changed_at' => CarbonImmutable::now()])->save());
    }

    /**
     * @param  Collection<int, BonusCalculation>  $lines  Every line of one rule and period.
     */
    private function adjustSettled(LedgerChanged $event, Collection $lines): void
    {
        $settled = $lines->filter(fn (BonusCalculation $line) => $line->status->isSettled());

        if ($settled->isEmpty()) {
            return;
        }

        $first = $settled->first();
        $period = BonusPeriod::fromRange($first->period_start, $first->period_end);
        $ratios = $this->savedRatios($settled->pluck('id')->all());
        $versions = BonusRuleVersion::query()->withoutGlobalScopes()->whereIn('id', $settled->pluck('bonus_rule_version_id')->unique())->get()->keyBy('id');

        foreach ($event->employeeIds as $employeeId) {
            $own = $settled->firstWhere('employee_id', $employeeId);
            $deliberatelyVoided = $lines->contains(fn (BonusCalculation $line) => $line->employee_id === $employeeId
                && $line->status === BonusStatus::Voided && $line->void_reason !== CalculateBonusPeriod::RECALCULATED);

            if ($own === null && ($deliberatelyVoided || $lines->contains(fn (BonusCalculation $line) => $line->employee_id === $employeeId && $line->status === BonusStatus::Calculated))) {
                continue;
            }

            $version = $versions[$own->bonus_rule_version_id ?? $first->bonus_rule_version_id];
            $definition = $version->toDefinition();
            $inScope = $this->people->filter($event->businessId, $definition, [$employeeId]) !== [];
            $figures = $inScope
                ? ($this->figures->for($event->businessId, $definition, $period, [$employeeId], $ratios)[$employeeId]['figures'] ?? new BasisFigures(0, 0, 0))
                : new BasisFigures(0, 0, 0);
            $now = $this->engine->calculate($definition, $figures)->formulaKobo;

            $accounted = ($own->formula_kobo ?? 0) + (int) BonusAdjustment::query()->withoutGlobalScopes()
                ->where('bonus_rule_id', $first->bonus_rule_id)->where('employee_id', $employeeId)
                ->where('origin_period_start', $period->start)->where('kind', AdjustmentKind::Correction)->sum('amount_kobo');
            $difference = $now - $accounted;

            if ($difference === 0) {
                continue;
            }

            $adjustment = BonusAdjustment::query()->create([
                'business_id' => $event->businessId,
                'bonus_rule_id' => $first->bonus_rule_id,
                'employee_id' => $employeeId,
                'kind' => AdjustmentKind::Correction,
                'origin_period_start' => $period->start,
                'origin_period_end' => $period->end,
                'origin_calculation_id' => $own?->id,
                'amount_kobo' => $difference,
                'reason' => 'Work in '.$period->label().' changed after its bonus was approved.',
            ]);

            $this->audit->record(new AuditEntry('bonus.adjustment_created', 'bonus_adjustment', $adjustment->id,
                after: [
                    'person' => DB::table('employee_profiles')->where('id', $employeeId)->value('display_name'),
                    'rule' => BonusRule::query()->withoutGlobalScopes()->whereKey($first->bonus_rule_id)->value('name'),
                    'period' => $period->label(),
                    'amount_kobo' => $difference,
                    'invoice_id' => $event->invoiceId,
                ],
                businessId: $event->businessId));
        }
    }

    /**
     * The share of each bill paid when the period was settled.
     *
     * @param  list<int>  $calculationIds
     * @return array<int, array{0: int, 1: int}>
     */
    private function savedRatios(array $calculationIds): array
    {
        $ratios = [];

        foreach (BonusCalculationInput::query()->whereIn('bonus_calculation_id', $calculationIds)->orderBy('id')->get() as $input) {
            $ratios[$input->invoice_id] ??= [$input->ratio_numerator, $input->ratio_denominator];
        }

        return $ratios;
    }

    /**
     * A bill dated in the current week and the current month cannot be in
     * a period that has been calculated: periods are calculated once over.
     */
    private function tooRecent(int $businessId, string $day): bool
    {
        $today = CarbonImmutable::parse((string) BusinessDay::today(Business::query()->findOrFail($businessId)->timezone));

        return $day >= $today->startOfWeek(CarbonImmutable::MONDAY)->toDateString() && $day >= $today->startOfMonth()->toDateString();
    }
}
