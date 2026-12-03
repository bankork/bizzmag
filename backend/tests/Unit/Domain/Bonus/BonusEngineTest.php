<?php

namespace Tests\Unit\Domain\Bonus;

use App\Domain\Bonus\Engine\BasisFigures;
use App\Domain\Bonus\Engine\BonusEngine;
use App\Domain\Bonus\Engine\BonusResult;
use App\Domain\Bonus\Engine\RuleDefinition;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

class BonusEngineTest extends TestCase
{
    private const NAIRA = 100;

    public function test_worked_example_e6_five_percent_of_allocated_contribution(): void
    {
        $result = $this->bonus(['basis' => 'allocated', 'formula' => ['type' => 'percentage', 'rate_bp' => 500]], allocated: 400000 * self::NAIRA);

        $this->assertSame(20000 * self::NAIRA, $result->formulaKobo);
        $this->assertSame(20000 * self::NAIRA, $result->payableKobo);
    }

    /**
     * @return array<string, array{int, int}>
     */
    public static function servicesAroundTheThreshold(): array
    {
        return ['59 services' => [59, 0], '60 services' => [60, 10000 * self::NAIRA], '61 services' => [61, 10000 * self::NAIRA]];
    }

    #[DataProvider('servicesAroundTheThreshold')]
    public function test_worked_example_e6_fixed_amount_from_sixty_services(int $services, int $expected): void
    {
        $result = $this->bonus(['basis' => 'count', 'formula' => ['type' => 'threshold', 'threshold' => 60, 'amount_kobo' => 10000 * self::NAIRA]], services: $services);

        $this->assertSame($expected, $result->formulaKobo);
    }

    public function test_worked_example_e6_tiers_apply_to_the_part_inside_each_tier(): void
    {
        $result = $this->bonus(['basis' => 'allocated', 'formula' => ['type' => 'tiered', 'tiers' => $this->prdTiers()]], allocated: 600000 * self::NAIRA);

        $this->assertSame(11000 * self::NAIRA, $result->formulaKobo);
        $this->assertSame([6000 * self::NAIRA, 5000 * self::NAIRA], array_column(array_slice($result->steps, 1), 'amount_kobo'));
    }

    /**
     * @return array<string, array{int, int}>
     */
    public static function amountsAtTierEdges(): array
    {
        return [
            'nothing' => [0, 0],
            'top of the 0% tier' => [300000 * self::NAIRA, 0],
            'one kobo into 3%' => [300000 * self::NAIRA + 1, 0],
            'top of the 3% tier' => [500000 * self::NAIRA, 6000 * self::NAIRA],
            'one naira into 5%' => [500001 * self::NAIRA, 6000 * self::NAIRA + 5],
        ];
    }

    #[DataProvider('amountsAtTierEdges')]
    public function test_tier_edges(int $allocated, int $expected): void
    {
        $result = $this->bonus(['basis' => 'allocated', 'formula' => ['type' => 'tiered', 'tiers' => $this->prdTiers()]], allocated: $allocated);

        $this->assertSame($expected, $result->formulaKobo);
    }

    public function test_the_count_basis_pays_a_fixed_amount_per_service(): void
    {
        $result = $this->bonus(['basis' => 'count', 'formula' => ['type' => 'per_service', 'amount_kobo' => 500 * self::NAIRA]], services: 42);

        $this->assertSame(21000 * self::NAIRA, $result->formulaKobo);
    }

    public function test_the_collected_basis_uses_the_collected_figure(): void
    {
        $result = $this->bonus(['basis' => 'collected', 'formula' => ['type' => 'percentage', 'rate_bp' => 1000]], allocated: 500000, collected: 250000);

        $this->assertSame(25000, $result->formulaKobo);
    }

    public function test_a_missed_minimum_pays_nothing_and_says_which(): void
    {
        $result = $this->bonus([
            'basis' => 'allocated', 'formula' => ['type' => 'percentage', 'rate_bp' => 500],
            'minimums' => ['service_count' => 40, 'allocated_kobo' => 100000 * self::NAIRA],
        ], allocated: 400000 * self::NAIRA, services: 38);

        $this->assertSame(0, $result->formulaKobo);
        $this->assertFalse($result->qualified());
        $this->assertSame([['measure' => 'service_count', 'required' => 40, 'actual' => 38]], $result->unmetMinimums);
    }

    public function test_adjustments_are_added_and_a_negative_total_pays_nothing_and_carries_forward(): void
    {
        $rule = ['basis' => 'allocated', 'formula' => ['type' => 'percentage', 'rate_bp' => 500]];

        $minus = $this->bonus($rule, allocated: 200000 * self::NAIRA, adjustments: -15000 * self::NAIRA);
        $this->assertSame(0, $minus->payableKobo);
        $this->assertSame(-5000 * self::NAIRA, $minus->carryForwardKobo);

        $plus = $this->bonus($rule, allocated: 200000 * self::NAIRA, adjustments: -100 * self::NAIRA);
        $this->assertSame(9900 * self::NAIRA, $plus->payableKobo);
        $this->assertSame(0, $plus->carryForwardKobo);
    }

