<?php

namespace App\Domain\Payments\Actions;

use App\Domain\Billing\Models\Invoice;
use App\Domain\Identity\Support\SegregationOfDuties;
use App\Domain\Orders\Models\ServiceOrder;
use App\Domain\Orders\Support\EloquentOrderLock;
use App\Domain\Payments\Exceptions\RefundExceedsNetPaid;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\Models\PaymentMethod;
use App\Domain\Payments\Models\Refund;
use App\Domain\Payments\Support\Balances;
use App\Domain\Payments\Support\BusinessClock;
use App\Domain\Payments\Support\ClosingGuard;
use App\Domain\Shared\Audit\AuditEntry;
use App\Domain\Shared\Audit\AuditRecorder;
use App\Domain\Shared\Exceptions\AccessDenied;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Gives money back on a visit, in full or in part, recording how it went
 * back (FR-REF-001 to 007, SRS §6.6 → Refund).
 *
 * 0 < amount ≤ net paid. A reason is required. Segregation of duties: the
 * person giving the refund must not have taken a payment on this visit,
 * unless they are the owner, which is flagged (BR-040), so nobody can take
 * money and hand it back to themselves. A refund does not change staff
 * credit (FR-REF-009).
 */
final class IssueRefund
{
    public function __construct(
        private readonly EloquentOrderLock $orders,
        private readonly Balances $balances,
        private readonly SegregationOfDuties $duties,
        private readonly ClosingGuard $closings,
        private readonly BusinessClock $clock,
        private readonly AuditRecorder $audit,
    ) {}

    public function __invoke(User $actor, ServiceOrder $order, int $amountKobo, PaymentMethod $method, string $reason): Refund
    {
        return DB::transaction(function () use ($actor, $order, $amountKobo, $method, $reason): Refund {
            $order = $this->orders->lock($order->id);

            return $this->record($actor, $order, $amountKobo, $method, $reason);
        }, 3);
    }

    /**
     * For callers that already hold the visit lock, such as a change that
     * needs a refund with it.
     */
    public function record(User $actor, ServiceOrder $order, int $amountKobo, PaymentMethod $method, string $reason, string $context = 'refund'): Refund
    {
        if (! $actor->checkPermissionTo('refund.issue')) {
            throw AccessDenied::missing('refund.issue');
        }

        $businessDay = $this->clock->today($order->business_id);
        $this->closings->ensureOpen($actor, $order->business_id, $businessDay);

        $netPaid = $this->balances->netPaid($order->id);

        if ($amountKobo <= 0 || $amountKobo > $netPaid) {
            throw new RefundExceedsNetPaid(context: ['net_paid_kobo' => $netPaid]);
        }

        $recorders = Payment::query()->where('service_order_id', $order->id)->distinct()->pluck('recorded_by')->map(fn ($id) => (int) $id)->all();
        $exempt = $this->duties->check($actor, $recorders);

        $refund = Refund::query()->create([
            'service_order_id' => $order->id,
            'invoice_id' => Invoice::query()->live()->where('service_order_id', $order->id)->value('id'),
            'method' => $method,
            'amount_kobo' => $amountKobo,
            'reason' => $reason,
            'created_by' => $actor->id,
            'business_day' => $businessDay,
        ]);

        $this->audit->record(new AuditEntry('refund.issued', 'refund', $refund->id, after: [
            'amount_kobo' => $amountKobo,
            'method' => $method->value,
            'net_paid_kobo' => $netPaid - $amountKobo,
            'with' => $context,
        ], reason: $reason, actorId: $actor->id, orderId: $order->id, sodExempt: $exempt));

        return $refund;
    }
}
