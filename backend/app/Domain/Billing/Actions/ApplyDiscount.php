<?php

namespace App\Domain\Billing\Actions;

use App\Domain\Billing\Calculators\DiscountKind;
use App\Domain\Billing\Events\DiscountApprovalRequested;
use App\Domain\Billing\Exceptions\DiscountTooLarge;
use App\Domain\Billing\Models\ApprovalRequest;
use App\Domain\Billing\Models\ApprovalStatus;
use App\Domain\Billing\Models\Discount;
use App\Domain\Billing\Models\DiscountStatus;
use App\Domain\Billing\Support\DiscountBook;
use App\Domain\Billing\Support\DiscountLimits;
use App\Domain\Billing\Support\DraftInvoice;
use App\Domain\Orders\Exceptions\OrderNotOpen;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Orders\Models\ServiceOrder;
use App\Domain\Orders\Support\EloquentOrderLock;
use App\Domain\Shared\Audit\AuditEntry;
use App\Domain\Shared\Audit\AuditRecorder;
use App\Domain\Shared\Exceptions\InvalidTransition;
use App\Domain\Shared\Payments\RefundIntent;
use App\Domain\Shared\Payments\VisitMoney;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Gives a discount on one line or on the whole bill (FR-DIS-001 to 005,
 * SRS §6.4). Within the person's cap it applies at once and replaces any
 * earlier discount in the same place. Above it, the discount waits for a
 * second person's approval and the bill stays as it was (FR-ADD-008).
 *
 * The absolute limits (FR-DIS-006) come first, so nobody can even ask for
 * more than the line or the bill is worth. A discount that brings the total
 * below what was paid needs a refund of the difference with it (FR-PAY-015).
 */
final class ApplyDiscount
{
    public function __construct(
        private readonly EloquentOrderLock $orders,
        private readonly DraftInvoice $drafts,
        private readonly DiscountLimits $limits,
        private readonly DiscountBook $book,
        private readonly VisitMoney $money,
        private readonly AuditRecorder $audit,
    ) {}

    /**
     * @param  int  $value  Kobo for a fixed discount, basis points for a percentage.
     */
    public function __invoke(User $actor, ServiceOrder $order, ?int $orderItemId, DiscountKind $kind, int $value, string $reason, ?RefundIntent $refund = null): Discount
    {
        return DB::transaction(function () use ($actor, $order, $orderItemId, $kind, $value, $reason, $refund): Discount {
            $order = $this->orders->lock($order->id);

            if (! $order->isOpen()) {
                throw new OrderNotOpen;
            }

            if ($orderItemId !== null) {
                $item = OrderItem::query()->where('service_order_id', $order->id)->whereKey($orderItemId)->first();

                if ($item === null || ! $item->status->isBillable()) {
                    throw new InvalidTransition('This item is not on the bill, so it cannot have a discount.');
                }
            }

            $candidate = new Discount([
                'service_order_id' => $order->id,
                'order_item_id' => $orderItemId,
                'kind' => $kind,
                'value_kobo' => $kind === DiscountKind::Fixed ? $value : null,
                'value_bp' => $kind === DiscountKind::Percent ? $value : null,
                'reason' => $reason,
                'status' => DiscountStatus::Active,
                'applied_by' => $actor->id,
            ]);

            $draft = $this->drafts->for($order, ['replace' => $candidate]);

            foreach ($draft->problems as $problem) {
                if ($problem['discount_id'] === null) {
                    throw new DiscountTooLarge('The discount is larger than what it applies to.');
                }
            }

            $discount = $this->limits->allows($actor, $draft, $candidate)
                ? $this->applyNow($actor, $order, $candidate, $this->limits->amountOf($draft, $candidate))
                : $this->askForApproval($actor, $order, $candidate, $this->limits->amountOf($draft, $candidate));

            $this->money->settle($actor, $order->id, $refund, $reason);

            return $discount;
        });
    }

    private function applyNow(User $actor, ServiceOrder $order, Discount $candidate, int $amountKobo): Discount
    {
        $this->book->withdrawPending($order->id, $candidate->order_item_id, DiscountBook::REPLACED);
        $previous = $this->book->retireActive($order->id, $candidate->order_item_id, $actor->id);
        $candidate->save();

        $this->audit->record(new AuditEntry('discount.applied', 'discount', $candidate->id,
            before: $previous === null ? null : ['discount_id' => $previous->id] + $previous->value(),
            after: $this->summary($candidate, $amountKobo), reason: $candidate->reason, actorId: $actor->id, orderId: $order->id));

        return $candidate;
    }

    private function askForApproval(User $actor, ServiceOrder $order, Discount $candidate, int $amountKobo): Discount
    {
        $this->book->withdrawPending($order->id, $candidate->order_item_id, 'Replaced by a newer request');

        $candidate->status = DiscountStatus::Pending;
        $candidate->save();

        $request = ApprovalRequest::query()->create([
            'service_order_id' => $order->id,
            'subject_type' => ApprovalRequest::DISCOUNT,
            'subject_id' => $candidate->id,
            'status' => ApprovalStatus::Pending,
            'requested_by' => $actor->id,
        ]);

        $candidate->forceFill(['approval_request_id' => $request->id])->save();

        $this->audit->record(new AuditEntry('discount.approval_requested', 'discount', $candidate->id,
            after: $this->summary($candidate, $amountKobo) + ['approval_request_id' => $request->id],
            reason: $candidate->reason, actorId: $actor->id, orderId: $order->id));

        DiscountApprovalRequested::dispatch($request->id, $actor->id);

        return $candidate;
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(Discount $discount, int $amountKobo): array
    {
        return ['order_item_id' => $discount->order_item_id] + $discount->value() + ['amount_kobo' => $amountKobo];
    }
}
