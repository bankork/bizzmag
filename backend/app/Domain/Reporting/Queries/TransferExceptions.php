<?php

namespace App\Domain\Reporting\Queries;

use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\Models\PaymentMethod;
use App\Domain\Payments\Models\TransferStatus;
use App\Domain\Payments\Models\TransferVerification;
use App\Domain\Reporting\Support\Period;
use Carbon\CarbonImmutable;

/**
 * The transfer exceptions report (FR-CASH-002, FR-DASH-012, RR-16):
 * transfers still unverified after the alert period, whenever recorded, and
 * transfers rejected in the period (whose automatic reversals are kept out
 * of the cashier's closing and shown here instead).
 */
final class TransferExceptions
{
    /**
     * @return array{alert_days: int, unverified: list<array<string, mixed>>, rejected: list<array<string, mixed>>, unverified_kobo: int, rejected_kobo: int}
     */
    public function for(int $businessId, Period $period, string $today, int $alertDays): array
    {
        $cutoff = CarbonImmutable::parse($today)->subDays($alertDays)->toDateString();
        $unverified = Payment::query()->with(['order.customer', 'recorder', 'reversal'])
            ->where('business_id', $businessId)->where('method', PaymentMethod::Transfer)->where('business_day', '<=', $cutoff)
            ->whereDoesntHave('reversal')->whereNotIn('id', TransferVerification::query()->select('payment_id'))
            ->orderBy('recorded_at')->limit(200)->get();

        $rejected = TransferVerification::query()->with(['payment.order.customer', 'payment.recorder', 'decider'])
            ->where('business_id', $businessId)->where('status', TransferStatus::Rejected)
            ->where('created_at', '>=', $period->startsAt())->where('created_at', '<', $period->endsBefore())
            ->orderByDesc('id')->limit(200)->get();

        $unverifiedRows = $unverified->map(fn (Payment $payment) => $this->row($payment) + [
            'days_waiting' => (int) CarbonImmutable::parse($payment->business_day)->diffInDays(CarbonImmutable::parse($today)),
        ])->values()->all();
        $rejectedRows = $rejected->map(fn (TransferVerification $verification) => $this->row($verification->payment) + [
            'rejected_by' => $verification->decider->name,
            'rejected_at' => $verification->created_at->toIso8601String(),
            'reason' => $verification->reason,
        ])->values()->all();

        return [
            'alert_days' => $alertDays,
            'unverified' => $unverifiedRows,
            'rejected' => $rejectedRows,
            'unverified_kobo' => array_sum(array_column($unverifiedRows, 'amount_kobo')),
            'rejected_kobo' => array_sum(array_column($rejectedRows, 'amount_kobo')),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function row(Payment $payment): array
    {
        return [
            'payment_id' => $payment->id,
            'order_id' => $payment->service_order_id,
            'reference' => $payment->order->reference,
            'customer_name' => $payment->order->displayName(),
            'amount_kobo' => $payment->amount_kobo,
            'external_reference' => $payment->external_reference,
            'recorded_by' => $payment->recorder->name,
            'business_day' => $payment->business_day,
        ];
    }
}
