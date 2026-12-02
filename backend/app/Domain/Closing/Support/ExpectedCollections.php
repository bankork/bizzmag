<?php

namespace App\Domain\Closing\Support;

use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\Models\PaymentMethod;
use App\Domain\Payments\Models\PaymentReversal;
use App\Domain\Payments\Models\Refund;
use App\Domain\Payments\Models\ReversalKind;

/**
 * SRS §7.6.6 for one person U on one business day d, from U's own events:
 *
 * - cash = cash payments by U − reversals by U of cash payments − cash refunds by U;
 * - POS = the same for POS;
 * - transfer = transfer payments by U − reversals by U of transfers − transfer
 *   refunds by U. Reversals made by rejecting a transfer are left out
 *   (FR-CASH-002); they appear in the transfer exceptions report. Each
 *   transfer is listed with its check status.
 *
 * Read-only; the submit action freezes the result as closing lines.
 */
final class ExpectedCollections
{
    public function for(int $businessId, int $userId, string $businessDay): ExpectedFigures
    {
        $figures = array_fill_keys(array_map(fn (PaymentMethod $method) => $method->value, PaymentMethod::cases()), 0);
        $events = 0;

        $payments = Payment::query()->where('business_id', $businessId)->where('recorded_by', $userId)->where('business_day', $businessDay)
            ->selectRaw('method, SUM(amount_kobo) AS total, COUNT(*) AS events')->groupBy('method')->get();

        foreach ($payments as $row) {
            $figures[$row->method->value] += (int) $row->getAttribute('total');
            $events += (int) $row->getAttribute('events');
        }

        $reversals = PaymentReversal::query()->where('payment_reversals.business_id', $businessId)->where('payment_reversals.created_by', $userId)
            ->where('payment_reversals.business_day', $businessDay)->where('payment_reversals.kind', ReversalKind::Manual)
            ->join('payments', 'payments.id', '=', 'payment_reversals.payment_id')
            ->selectRaw('payments.method AS method, SUM(payments.amount_kobo) AS total, COUNT(*) AS events')->groupBy('payments.method')->get();

        foreach ($reversals as $row) {
            $figures[(string) $row->getAttribute('method')] -= (int) $row->getAttribute('total');
            $events += (int) $row->getAttribute('events');
        }

        $refunds = Refund::query()->where('business_id', $businessId)->where('created_by', $userId)->where('business_day', $businessDay)
            ->selectRaw('method, SUM(amount_kobo) AS total, COUNT(*) AS events')->groupBy('method')->get();

        foreach ($refunds as $row) {
            $figures[$row->method->value] -= (int) $row->getAttribute('total');
            $events += (int) $row->getAttribute('events');
        }

        return new ExpectedFigures($figures, $this->transfers($businessId, $userId, $businessDay), $events);
    }

    /**
     * @return list<array{payment_id: int, order_id: int, reference: string, customer_name: string, amount_kobo: int, external_reference: ?string, status: string, reversed: bool}>
     */
    private function transfers(int $businessId, int $userId, string $businessDay): array
    {
        return Payment::query()->with(['order.customer', 'reversal', 'latestVerification'])
            ->where('business_id', $businessId)->where('recorded_by', $userId)->where('business_day', $businessDay)
            ->where('method', PaymentMethod::Transfer)->orderBy('recorded_at')->get()
            ->map(fn (Payment $payment) => [
                'payment_id' => $payment->id,
                'order_id' => $payment->service_order_id,
                'reference' => $payment->order->reference,
                'customer_name' => $payment->order->displayName(),
                'amount_kobo' => $payment->amount_kobo,
                'external_reference' => $payment->external_reference,
                'status' => $payment->isReversed() && $payment->reversal?->kind === ReversalKind::Manual ? 'reversed' : ($payment->transferStatus()->value ?? 'unverified'),
                'reversed' => $payment->isReversed(),
            ])->values()->all();
    }
}
