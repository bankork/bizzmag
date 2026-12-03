<?php

namespace App\Domain\Reporting\Queries;

use App\Domain\Reporting\Support\Period;
use Illuminate\Support\Facades\DB;

/**
 * Bonuses by status for the dashboard (FR-DASH-007): waiting for approval
 * and approved but not paid (whatever their period), paid in the chosen
 * period (by payout date), and adjustments not yet used.
 */
final class BonusSummary
{
    /**
     * @return array{calculated: array{count: int, kobo: int}, approved: array{count: int, kobo: int}, paid: array{count: int, kobo: int}, adjustments_waiting: array{count: int, kobo: int}}
     */
    public function for(int $businessId, Period $period): array
    {
        $open = DB::table('bonus_calculations')->where('business_id', $businessId)->whereIn('status', ['calculated', 'approved'])
            ->groupBy('status')->selectRaw('status, COUNT(*) AS line_count, COALESCE(SUM(payable_kobo), 0) AS total')->get()->keyBy('status');
        $paid = DB::table('bonus_payments')->where('business_id', $businessId)->whereBetween('paid_on', [$period->from, $period->to])
            ->selectRaw('COUNT(*) AS line_count, COALESCE(SUM(amount_kobo), 0) AS total')->first();
        $waiting = DB::table('bonus_adjustments')->where('business_id', $businessId)->whereNull('consumed_by_calculation_id')
            ->selectRaw('COUNT(*) AS line_count, COALESCE(SUM(amount_kobo), 0) AS total')->first();

        $figure = fn (?object $row): array => ['count' => (int) ($row->line_count ?? 0), 'kobo' => (int) ($row->total ?? 0)];

        return [
            'calculated' => $figure($open->get('calculated')),
            'approved' => $figure($open->get('approved')),
            'paid' => $figure($paid),
            'adjustments_waiting' => $figure($waiting),
        ];
    }
}
