<?php

namespace App\Domain\Closing\Queries;

use App\Domain\Closing\Models\CashierClosing;
use App\Domain\Closing\Models\CashierClosingLine;
use App\Domain\Closing\Models\ClosingStatus;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\Models\PaymentMethod;
use App\Domain\Payments\Models\PaymentReversal;
use App\Domain\Payments\Models\Refund;
use App\Domain\Payments\Models\ReversalKind;

/**
 * FR-CASH-011: where several people share one POS terminal, the day's POS
 * figure across everyone, to compare with the terminal's end-of-day slip.
 * Expected is the same calculation as a closing, for all people together;
 * declared is the sum of the POS totals on submitted and approved closings.
 */
final class DayPosTotal
{
    /**
     * @return array{business_day: string, expected_kobo: int, declared_kobo: int, closings_submitted: int, closings_total: int}
     */
    public function for(int $businessId, string $businessDay): array
    {
        $paid = (int) Payment::query()->where('business_id', $businessId)->where('business_day', $businessDay)->where('method', PaymentMethod::Pos)->sum('amount_kobo');
        $reversed = (int) PaymentReversal::query()->where('payment_reversals.business_id', $businessId)->where('payment_reversals.business_day', $businessDay)
            ->where('payment_reversals.kind', ReversalKind::Manual)
            ->join('payments', 'payments.id', '=', 'payment_reversals.payment_id')->where('payments.method', PaymentMethod::Pos)->sum('payments.amount_kobo');
        $refunded = (int) Refund::query()->where('business_id', $businessId)->where('business_day', $businessDay)->where('method', PaymentMethod::Pos)->sum('amount_kobo');

        $closings = CashierClosing::query()->where('business_id', $businessId)->where('business_day', $businessDay)->get(['id', 'status', 'submission_no']);
        $closed = $closings->filter(fn (CashierClosing $closing) => $closing->status !== ClosingStatus::Draft);
        $declared = 0;

        foreach ($closed as $closing) {
            $declared += (int) CashierClosingLine::query()->where('cashier_closing_id', $closing->id)->where('submission_no', $closing->submission_no)
                ->where('method', PaymentMethod::Pos)->value('declared_kobo');
        }

        return [
            'business_day' => $businessDay,
            'expected_kobo' => $paid - $reversed - $refunded,
            'declared_kobo' => $declared,
            'closings_submitted' => $closed->count(),
            'closings_total' => $closings->count(),
        ];
    }
}
