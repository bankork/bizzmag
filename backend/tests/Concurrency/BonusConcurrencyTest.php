<?php

namespace Tests\Concurrency;

use App\Domain\Bonus\Actions\CalculateBonusPeriod;
use App\Domain\Bonus\Actions\DecideBonus;
use App\Domain\Bonus\Actions\SaveBonusRule;
use App\Domain\Bonus\Engine\RuleDefinition;
use App\Domain\Bonus\Models\BonusCalculation;
use App\Domain\Bonus\Models\BonusPayment;
use App\Domain\Bonus\Models\BonusStatus;
use App\Domain\Business\Models\Business;
use App\Domain\Execution\Models\Execution;
use App\Domain\Performance\Models\LedgerEntry;
use App\Domain\Shared\Tenancy\CurrentBusiness;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\BuildsBonuses;
use Tests\Support\BuildsSalon;

/**
 * Bonus actions from separate PHP processes, each with its own database
 * connection (roadmap P7: two payments of one bonus; a calculation racing
 * a correction).
 */
#[Group('concurrency')]
class BonusConcurrencyTest extends ConcurrencyTestCase
{
    use BuildsBonuses;
    use BuildsSalon;

    public function test_two_payments_of_one_bonus_at_once_pay_it_once(): void
    {
        $salon = $this->salonWithStaff();
        $this->travelTo(CarbonImmutable::parse('2026-06-10 10:00', 'Africa/Lagos'));
        $this->billedService($salon, 10_000_000, [$salon['ada']]);
        $this->travelBack();

        $line = $this->within($salon, function () use ($salon): BonusCalculation {
            $rule = app(SaveBonusRule::class)->create($salon['owner'], 'Stylists 5%', RuleDefinition::fromArray(['period' => 'monthly', 'basis' => 'allocated', 'formula' => ['type' => 'percentage', 'rate_bp' => 500]]));
            $run = app(CalculateBonusPeriod::class)($salon['owner'], $rule->id, '2026-06-01');
            $line = BonusCalculation::query()->where('bonus_run_id', $run->id)->sole();

            return app(DecideBonus::class)->approve($salon['owner'], $line->id);
        });

        $outputs = $this->runWorkersTogether('bonus.php', [
            [(string) $salon['business']->id, (string) $salon['owner']->id, 'pay', (string) $line->id],
            [(string) $salon['business']->id, (string) $salon['owner']->id, 'pay', (string) $line->id],
        ]);

        sort($outputs);
        $this->assertSame(['done:pay', 'refused:INVALID_TRANSITION'], $outputs);
        $this->assertSame(1, BonusPayment::query()->withoutGlobalScopes()->count());
    }

    public function test_a_calculation_racing_a_correction_either_sees_it_or_is_marked_for_recalculation(): void
    {
        $salon = $this->salonWithStaff();
        $this->travelTo(CarbonImmutable::parse('2026-06-20 10:00', 'Africa/Lagos'));
        $order = $this->billedService($salon, 4_000_000, [$salon['ada'], $salon['bisi']]);
        $this->travelBack();
        $rule = $this->within($salon, fn () => app(SaveBonusRule::class)->create($salon['owner'], 'Stylists 5%',
            RuleDefinition::fromArray(['period' => 'monthly', 'basis' => 'allocated', 'formula' => ['type' => 'percentage', 'rate_bp' => 500]])));
        $execution = Execution::query()->withoutGlobalScopes()->where('order_item_id', $this->firstItem($order)->id)->where('status', 'confirmed')->sole();
        [$ada, $bisi] = [$this->profileOf($salon['ada'])->id, $this->profileOf($salon['bisi'])->id];

        $outputs = $this->runWorkersTogether('bonus.php', [
            [(string) $salon['business']->id, (string) $salon['owner']->id, 'calculate', (string) $rule->id, '2026-06-01'],
            [(string) $salon['business']->id, (string) $salon['supervisor']->id, 'split', (string) $execution->id, (string) $ada, '7000', (string) $bisi],
        ]);

        sort($outputs);
        $this->assertSame(['done:calculate', 'done:split'], $outputs);

        $lines = BonusCalculation::query()->withoutGlobalScopes()->where('status', BonusStatus::Calculated)->get();
        $current = LedgerEntry::query()->withoutGlobalScopes()->whereNull('superseded_at')->pluck('allocated_kobo', 'employee_id');
        $seesCorrection = $lines->every(fn (BonusCalculation $line) => $line->basis_value === (int) $current[$line->employee_id]);
        $flagged = $lines->every(fn (BonusCalculation $line) => $line->inputs_changed_at !== null);

        $this->assertCount(2, $lines);
        $this->assertTrue($seesCorrection xor $flagged, 'The calculation either used the corrected split or is marked to be calculated again.');
    }

    /**
     * @template T
     *
     * @param  array{business: Business}  $salon
     * @param  \Closure(): T  $callback
     * @return T
     */
    private function within(array $salon, \Closure $callback): mixed
    {
        return app(CurrentBusiness::class)->within($salon['business']->id, $callback);
    }
}
