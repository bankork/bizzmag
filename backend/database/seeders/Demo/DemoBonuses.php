<?php

namespace Database\Seeders\Demo;

use App\Domain\Bonus\Actions\CalculateBonusPeriod;
use App\Domain\Bonus\Actions\DecideBonus;
use App\Domain\Bonus\Actions\PayBonus;
use App\Domain\Bonus\Actions\SaveBonusRule;
use App\Domain\Bonus\Engine\RuleDefinition;
use App\Domain\Bonus\Models\BonusCalculation;
use App\Domain\Bonus\Models\BonusRule;
use App\Domain\Bonus\Models\BonusStatus;
use App\Domain\Bonus\Models\PayoutMethod;
use App\Domain\Bonus\Support\BonusPeriod;
use App\Domain\Execution\Actions\OverrideAllocation;
use App\Domain\Execution\Allocation\AllocationMethod;
use App\Domain\Execution\Models\Execution;
use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Permissions\SystemRole;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Phase 7 demo: bonus rules and three months of bonuses on the history.
 *
 * - "Stylists 5%": 5% of monthly allocated contribution for employees (the
 *   go-live rule, P7 Q1). Two months before last are paid (transfer or
 *   cash), last month's is approved, and the month just finished is
 *   calculated and waiting for Adunni.
 * - "Busy month bonus": ₦10,000 for 60 or more services in a month,
 *   calculated for the month just finished.
 * - "Tiered example": the PRD's tiers (0% to ₦300,000, 3% to ₦500,000, 5%
 *   above), switched off, to show the rule editor.
 * - Three days after last month's bonuses were approved, Ngozi corrects a
 *   shared service from that month. The difference becomes adjustments,
 *   carried into the calculation of the month just finished.
 *
 * Months with no billed work in the history (a short history) are skipped.
 */
final class DemoBonuses
{
    public const FIVE_PERCENT = 'Stylists 5%';

    public const BUSY_MONTH = 'Busy month bonus';

    public const TIERED = 'Tiered example';

    public function __construct(
        private readonly SaveBonusRule $rules,
        private readonly CalculateBonusPeriod $calculate,
        private readonly DecideBonus $decide,
        private readonly PayBonus $pay,
        private readonly OverrideAllocation $override,
    ) {}

