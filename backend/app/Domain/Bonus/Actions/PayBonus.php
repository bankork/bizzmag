<?php

namespace App\Domain\Bonus\Actions;

use App\Domain\Bonus\Models\BonusAdjustment;
use App\Domain\Bonus\Models\BonusCalculation;
use App\Domain\Bonus\Models\BonusPayment;
use App\Domain\Bonus\Models\BonusStatus;
use App\Domain\Bonus\Models\PayoutMethod;
use App\Domain\Bonus\Support\BonusPeriod;
use App\Domain\Shared\Audit\AuditEntry;
use App\Domain\Shared\Audit\AuditRecorder;
use App\Domain\Shared\Exceptions\InvalidTransition;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Records the single payout of an approved bonus (FR-BON-012 to 014,
 * PRD-7.14-4): the full approved amount, with date, method and reference.
 * The adjustments it carried are used up. A paid bonus never changes;
 * later corrections become adjustments (BR-024). The caller wraps this in
 * an idempotency key, and the row lock makes a second payment wait and
 * then fail.
 */
final class PayBonus
{
    public function __construct(private readonly AuditRecorder $audit) {}

    public function __invoke(User $actor, int $calculationId, string $paidOn, PayoutMethod $method, ?string $reference): BonusCalculation
    {
        return DB::transaction(function () use ($actor, $calculationId, $paidOn, $method, $reference): BonusCalculation {
            $calculation = BonusCalculation::query()->lockForUpdate()->findOrFail($calculationId);

            if ($calculation->status !== BonusStatus::Approved) {
                throw new InvalidTransition($calculation->status === BonusStatus::Paid ? 'This bonus has already been paid.' : 'Only an approved bonus can be paid.');
            }

            BonusPayment::query()->create([
                'business_id' => $calculation->business_id,
                'bonus_calculation_id' => $calculation->id,
                'amount_kobo' => $calculation->payable_kobo,
                'paid_on' => $paidOn,
                'method' => $method,
                'reference' => $reference,
                'paid_by' => $actor->id,
            ]);

            BonusAdjustment::query()->where('linked_calculation_id', $calculation->id)->get()
                ->each(fn (BonusAdjustment $adjustment) => $adjustment->forceFill(['consumed_by_calculation_id' => $calculation->id])->save());
            $calculation->forceFill(['status' => BonusStatus::Paid, 'paid_by' => $actor->id, 'paid_at' => CarbonImmutable::now()])->save();

            $this->audit->record(new AuditEntry('bonus.paid', 'bonus_calculation', $calculation->id,
                before: ['status' => BonusStatus::Approved->value],
                after: [
                    'status' => BonusStatus::Paid->value,
                    'person' => $calculation->employee()->value('display_name'),
                    'rule' => $calculation->rule()->value('name'),
                    'period' => BonusPeriod::labelFor($calculation->period_start, $calculation->period_end),
                    'amount_kobo' => $calculation->payable_kobo,
                    'paid_on' => $paidOn,
                    'method' => $method->value,
                    'reference' => $reference,
                ],
                actorId: $actor->id, businessId: $calculation->business_id));

            return $calculation;
        }, 3);
    }
}
