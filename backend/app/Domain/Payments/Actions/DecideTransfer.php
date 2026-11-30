<?php

namespace App\Domain\Payments\Actions;

use App\Domain\Orders\Support\EloquentOrderLock;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\Models\PaymentMethod;
use App\Domain\Payments\Models\Refund;
use App\Domain\Payments\Models\ReversalKind;
use App\Domain\Payments\Models\TransferStatus;
use App\Domain\Payments\Models\TransferVerification;
use App\Domain\Payments\Support\BusinessClock;
use App\Domain\Shared\Audit\AuditEntry;
use App\Domain\Shared\Audit\AuditRecorder;
use App\Domain\Shared\Exceptions\InvalidTransition;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Confirms or rejects a bank transfer (FR-PAY-013, SRS §6.6, §14.17).
 *
 * Verify: Unverified → Verified. Reject (reason required): Unverified or
 * Verified → Rejected, and a reversal tagged transfer_rejected with the
 * reason "Transfer not received" is written in the same transaction, so
 * the balance comes back (BR-036). That reversal is kept out of the
 * cashier's closing (FR-CASH-002). A verified transfer can be rejected
 * only while nothing has been refunded on the visit since.
 */
final class DecideTransfer
{
    public const REVERSAL_REASON = 'Transfer not received';

    public function __construct(
        private readonly EloquentOrderLock $orders,
        private readonly ReversePayment $reversals,
        private readonly BusinessClock $clock,
        private readonly AuditRecorder $audit,
    ) {}

    public function verify(User $actor, Payment $payment): TransferVerification
    {
        return DB::transaction(function () use ($actor, $payment): TransferVerification {
            [$order, $payment] = $this->lockTransfer($payment);

            if ($payment->transferStatus() !== TransferStatus::Unverified) {
                throw new InvalidTransition('This transfer has already been checked.');
            }

            $verification = TransferVerification::query()->create([
                'payment_id' => $payment->id,
                'status' => TransferStatus::Verified,
                'decided_by' => $actor->id,
            ]);

            $this->audit->record(new AuditEntry('transfer.verified', 'payment', $payment->id,
                before: ['status' => TransferStatus::Unverified->value], after: ['status' => TransferStatus::Verified->value, 'amount_kobo' => $payment->amount_kobo],
                actorId: $actor->id, orderId: $order));

            return $verification;
        }, 3);
    }

    public function reject(User $actor, Payment $payment, string $reason): TransferVerification
    {
        return DB::transaction(function () use ($actor, $payment, $reason): TransferVerification {
            [$order, $payment] = $this->lockTransfer($payment);
            $before = $payment->transferStatus();

            if ($before === TransferStatus::Rejected) {
                throw new InvalidTransition('This transfer has already been rejected.');
            }

            if ($before === TransferStatus::Verified && Refund::query()->where('service_order_id', $order)->where('created_at', '>=', $payment->latestVerification?->created_at)->exists()) {
                throw new InvalidTransition('Money was refunded on this visit after the transfer was confirmed, so it can no longer be rejected.');
            }

            $verification = TransferVerification::query()->create([
                'payment_id' => $payment->id,
                'status' => TransferStatus::Rejected,
                'reason' => $reason,
                'decided_by' => $actor->id,
            ]);
            $reversal = $this->reversals->reverse($actor, $payment, ReversalKind::TransferRejected, self::REVERSAL_REASON, $this->clock->today($payment->business_id));

            $this->audit->record(new AuditEntry('transfer.rejected', 'payment', $payment->id,
                before: ['status' => $before?->value], after: ['status' => TransferStatus::Rejected->value, 'amount_kobo' => $payment->amount_kobo, 'reversal_id' => $reversal->id],
                reason: $reason, actorId: $actor->id, orderId: $order));

            return $verification;
        }, 3);
    }

    /**
     * @return array{0: int, 1: Payment}
     */
    private function lockTransfer(Payment $payment): array
    {
        $order = $this->orders->lock($payment->service_order_id);
        $payment = Payment::query()->with(['reversal', 'latestVerification'])->findOrFail($payment->id);

        if ($payment->method !== PaymentMethod::Transfer) {
            throw new InvalidTransition('Only bank transfers are checked.');
        }

        if ($payment->isReversed()) {
            throw new InvalidTransition('This transfer has been reversed, so there is nothing to check.');
        }

        return [$order->id, $payment];
    }
}
