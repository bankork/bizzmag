<?php

namespace App\Domain\Bonus\Actions;

use App\Domain\Bonus\Exceptions\BonusInputsChanged;
use App\Domain\Bonus\Models\AdjustmentKind;
use App\Domain\Bonus\Models\BonusAdjustment;
use App\Domain\Bonus\Models\BonusCalculation;
use App\Domain\Bonus\Models\BonusStatus;
use App\Domain\Bonus\Support\BonusPeriod;
use App\Domain\Identity\Support\SegregationOfDuties;
use App\Domain\Shared\Audit\AuditEntry;
use App\Domain\Shared\Audit\AuditRecorder;
use App\Domain\Shared\Exceptions\InvalidTransition;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Approving and voiding bonuses (FR-BON-010, 011, 014, 017; SRS §6.9).
 *
 * - Approve: Calculated → Approved. Refused when the period's work changed
 *   after the calculation (recalculate first), and for the person who ran
 *   the calculation (BR-040; the owner is exempt and flagged). A line that
 *   pays ₦0 because adjustments outweigh the bonus is closed at once: it
 *   becomes Paid with no payout, its adjustments are used up, and the
 *   negative remainder carries forward (S2-D05).
 * - Void (reason): Calculated or Approved → Voided; the adjustments it
 *   carried are released for the next calculation.
 */
final class DecideBonus
{
    public function __construct(
        private readonly SegregationOfDuties $duties,
        private readonly AuditRecorder $audit,
    ) {}

    public function approve(User $actor, int $calculationId): BonusCalculation
    {
        return DB::transaction(fn (): BonusCalculation => $this->approveLocked($actor, $this->lock($calculationId)), 3);
    }

    /**
     * Approve every Calculated line of a period at once. All or none.
     *
     * @return list<BonusCalculation>
     */
    public function approvePeriod(User $actor, int $ruleId, string $periodStart): array
    {
        return DB::transaction(function () use ($actor, $ruleId, $periodStart): array {
            $lines = BonusCalculation::query()->where('bonus_rule_id', $ruleId)->where('period_start', $periodStart)
                ->where('status', BonusStatus::Calculated)->orderBy('id')->lockForUpdate()->get();

            if ($lines->isEmpty()) {
                throw new InvalidTransition('There is nothing waiting for approval in this period.');
            }

            return $lines->map(fn (BonusCalculation $line) => $this->approveLocked($actor, $line))->values()->all();
        }, 3);
    }

    public function void(User $actor, int $calculationId, string $reason): BonusCalculation
    {
        return DB::transaction(function () use ($actor, $calculationId, $reason): BonusCalculation {
            $calculation = $this->lock($calculationId);
            $before = $calculation->status;

            if (! in_array($before, [BonusStatus::Calculated, BonusStatus::Approved], true)) {
                throw new InvalidTransition('Only a calculated or approved bonus can be voided.');
            }

            BonusAdjustment::query()->where('linked_calculation_id', $calculation->id)->get()
                ->each(fn (BonusAdjustment $adjustment) => $adjustment->forceFill(['linked_calculation_id' => null])->save());
            $calculation->forceFill(['status' => BonusStatus::Voided, 'voided_by' => $actor->id, 'voided_at' => CarbonImmutable::now(), 'void_reason' => $reason])->save();

            $this->record('bonus.voided', $calculation, $actor, $before, $reason);

            return $calculation;
        }, 3);
    }

    private function approveLocked(User $actor, BonusCalculation $calculation): BonusCalculation
    {
        if ($calculation->status !== BonusStatus::Calculated) {
            throw new InvalidTransition('Only a calculated bonus can be approved.');
        }

        if ($calculation->inputs_changed_at !== null) {
            throw new BonusInputsChanged;
        }

        $exempt = $this->duties->check($actor, [$calculation->calculated_by]);
        $now = CarbonImmutable::now();
        $calculation->forceFill(['status' => BonusStatus::Approved, 'approved_by' => $actor->id, 'approved_at' => $now, 'approval_sod_exempt' => $exempt])->save();
        $this->record('bonus.approved', $calculation, $actor, BonusStatus::Calculated, null, $exempt);

        if ($calculation->payable_kobo === 0) {
            $this->closeWithoutPayout($actor, $calculation, $now);
        }

        return $calculation;
    }

    private function closeWithoutPayout(User $actor, BonusCalculation $calculation, CarbonImmutable $now): void
    {
        BonusAdjustment::query()->where('linked_calculation_id', $calculation->id)->get()
            ->each(fn (BonusAdjustment $adjustment) => $adjustment->forceFill(['consumed_by_calculation_id' => $calculation->id])->save());

        if ($calculation->carry_forward_kobo < 0) {
            BonusAdjustment::query()->create([
                'business_id' => $calculation->business_id,
                'bonus_rule_id' => $calculation->bonus_rule_id,
                'employee_id' => $calculation->employee_id,
                'kind' => AdjustmentKind::CarryForward,
                'origin_period_start' => $calculation->period_start,
                'origin_period_end' => $calculation->period_end,
                'origin_calculation_id' => $calculation->id,
                'amount_kobo' => $calculation->carry_forward_kobo,
                'reason' => 'Carried forward from '.BonusPeriod::labelFor($calculation->period_start, $calculation->period_end).': adjustments were larger than the bonus.',
            ]);
        }

        $calculation->forceFill(['status' => BonusStatus::Paid, 'paid_by' => $actor->id, 'paid_at' => $now])->save();
        $this->record('bonus.closed', $calculation, $actor, BonusStatus::Approved, null);
    }

    private function lock(int $calculationId): BonusCalculation
    {
        return BonusCalculation::query()->lockForUpdate()->findOrFail($calculationId);
    }

    private function record(string $action, BonusCalculation $calculation, User $actor, BonusStatus $before, ?string $reason, bool $exempt = false): void
    {
        $this->audit->record(new AuditEntry($action, 'bonus_calculation', $calculation->id,
            before: ['status' => $before->value],
            after: [
                'status' => $calculation->status->value,
                'person' => $calculation->employee()->value('display_name'),
                'rule' => $calculation->rule()->value('name'),
                'period' => BonusPeriod::labelFor($calculation->period_start, $calculation->period_end),
                'payable_kobo' => $calculation->payable_kobo,
                'carry_forward_kobo' => $calculation->carry_forward_kobo,
            ],
            reason: $reason, actorId: $actor->id, businessId: $calculation->business_id, sodExempt: $exempt));
    }
}
