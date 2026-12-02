<?php

namespace App\Domain\Closing\Support;

use App\Domain\Closing\Models\CashierClosing;
use App\Domain\Payments\Models\PaymentMethod;

/**
 * Expected against declared, per method (FR-CASH-004 to 007):
 *
 * - cash: declared = cash counted − opening float;
 * - POS: declared = the slip total;
 * - transfers: confirming the list declares the expected figure; the
 *   cashier raises a missing transfer in the note and the owner rejects it.
 *
 * Discrepancy = declared − expected. A missing figure counts as ₦0.
 */
final class Comparison
{
    /**
     * @return array<string, array{expected_kobo: int, declared_kobo: int, discrepancy_kobo: int}>
     */
    public static function of(ExpectedFigures $expected, CashierClosing $closing): array
    {
        $declared = [
            PaymentMethod::Cash->value => (int) $closing->declared_cash_kobo - (int) $closing->opening_float_kobo,
            PaymentMethod::Pos->value => (int) $closing->declared_pos_kobo,
            PaymentMethod::Transfer->value => $closing->transfers_confirmed ? $expected->for(PaymentMethod::Transfer) : 0,
        ];
        $lines = [];

        foreach (PaymentMethod::cases() as $method) {
            $lines[$method->value] = [
                'expected_kobo' => $expected->for($method),
                'declared_kobo' => $declared[$method->value],
                'discrepancy_kobo' => $declared[$method->value] - $expected->for($method),
            ];
        }

        return $lines;
    }

    /**
     * @param  array<string, array{expected_kobo: int, declared_kobo: int, discrepancy_kobo: int}>  $lines
     */
    public static function totalDiscrepancy(array $lines): int
    {
        return array_sum(array_column($lines, 'discrepancy_kobo'));
    }

    /**
     * @param  array<string, array{expected_kobo: int, declared_kobo: int, discrepancy_kobo: int}>  $lines
     */
    public static function hasDiscrepancy(array $lines): bool
    {
        foreach ($lines as $line) {
            if ($line['discrepancy_kobo'] !== 0) {
                return true;
            }
        }

        return false;
    }
}
