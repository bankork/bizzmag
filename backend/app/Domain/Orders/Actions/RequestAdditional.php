<?php

namespace App\Domain\Orders\Actions;

use App\Domain\Catalogue\Models\CatalogueItem;
use App\Domain\Catalogue\Models\ItemType;
use App\Domain\Orders\Events\AdditionalServiceRequested;
use App\Domain\Orders\Exceptions\ItemNotOrderable;
use App\Domain\Orders\Exceptions\OrderNotOpen;
use App\Domain\Orders\Models\ItemOrigin;
use App\Domain\Orders\Models\ItemStatus;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Orders\Models\OrderStatus;
use App\Domain\Orders\Models\ServiceOrder;
use App\Domain\Orders\Support\EloquentOrderLock;
use App\Domain\Orders\Support\ItemSnapshot;
use App\Domain\Shared\Audit\AuditEntry;
use App\Domain\Shared\Audit\AuditRecorder;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Staff ask for an extra catalogue service on an open visit (FR-ADD-001 to
 * 003). It is added at the catalogue price, waits for approval and is not
 * billable until approved. Approvers are notified.
 *
 * On a billed visit a request is still accepted within the late window
 * (or by someone with execution.submit_late). It shows as R7, and
 * approving it needs an amendment, which arrives in P5 (FR-ADD-011).
 */
final class RequestAdditional
{
    public function __construct(
        private readonly EloquentOrderLock $orders,
        private readonly AuditRecorder $audit,
    ) {}

    public function __invoke(User $actor, ServiceOrder $order, int $catalogueItemId, int $quantity = 1, ?string $note = null): OrderItem
    {
        return DB::transaction(function () use ($actor, $order, $catalogueItemId, $quantity, $note): OrderItem {
            $order = $this->orders->lock($order->id);

            $late = $this->checkWindow($order, $actor);

            $catalogueItem = CatalogueItem::query()->whereKey($catalogueItemId)->first() ?? throw new ItemNotOrderable;

            $item = OrderItem::query()->create([
                ...ItemSnapshot::of($catalogueItem, $quantity, onlyType: ItemType::Service),
                'service_order_id' => $order->id,
                'status' => ItemStatus::PendingApproval,
                'origin' => ItemOrigin::AdditionalRequest,
                'requested_by' => $actor->id,
                'request_note' => $note,
            ]);

            $this->audit->record(new AuditEntry('additional.requested', 'order_item', $item->id, after: [
                'name' => $item->name_snapshot,
                'quantity' => $item->quantity,
                'unit_price_kobo' => $item->unit_price_kobo,
                'note' => $note,
                'late' => $late,
            ], actorId: $actor->id, orderId: $order->id));

            AdditionalServiceRequested::dispatch($item->id, $actor->id);

            return $item;
        });
    }

    /**
     * @return bool Whether the visit is already billed.
     */
    private function checkWindow(ServiceOrder $order, User $actor): bool
    {
        if ($order->isOpen()) {
            return false;
        }

        $withinWindow = $order->status === OrderStatus::Finalised
            && $order->late_window_ends_at !== null
            && now()->lessThanOrEqualTo($order->late_window_ends_at);

        if ($order->status !== OrderStatus::Finalised || (! $withinWindow && ! $actor->checkPermissionTo('execution.submit_late'))) {
            throw new OrderNotOpen;
        }

        return true;
    }
}
