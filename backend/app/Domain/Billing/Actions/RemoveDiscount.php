<?php

namespace App\Domain\Billing\Actions;

use App\Domain\Billing\Models\Discount;
use App\Domain\Billing\Models\DiscountStatus;
use App\Domain\Orders\Exceptions\OrderNotOpen;
use App\Domain\Orders\Support\EloquentOrderLock;
use App\Domain\Shared\Audit\AuditEntry;
use App\Domain\Shared\Audit\AuditRecorder;
use App\Domain\Shared\Exceptions\InvalidTransition;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Takes a discount off an open bill, with a reason. The discount stays on
 * record as removed.
 */
final class RemoveDiscount
{
    public function __construct(
        private readonly EloquentOrderLock $orders,
        private readonly AuditRecorder $audit,
    ) {}

    public function __invoke(User $actor, Discount $discount, string $reason): Discount
    {
        return DB::transaction(function () use ($actor, $discount, $reason): Discount {
            $order = $this->orders->lock($discount->service_order_id);
            $discount = Discount::query()->findOrFail($discount->id);

            if (! $order->isOpen()) {
                throw new OrderNotOpen;
            }

            if ($discount->status !== DiscountStatus::Active) {
                throw new InvalidTransition('This discount is not on the bill.');
            }

            $discount->forceFill([
                'status' => DiscountStatus::Removed,
                'removed_by' => $actor->id,
                'removed_at' => now(),
                'removed_reason' => $reason,
            ])->save();

            $this->audit->record(new AuditEntry('discount.removed', 'discount', $discount->id,
                before: ['status' => DiscountStatus::Active->value] + $discount->value(), after: ['status' => DiscountStatus::Removed->value],
                reason: $reason, actorId: $actor->id, orderId: $order->id));

            return $discount;
        });
    }
}
