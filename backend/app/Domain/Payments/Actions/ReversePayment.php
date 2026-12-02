<?php

namespace App\Domain\Payments\Actions;

use App\Domain\Identity\Support\SegregationOfDuties;
use App\Domain\Orders\Support\EloquentOrderLock;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\Models\PaymentReversal;
use App\Domain\Payments\Models\ReversalKind;
use App\Domain\Payments\Support\Balances;
use App\Domain\Payments\Support\BusinessClock;
use App\Domain\Payments\Support\ClosingGuard;
use App\Domain\Shared\Audit\AuditEntry;
use App\Domain\Shared\Audit\AuditRecorder;
use App\Domain\Shared\Exceptions\InvalidTransition;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Cancels the effect of one payment in full, for example one entered by
 * mistake (FR-REF-001, SRS §6.6 Recorded → Reversed). The payment and its
 * receipt stay; the receipt then shows "Reversed" (FR-RCT-010).
 *
 * Once only (UNIQUE payment_id). A reason is required. Segregation of
 * duties against the person who recorded it, owner exempt and flagged
 * (BR-040). Refused when money was already refunded against it, because
 * the visit would then show more given back than paid.
 */
final class ReversePayment
{
    public function __construct(
        private readonly EloquentOrderLock $orders,
        private readonly Balances $balances,
        private readonly SegregationOfDuties $duties,
        private readonly ClosingGuard $closings,
        private readonly BusinessClock $clock,
        private readonly AuditRecorder $audit,
    ) {}

    public function __invoke(User $actor, Payment $payment, string $reason): PaymentReversal
    {
        return DB::transaction(function () use ($actor, $payment, $reason): PaymentReversal {
            $order = $this->orders->lock($payment->service_order_id);
            $payment = Payment::query()->with('reversal')->findOrFail($payment->id);

            $exempt = $this->duties->check($actor, [$payment->recorded_by]);
            $businessDay = $this->clock->today($order->business_id);
            $this->closings->ensureOpen($actor, $order->business_id, $businessDay);

            $reversal = $this->reverse($actor, $payment, ReversalKind::Manual, $reason, $businessDay);

            $this->audit->record(new AuditEntry('payment.reversed', 'payment', $payment->id, after: [
                'amount_kobo' => $payment->amount_kobo,
                'method' => $payment->method->value,
                'reversal_id' => $reversal->id,
            ], reason: $reason, actorId: $actor->id, orderId: $order->id, sodExempt: $exempt));

            return $reversal;
        }, 3);
    }

    /**
     * Writes the reversal row. The caller holds the visit lock.
     */
    public function reverse(User $actor, Payment $payment, ReversalKind $kind, string $reason, string $businessDay): PaymentReversal
    {
        if ($payment->isReversed()) {
            throw new InvalidTransition('This payment has already been reversed.');
        }

        if ($this->balances->netPaid($payment->service_order_id) - $payment->amount_kobo < 0) {
            throw new InvalidTransition('Money has already been refunded against this payment. Reversing it as well would give back more than was paid.');
        }

        return PaymentReversal::query()->create([
            'payment_id' => $payment->id,
            'kind' => $kind,
            'reason' => $reason,
            'created_by' => $actor->id,
            'business_day' => $businessDay,
        ]);
    }
}
