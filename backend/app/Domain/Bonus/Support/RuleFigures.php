<?php

namespace App\Domain\Bonus\Support;

use App\Domain\Bonus\Engine\BasisFigures;
use App\Domain\Bonus\Engine\RuleDefinition;
use App\Domain\Performance\Calculators\CollectedContribution;
use App\Domain\Performance\Queries\ContributionRow;
use App\Domain\Performance\Queries\ContributionRows;

/**
 * Each person's figures for a rule and period, from the staff credit rows
 * in the rule's categories (SRS §7.6.7):
 *
 * - allocated: the sum of their allocated contribution;
 * - collected: per bill, allocated x paid / total, with the share of the
 *   bill paid either measured now or, for a re-run of a settled period,
 *   the share saved by the original calculation (FR-BON-021);
 * - services: the distinct pieces of work they are credited on (FR-BON-007).
 */
final class RuleFigures
{
    public function __construct(private readonly ContributionRows $rows) {}

    /**
     * @param  list<int>|null  $employeeIds
     * @param  array<int, array{0: int, 1: int}>  $savedRatios  Invoice ID => [paid, total].
     * @return array<int, array{figures: BasisFigures, inputs: list<array{ledger_id: int, invoice_id: int, allocated_kobo: int, collected_kobo: int, ratio_numerator: int, ratio_denominator: int}>}>
     */
    public function for(int $businessId, RuleDefinition $rule, BonusPeriod $period, ?array $employeeIds = null, array $savedRatios = []): array
    {
        $people = [];

        foreach ($this->rows->for($businessId, $period->start, $period->end, $employeeIds, $rule->categoryIds)->groupBy('employeeId') as $employeeId => $rows) {
            $inputs = $rows->map(function (ContributionRow $row) use ($savedRatios): array {
                [$numerator, $denominator] = $savedRatios[$row->invoiceId] ?? [$row->netPaidKobo, $row->invoiceTotalKobo];

                return [
                    'ledger_id' => $row->ledgerId,
                    'invoice_id' => $row->invoiceId,
                    'allocated_kobo' => $row->allocatedKobo,
                    'collected_kobo' => CollectedContribution::compute($row->allocatedKobo, $numerator, $denominator),
                    'ratio_numerator' => $numerator,
                    'ratio_denominator' => $denominator,
                ];
            })->values()->all();

            $people[(int) $employeeId] = [
                'figures' => new BasisFigures(
                    (int) array_sum(array_column($inputs, 'allocated_kobo')),
                    (int) array_sum(array_column($inputs, 'collected_kobo')),
                    $rows->pluck('executionId')->unique()->count(),
                ),
                'inputs' => $inputs,
            ];
        }

        return $people;
    }
}