    public function test_an_adjustment_owed_is_paid_even_when_the_minimum_is_missed(): void
    {
        $result = $this->bonus(['basis' => 'allocated', 'formula' => ['type' => 'percentage', 'rate_bp' => 500], 'minimums' => ['service_count' => 40]],
            allocated: 100000, services: 3, adjustments: 500 * self::NAIRA);

        $this->assertSame(0, $result->formulaKobo);
        $this->assertSame(500 * self::NAIRA, $result->payableKobo);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function badRules(): array
    {
        $percentage = ['type' => 'percentage', 'rate_bp' => 500];

        return [
            'unknown period' => [['period' => 'daily', 'basis' => 'allocated', 'formula' => $percentage], 'period'],
            'rate above 100%' => [['period' => 'monthly', 'basis' => 'allocated', 'formula' => ['type' => 'percentage', 'rate_bp' => 10001]], 'formula.rate_bp'],
            'percentage of a count' => [['period' => 'monthly', 'basis' => 'count', 'formula' => $percentage], 'formula.type'],
            'per service on money' => [['period' => 'monthly', 'basis' => 'allocated', 'formula' => ['type' => 'per_service', 'amount_kobo' => 100]], 'formula.type'],
            'tiers on a count' => [['period' => 'monthly', 'basis' => 'count', 'formula' => ['type' => 'tiered', 'tiers' => [['from' => 0, 'rate_bp' => 1]]]], 'formula.type'],
            'first tier above zero' => [['period' => 'monthly', 'basis' => 'allocated', 'formula' => ['type' => 'tiered', 'tiers' => [['from' => 5, 'rate_bp' => 1]]]], 'formula.tiers.0.from'],
            'tiers out of order' => [['period' => 'monthly', 'basis' => 'allocated', 'formula' => ['type' => 'tiered', 'tiers' => [['from' => 0, 'rate_bp' => 1], ['from' => 0, 'rate_bp' => 2]]]], 'formula.tiers.1.from'],
            'threshold of zero' => [['period' => 'monthly', 'basis' => 'count', 'formula' => ['type' => 'threshold', 'threshold' => 0, 'amount_kobo' => 100]], 'formula.threshold'],
            'minimum as text' => [['period' => 'monthly', 'basis' => 'allocated', 'formula' => $percentage, 'minimums' => ['service_count' => '40']], 'minimums.service_count'],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    #[DataProvider('badRules')]
    public function test_a_bad_rule_is_refused_naming_the_field(array $data, string $field): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/^'.preg_quote($field, '/').':/');

        RuleDefinition::fromArray($data);
    }

    /**
     * Never negative, tiers never pay more than the top rate or less than
     * the bottom one, and more basis never pays less.
     */
    #[Group('property')]
    public function test_tiered_results_stay_within_their_rates_and_grow_with_the_basis(): void
    {
        $random = new Randomizer(new Mt19937(20261202));
        $engine = new BonusEngine;

        for ($run = 0; $run < 2000; $run++) {
            $tiers = [['from' => 0, 'rate_bp' => $random->getInt(0, 10000)]];

            for ($i = $random->getInt(0, 4), $from = 0; $i > 0; $i--) {
                $from += $random->getInt(1, 50000000);
                $tiers[] = ['from' => $from, 'rate_bp' => $random->getInt(0, 10000)];
            }

            $rule = RuleDefinition::fromArray(['period' => 'monthly', 'basis' => 'allocated', 'formula' => ['type' => 'tiered', 'tiers' => $tiers]]);
            $basis = $random->getInt(0, 300000000);
            $more = $basis + $random->getInt(0, 10000000);
            $amount = $engine->calculate($rule, new BasisFigures($basis, 0, 0))->formulaKobo;
            $rates = array_column($tiers, 'rate_bp');

            $this->assertGreaterThanOrEqual(0, $amount);
            $this->assertLessThanOrEqual(intdiv($basis * max($rates), 10000) + count($tiers), $amount);
            $this->assertGreaterThanOrEqual(intdiv($basis * min($rates), 10000) - count($tiers), $amount);
            $this->assertGreaterThanOrEqual($amount - count($tiers), $engine->calculate($rule, new BasisFigures($more, 0, 0))->formulaKobo);
        }
    }

    /**
     * @return list<array{from: int, rate_bp: int}>
     */
    private function prdTiers(): array
    {
        return [['from' => 0, 'rate_bp' => 0], ['from' => 300000 * self::NAIRA, 'rate_bp' => 300], ['from' => 500000 * self::NAIRA, 'rate_bp' => 500]];
    }

    /**
     * @param  array<string, mixed>  $rule
     */
    private function bonus(array $rule, int $allocated = 0, int $collected = 0, int $services = 0, int $adjustments = 0): BonusResult
    {
        return (new BonusEngine)->calculate(
            RuleDefinition::fromArray(['period' => 'monthly', ...$rule]),
            new BasisFigures($allocated, $collected, $services),
            $adjustments,
        );
    }
}
