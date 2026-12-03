<?php

namespace App\Domain\Bonus\Actions;

use App\Domain\Bonus\Engine\BasisFigures;
use App\Domain\Bonus\Engine\BonusEngine;
use App\Domain\Bonus\Exceptions\PeriodNotEnded;
use App\Domain\Bonus\Exceptions\RuleInactive;
use App\Domain\Bonus\Models\BonusAdjustment;
use App\Domain\Bonus\Models\BonusCalculation;
use App\Domain\Bonus\Models\BonusCalculationInput;
use App\Domain\Bonus\Models\BonusRule;
use App\Domain\Bonus\Models\BonusRun;
use App\Domain\Bonus\Models\BonusStatus;
use App\Domain\Bonus\Support\BonusPeriod;
use App\Domain\Bonus\Support\EligiblePeople;
use App\Domain\Bonus\Support\RuleFigures;
use App\Domain\Business\Models\Business;
use App\Domain\Shared\Audit\AuditEntry;
use App\Domain\Shared\Audit\AuditRecorder;
use App\Domain\Shared\Time\BusinessDay;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Calculates a rule's current version for one finished period (FR-BON-008,
 * 009, 018, 019; SRS §6.9, §7.6.7), under the rule's lock:
 *
 * 1. Lines of the period still Calculated are voided ("Recalculated") and
 *    the adjustments they carried are released.
 * 2. People whose bonus for the period is already Approved or Paid are left
 *    alone: changes to them become adjustments (BR-024).
 * 3. Everyone else with credited work in the rule's categories who passes
 *    its people filters, or with adjustments waiting for this rule, is
 *    worked out by the engine. A line is written, with every ledger row it
 *    used and the share of each bill paid at this moment, when it pays
 *    something or carries adjustments; otherwise the person is listed as
 *    not qualified, with the reason.
 */
final class CalculateBonusPeriod
{
    public const RECALCULATED = 'Recalculated';

    public function __construct(
        private readonly BonusEngine $engine,
        private readonly RuleFigures $figures,
        private readonly EligiblePeople $people,
        private readonly AuditRecorder $audit,
    ) {}

