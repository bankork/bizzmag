<?php

namespace App\Domain\Reporting\Queries;

use App\Domain\Closing\Models\CashierClosing;
use App\Domain\Closing\Models\CashierClosingLine;
use App\Domain\Closing\Models\ClosingStatus;
use App\Domain\Reporting\Support\Period;

/**
 * Closings in the period by status, with the discrepancies of submitted and
 * approved ones (FR-CASH-008, FR-DASH-013), and Drafts left from earlier
 * days, whatever the period.
 */
final class Closings
{
    /**
     * @return array{by_status: array<string, int>, discrepancy_kobo: int, with_discrepancy: list<array{id: int, business_day: string, person: string, status: string, discrepancy_kobo: int}>, overdue_drafts: list<array{id: int, business_day: string, person: string}>}
     */
    public function for(int $businessId, Period $period, string $today): array
    {
        $closings = CashierClosing::query()->with('user')->where('business_id', $businessId)
            ->whereBetween('business_day', [$period->from, $period->to])->orderByDesc('business_day')->get();
        $byStatus = array_fill_keys(array_map(fn (ClosingStatus $status) => $status->value, ClosingStatus::cases()), 0);
        $discrepancies = $this->discrepancies($closings->filter(fn (CashierClosing $closing) => $closing->status !== ClosingStatus::Draft)->all());
        $flagged = [];

        foreach ($closings as $closing) {
            $byStatus[$closing->status->value]++;
            $amount = $discrepancies[$closing->id] ?? 0;

            if ($amount !== 0) {
                $flagged[] = ['id' => $closing->id, 'business_day' => $closing->business_day, 'person' => $closing->user->name, 'status' => $closing->status->value, 'discrepancy_kobo' => $amount];
            }
        }

        $overdue = CashierClosing::query()->with('user')->where('business_id', $businessId)->where('status', ClosingStatus::Draft)
            ->where('business_day', '<', $today)->orderBy('business_day')->limit(50)->get()
            ->map(fn (CashierClosing $closing) => ['id' => $closing->id, 'business_day' => $closing->business_day, 'person' => $closing->user->name])->values()->all();

        return [
            'by_status' => $byStatus,
            'discrepancy_kobo' => array_sum($discrepancies),
            'with_discrepancy' => $flagged,
            'overdue_drafts' => $overdue,
        ];
    }

    /**
     * Net discrepancy of each closing's latest submission.
     *
     * @param  array<int, CashierClosing>  $closings
     * @return array<int, int>
     */
    public function discrepancies(array $closings): array
    {
        $result = [];

        foreach (array_chunk($closings, 200) as $chunk) {
            $latest = [];

            foreach ($chunk as $closing) {
                $latest[$closing->id] = $closing->submission_no;
            }

            CashierClosingLine::query()->whereIn('cashier_closing_id', array_keys($latest))->get()
                ->each(function (CashierClosingLine $line) use ($latest, &$result): void {
                    if ($latest[$line->cashier_closing_id] === $line->submission_no) {
                        $result[$line->cashier_closing_id] = ($result[$line->cashier_closing_id] ?? 0) + $line->discrepancy_kobo;
                    }
                });
        }

        return $result;
    }
}
