<?php

namespace App\Domain\Billing\Actions;

use App\Domain\Billing\Events\DiscountDecided;
use App\Domain\Billing\Exceptions\ApproverCapExceeded;
use App\Domain\Billing\Exceptions\DiscountTooLarge;
use App\Domain\Billing\Models\ApprovalRequest;
use App\Domain\Billing\Models\ApprovalStatus;
use App\Domain\Billing\Models\Discount;
use App\Domain\Billing\Models\DiscountStatus;
use App\Domain\Billing\Support\DiscountBook;
use App\Domain\Billing\Support\DiscountLimits;
use App\Domain\Billing\Support\DraftInvoice;
use App\Domain\Identity\Support\SegregationOfDuties;
use App\Domain\Orders\Exceptions\AlreadyDecided;
use App\Domain\Orders\Exceptions\OrderNotOpen;
use App\Domain\Orders\Support\EloquentOrderLock;
use App\Domain\Shared\Audit\AuditEntry;
use App\Domain\Shared\Audit\AuditRecorder;
use App\Domain\Shared\Payments\RefundIntent;
use App\Domain\Shared\Payments\VisitMoney;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Approves or rejects an over-limit discount (SRS §6.4). Nobody decides
 * their own request, unless they are the owner, which is flagged (BR-040).
 * The approver's own cap must cover the discount. A rejection needs a
 * reason. The requester is told. An approval that brings the total below
 * what was paid needs a refund of the difference with it (FR-PAY-015).
 */
final class DecideDiscount
{
    public function __construct(
        private readonly EloquentOrderLock $orders,
        private readonly DraftInvoice $drafts,
        private readonly DiscountLimits $limits,
        private readonly DiscountBook $book,
        private readonly VisitMoney $money,
        private readonly SegregationOfDuties $duties,
        private readonly AuditRecorder $audit,
    ) {}

    public function approve(User $actor, ApprovalRequest $request, ?string $reason = null, ?RefundIntent $refund = null): ApprovalRequest
    {
        return DB::transaction(function () use ($actor, $request, $reason, $refund): ApprovalRequest {
            [$request, $discount, $exempt] = $this->lockPending($actor, $request);
            $order = $request->order;

            $discount->forceFill(['status' => DiscountStatus::Active, 'approved_by' => $actor->id]);
            $draft = $this->drafts->for($order, ['replace' => $discount]);

            foreach ($draft->problems as $problem) {
                if ($problem['discount_id'] === $discount->id) {
                    throw new DiscountTooLarge;
                }
            }

            if (! $this->limits->allows($actor, $draft, $discount)) {
                throw new ApproverCapExceeded;
            }

            $previous = $this->book->retireActive($order->id, $discount->order_item_id, $actor->id);
            $discount->save();
            $this->close($request, ApprovalStatus::Approved, $actor, $reason);

            $this->audit->record(new AuditEntry('discount.approved', 'discount', $discount->id,
                before: ['status' => DiscountStatus::Pending->value, 'replaced_discount_id' => $previous?->id],
                after: ['status' => DiscountStatus::Active->value, 'amount_kobo' => $this->limits->amountOf($draft, $discount)] + $discount->value(),
                reason: $reason, actorId: $actor->id, orderId: $order->id, sodExempt: $exempt));

            $this->money->settle($actor, $order->id, $refund, $reason ?? 'Discount approved');

            DiscountDecided::dispatch($request->id, true, $actor->id);

            return $request;
        });
    }

    public function reject(User $actor, ApprovalRequest $request, string $reason): ApprovalRequest
    {
        return DB::transaction(function () use ($actor, $request, $reason): ApprovalRequest {
            [$request, $discount, $exempt] = $this->lockPending($actor, $request);

            $discount->forceFill(['status' => DiscountStatus::Rejected, 'removed_at' => now(), 'removed_reason' => $reason])->save();
            $this->close($request, ApprovalStatus::Rejected, $actor, $reason);

            $this->audit->record(new AuditEntry('discount.rejected', 'discount', $discount->id,
                before: ['status' => DiscountStatus::Pending->value], after: ['status' => DiscountStatus::Rejected->value],
                reason: $reason, actorId: $actor->id, orderId: $request->service_order_id, sodExempt: $exempt));

            DiscountDecided::dispatch($request->id, false, $actor->id);

            return $request;
        });
    }

    /**
     * @return array{0: ApprovalRequest, 1: Discount, 2: bool}
     */
    private function lockPending(User $actor, ApprovalRequest $request): array
    {
        $order = $this->orders->lock($request->service_order_id);
        $request = ApprovalRequest::query()->findOrFail($request->id);
        $request->setRelation('order', $order);

        if ($request->status !== ApprovalStatus::Pending) {
            throw new AlreadyDecided;
        }

        if (! $order->isOpen()) {
            throw new OrderNotOpen;
        }

        $exempt = $this->duties->check($actor, [$request->requested_by]);
        $discount = Discount::query()->findOrFail($request->subject_id);

        return [$request, $discount, $exempt];
    }

    private function close(ApprovalRequest $request, ApprovalStatus $status, User $actor, ?string $reason): void
    {
        $request->forceFill([
            'status' => $status,
            'decided_by' => $actor->id,
            'decided_at' => now(),
            'decision_reason' => $reason,
        ])->save();
    }
}