    public function __invoke(User $actor, int $ruleId, string $periodStart): BonusRun
    {
        return DB::transaction(function () use ($actor, $ruleId, $periodStart): BonusRun {
            $rule = BonusRule::query()->with('currentVersion')->lockForUpdate()->findOrFail($ruleId);

            if (! $rule->is_active || $rule->currentVersion === null) {
                throw new RuleInactive;
            }

            $version = $rule->currentVersion;
            $definition = $version->toDefinition();
            $period = BonusPeriod::starting($definition->period, $periodStart);
            $timezone = Business::query()->findOrFail($rule->business_id)->timezone;

            if (! $period->hasEndedBefore((string) BusinessDay::today($timezone))) {
                throw new PeriodNotEnded;
            }

            $now = CarbonImmutable::now();
            $settled = $this->clearPeriod($actor, $rule, $period, $now);

            $run = BonusRun::query()->create([
                'business_id' => $rule->business_id,
                'bonus_rule_id' => $rule->id,
                'bonus_rule_version_id' => $version->id,
                'period_start' => $period->start,
                'period_end' => $period->end,
                'not_qualified' => [],
                'calculated_by' => $actor->id,
                'calculated_at' => $now,
            ]);

            $work = $this->figures->for($rule->business_id, $definition, $period);
            $eligible = $this->people->filter($rule->business_id, $definition, array_keys($work));
            $waiting = BonusAdjustment::query()->open()->where('bonus_rule_id', $rule->id)
                ->where('origin_period_start', '<', $period->start)->orderBy('id')->get()->groupBy('employee_id');
            $everyone = array_values(array_diff(array_unique([...$eligible, ...$waiting->keys()->map(fn ($id) => (int) $id)->all()]), $settled));
            sort($everyone);

            $names = DB::table('employee_profiles')->whereIn('id', $everyone)->pluck('display_name', 'id');
            $notQualified = [];
            $lines = 0;
            $payable = 0;

            foreach ($everyone as $employeeId) {
                $inScope = in_array($employeeId, $eligible, true);
                $figures = $inScope ? $work[$employeeId]['figures'] : new BasisFigures(0, 0, 0);
                $adjustments = $waiting->get($employeeId, collect());
                $result = $this->engine->calculate($definition, $figures, (int) $adjustments->sum('amount_kobo'));

                if ($adjustments->isEmpty() && $result->formulaKobo === 0) {
                    $notQualified[] = [
                        'employee_id' => $employeeId,
                        'name' => (string) ($names[$employeeId] ?? ''),
                        'basis' => $result->basis,
                        'unmet_minimums' => $result->unmetMinimums,
                    ];

                    continue;
                }

                $calculation = BonusCalculation::query()->create([
                    'business_id' => $rule->business_id,
                    'bonus_run_id' => $run->id,
                    'bonus_rule_id' => $rule->id,
                    'bonus_rule_version_id' => $version->id,
                    'employee_id' => $employeeId,
                    'period_start' => $period->start,
                    'period_end' => $period->end,
                    'basis_value' => $result->basis,
                    'formula_kobo' => $result->formulaKobo,
                    'adjustments_kobo' => $result->adjustmentsKobo,
                    'payable_kobo' => $result->payableKobo,
                    'carry_forward_kobo' => $result->carryForwardKobo,
                    'breakdown' => [
                        ...$result->toArray(),
                        'figures' => ['allocated_kobo' => $figures->allocatedKobo, 'collected_kobo' => $figures->collectedKobo, 'services' => $figures->services],
                        'in_scope' => $inScope,
                    ],
                    'status' => BonusStatus::Calculated,
                    'calculated_by' => $actor->id,
                    'calculated_at' => $now,
                ]);

                foreach ($inScope ? $work[$employeeId]['inputs'] : [] as $input) {
                    BonusCalculationInput::query()->create(['bonus_calculation_id' => $calculation->id, ...$input]);
                }

                $adjustments->each(fn (BonusAdjustment $adjustment) => $adjustment->forceFill(['linked_calculation_id' => $calculation->id])->save());
                $lines++;
                $payable += $result->payableKobo;
            }

            $run->forceFill(['not_qualified' => $notQualified])->save();

            $this->audit->record(new AuditEntry('bonus.calculated', 'bonus_run', $run->id,
                after: ['rule' => $rule->name, 'version_no' => $version->version_no, 'period' => $period->label(), 'period_start' => $period->start,
                    'lines' => $lines, 'payable_kobo' => $payable, 'not_qualified' => count($notQualified)],
                actorId: $actor->id, businessId: $rule->business_id));

            return $run;
        }, 3);
    }

    /**
     * Void the period's Calculated lines and mark earlier runs replaced.
     *
     * @return list<int> People already Approved or Paid for the period.
     */
    private function clearPeriod(User $actor, BonusRule $rule, BonusPeriod $period, CarbonImmutable $now): array
    {
        $live = BonusCalculation::query()->where('bonus_rule_id', $rule->id)->where('period_start', $period->start)
            ->where('status', '!=', BonusStatus::Voided)->lockForUpdate()->get();

        foreach ($live->where('status', BonusStatus::Calculated) as $calculation) {
            BonusAdjustment::query()->where('linked_calculation_id', $calculation->id)->get()
                ->each(fn (BonusAdjustment $adjustment) => $adjustment->forceFill(['linked_calculation_id' => null])->save());
            $calculation->forceFill(['status' => BonusStatus::Voided, 'voided_by' => $actor->id, 'voided_at' => $now, 'void_reason' => self::RECALCULATED])->save();
        }

        BonusRun::query()->where('bonus_rule_id', $rule->id)->where('period_start', $period->start)->whereNull('replaced_at')->update(['replaced_at' => $now]);

        return $live->filter(fn (BonusCalculation $calculation) => $calculation->status->isSettled())
            ->pluck('employee_id')->map(fn ($id) => (int) $id)->values()->all();
    }
}