    /**
     * @return int Bonus lines written.
     */
    public function seed(int $businessId, string $timezone): int
    {
        if (BonusRule::query()->exists()) {
            return 0;
        }

        $people = User::query()->whereIn('email', ['adunni@adunni.test', 'ngozi@adunni.test'])->get()->keyBy('email');
        $owner = $people['adunni@adunni.test'];
        $supervisor = $people['ngozi@adunni.test'];
        $today = CarbonImmutable::now($timezone)->startOfDay();
        $employees = Role::query()->forBusiness($businessId)->where('system_key', SystemRole::Employee->value)->value('id');
        $firstBill = DB::table('invoice_revisions')->where('business_id', $businessId)->where('revision_no', 1)->min('business_day');

        if ($firstBill === null) {
            return 0;
        }

        try {
            $this->at($today->startOfMonth()->subMonthsNoOverflow(3)->setTime(9, 0));
            $fivePercent = $this->rules->create($owner, self::FIVE_PERCENT, RuleDefinition::fromArray([
                'period' => 'monthly', 'basis' => 'allocated', 'formula' => ['type' => 'percentage', 'rate_bp' => 500],
                'filters' => ['role_ids' => [(int) $employees]],
            ]));
            $busy = $this->rules->create($owner, self::BUSY_MONTH, RuleDefinition::fromArray([
                'period' => 'monthly', 'basis' => 'count', 'formula' => ['type' => 'threshold', 'threshold' => 60, 'amount_kobo' => 1_000_000],
                'filters' => ['role_ids' => [(int) $employees]],
            ]));
            $tiered = $this->rules->create($owner, self::TIERED, RuleDefinition::fromArray([
                'period' => 'monthly', 'basis' => 'allocated',
                'formula' => ['type' => 'tiered', 'tiers' => [['from' => 0, 'rate_bp' => 0], ['from' => 30_000_000, 'rate_bp' => 300], ['from' => 50_000_000, 'rate_bp' => 500]]],
            ]));
            $this->rules->setActive($owner, $tiered->id, false);

            $months = [];

            for ($back = 3; $back >= 1; $back--) {
                $period = BonusPeriod::starting('monthly', $today->startOfMonth()->subMonthsNoOverflow($back)->toDateString());

                if ($period->end >= (string) $firstBill) {
                    $months[$back] = $period;
                }
            }

            $lines = 0;

            foreach ($months as $back => $period) {
                $calculatedOn = CarbonImmutable::parse($period->end, $timezone)->addDays(2)->setTime(9, 30);
                $this->at($back === 1 ? $today->setTime(8, 45) : $calculatedOn);
                $run = ($this->calculate)($supervisor, $fivePercent->id, $period->start);
                $runLines = BonusCalculation::query()->where('bonus_run_id', $run->id)->orderBy('id')->get();
                $lines += $runLines->count();

                if ($back === 1) {
                    $lines += BonusCalculation::query()->where('bonus_run_id', ($this->calculate)($supervisor, $busy->id, $period->start)->id)->count();

                    continue;
                }

                $this->at($calculatedOn->setTime(11, 0));
                $runLines->each(fn (BonusCalculation $line) => $this->decide->approve($owner, $line->id));

                if ($back === 3) {
                    $this->at($calculatedOn->addDay()->setTime(16, 0));
                    $runLines->each(fn (BonusCalculation $line, int $index) => $line->refresh()->status === BonusStatus::Approved
                        ? ($this->pay)($owner, $line->id, $calculatedOn->addDay()->toDateString(), $index % 3 === 0 ? PayoutMethod::Cash : PayoutMethod::Transfer,
                            $index % 3 === 0 ? null : 'GTB '.str_pad((string) (4100 + $index), 6, '0', STR_PAD_LEFT))
                        : null);
                }

                if ($back === 2) {
                    $this->correctSharedService($supervisor, $period, $calculatedOn->addDays(3)->setTime(12, 0), $timezone);
                }
            }

            return $lines;
        } finally {
            Carbon::setTestNow();
            CarbonImmutable::setTestNow();
        }
    }

    /**
     * Ngozi moves a shared service in an approved month to 60/40: the
     * difference becomes adjustments for the next calculation.
     */
    private function correctSharedService(User $supervisor, BonusPeriod $period, CarbonImmutable $at, string $timezone): void
    {
        $now = CarbonImmutable::now($timezone);
        $at = $at->min($now->startOfDay()->setTime(8, 30));

        $profile = DB::table('employee_profiles')->where('user_id', $supervisor->id)->value('id');
        $executionId = DB::table('contribution_ledger as ledger')
            ->join('invoice_revisions as revision', 'revision.id', '=', 'ledger.invoice_revision_id')
            ->join('executions', 'executions.id', '=', 'ledger.execution_id')
            ->whereNull('ledger.superseded_at')
            ->whereBetween('revision.business_day', [$period->start, $period->end])
            ->where('executions.submitted_by', '!=', $supervisor->id)
            ->where('executions.allocation_method', 'equal')
            ->groupBy('ledger.execution_id')
            ->havingRaw('COUNT(*) = 2 AND SUM(ledger.employee_id = ?) = 0', [$profile])
            ->orderBy('ledger.execution_id')
            ->value('ledger.execution_id');

        if ($executionId === null) {
            return;
        }

        $this->at($at);
        $execution = Execution::query()->with('contributors')->findOrFail($executionId);
        $primary = $execution->contributors->firstWhere('is_primary', true);
        $other = $execution->contributors->firstWhere('is_primary', false);

        ($this->override)($supervisor, $execution, AllocationMethod::Custom, 'The main stylist did most of the work; agreed 60/40 with both.',
            customShares: [(int) $primary->employee_id => 6000, (int) $other->employee_id => 4000]);
    }

    private function at(CarbonImmutable $localTime): void
    {
        $utc = $localTime->utc();
        Carbon::setTestNow($utc);
        CarbonImmutable::setTestNow($utc);
    }
}
