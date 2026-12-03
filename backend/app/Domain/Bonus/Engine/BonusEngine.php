<?php

namespace App\Domain\Bonus\Engine;

use App\Domain\Shared\Money\Rounding;

/**
 * Works out one person's bonus for one period (SRS §7.6.7). Pure: no
 * database, no clock, so the worked examples and property tests run it
 * directly.
 *
 * - Basis: allocated, collected (already measured with the saved ratios)
 *   or the number of services, from the figures given.
 * - Formula: percentage round_div(basis x bp, 10000); per service
 *   count x amount; threshold amount when basis >= threshold; tiered as
 *   the sum of round_div(part in tier x bp, 10000), each tier rounded
 *   on its own.
 * - Minimums: if any is not met, the formula pays nothing.
 * - Adjustments carried in are added whether or not the minimums are met
 *   (P7 Q5: they are owed for an earlier period).
 * - A negative total pays ₦0 and the rest carries forward (S2-D05).
 */
final class BonusEngine
{
    public function calculate(RuleDefinition $rule, BasisFigures $figures, int $adjustmentsKobo = 0): BonusResult
    {
        $basis = match ($rule->basis) {
            'allocated' => $figures->allocatedKobo,
            'collected' => $figures->collectedKobo,
            default => $figures->services,
        };

        $unmet = $this->unmetMinimums($rule, $figures);
        [$formulaKobo, $steps] = $unmet === [] ? $this->formula($rule, $basis) : [0, []];
        $total = $formulaKobo + $adjustmentsKobo;

        return new BonusResult(
            basis: $basis,
            formulaKobo: $formulaKobo,
            adjustmentsKobo: $adjustmentsKobo,
            payableKobo: max(0, $total),
            carryForwardKobo: min(0, $total),
            unmetMinimums: $unmet,
            steps: $steps,
        );
    }

    /**
     * @return list<array{measure: string, required: int, actual: int}>
     */
    private function unmetMinimums(RuleDefinition $rule, BasisFigures $figures): array
    {
        $unmet = [];

        if ($rule->minimumServices !== null && $figures->services < $rule->minimumServices) {
            $unmet[] = ['measure' => 'service_count', 'required' => $rule->minimumServices, 'actual' => $figures->services];
        }

        if ($rule->minimumAllocatedKobo !== null && $figures->allocatedKobo < $rule->minimumAllocatedKobo) {
            $unmet[] = ['measure' => 'allocated_kobo', 'required' => $rule->minimumAllocatedKobo, 'actual' => $figures->allocatedKobo];
        }

        return $unmet;
    }

    /**
     * @return array{0: int, 1: list<array<string, int>>}
     */
    private function formula(RuleDefinition $rule, int $basis): array
    {
        $formula = $rule->formula;

        switch ($rule->formulaType) {
            case 'percentage':
                $amount = Rounding::roundDiv(Rounding::multiply($basis, (int) $formula['rate_bp']), 10000);

                return [$amount, [['on' => $basis, 'rate_bp' => (int) $formula['rate_bp'], 'amount_kobo' => $amount]]];

            case 'per_service':
                $amount = Rounding::multiply($basis, (int) $formula['amount_kobo']);

                return [$amount, [['services' => $basis, 'each_kobo' => (int) $formula['amount_kobo'], 'amount_kobo' => $amount]]];

            case 'threshold':
                $amount = $basis >= (int) $formula['threshold'] ? (int) $formula['amount_kobo'] : 0;

                return [$amount, [['basis' => $basis, 'threshold' => (int) $formula['threshold'], 'amount_kobo' => $amount]]];

            default:
                return $this->tiered($formula['tiers'], $basis);
        }
    }

    /**
     * @param  list<array{from: int, rate_bp: int}>  $tiers
     * @return array{0: int, 1: list<array<string, int>>}
     */
    private function tiered(array $tiers, int $basis): array
    {
        $total = 0;
        $steps = [];

        foreach ($tiers as $index => $tier) {
            $upTo = $tiers[$index + 1]['from'] ?? null;
            $part = min($basis, $upTo ?? $basis) - $tier['from'];

            if ($part <= 0) {
                break;
            }

            $amount = Rounding::roundDiv(Rounding::multiply($part, $tier['rate_bp']), 10000);
            $total += $amount;
            $steps[] = ['from' => $tier['from'], 'to' => $upTo ?? $basis, 'on' => $part, 'rate_bp' => $tier['rate_bp'], 'amount_kobo' => $amount];
        }

        return [$total, $steps];
    }
}
