<?php

namespace App\Domain\Orders\Actions;

use App\Domain\Orders\Exceptions\OrderNotOpen;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Orders\Support\EloquentOrderLock;
use App\Domain\Shared\Audit\AuditEntry;
use App\Domain\Shared\Audit\AuditRecorder;
use App\Domain\Shared\Exceptions\InvalidTransition;
use App\Domain\Shared\Payments\RefundIntent;
use App\Domain\Shared\Payments\VisitMoney;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Changes the price of one item on a visit, with a reason (FR-ORD-011).
 * The catalogue snapshot stays next to the override; reconciliation shows
 * it as R8 from P4. A lower price that brings the total below what was
 * paid needs a refund of the difference with it (FR-PAY-015).
 */
final class OverridePrice
{
    public function __construct(
        private readonly EloquentOrderLock $orders,
        private readonly VisitMoney $money,
        private readonly AuditRecorder $audit,
    ) {}

    public function __invoke(User $actor, OrderItem $item, int $priceKobo, string $reason, ?RefundIntent $refund = null): OrderItem
    {
        return DB::transaction(function () use ($actor, $item, $priceKobo, $reason, $refund): OrderItem {
            $order = $this->orders->lock($item->service_order_id);
            $item = OrderItem::query()->findOrFail($item->id);

            if (! $order->isOpen()) {
                throw new OrderNotOpen;
            }

            if (! $item->status->acceptsWork()) {
                throw new InvalidTransition('This item is no longer on the visit, so its price cannot change.');
            }

            $before = ['unit_price_kobo' => $item->unit_price_kobo, 'override_price_kobo' => $item->override_price_kobo];

            $item->forceFill([
                'override_price_kobo' => $priceKobo,
                'override_reason' => $reason,
                'override_by' => $actor->id,
                'override_at' => now(),
            ])->save();

            $this->audit->record(new AuditEntry('order.item_price_overridden', 'order_item', $item->id,
                before: $before, after: ['unit_price_kobo' => $item->unit_price_kobo, 'override_price_kobo' => $priceKobo],
                reason: $reason, actorId: $actor->id, orderId: $order->id));

            $this->money->settle($actor, $order->id, $refund, $reason);

            return $item;
        });
    }
}
