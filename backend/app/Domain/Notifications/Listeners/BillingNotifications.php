<?php

namespace App\Domain\Notifications\Listeners;

use App\Domain\Billing\Events\DiscountApprovalRequested;
use App\Domain\Billing\Events\DiscountDecided;
use App\Domain\Billing\Models\ApprovalRequest;
use App\Domain\Billing\Models\Discount;
use App\Domain\Billing\Models\Invoice;
use App\Domain\Billing\Models\InvoiceLine;
use App\Domain\Execution\Events\LateWorkRecorded;
use App\Domain\Execution\Models\Execution;
use App\Domain\Notifications\Support\NotificationWriter;
use App\Domain\Notifications\Support\Recipients;
use App\Domain\Orders\Events\AdditionalServiceRequested;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Orders\Models\OrderStatus;
use App\Domain\Orders\Models\ServiceOrder;
use App\Models\User;
use Illuminate\Events\Dispatcher;

/**
 * Notifications for bills (FR-NOT-002): over-limit discount requests to the
 * approvers, decisions to the requester, and R7 (work or an extra request
 * after the bill on a service that is not on it) to users with
 * dashboard.view. Runs after commit. No amounts or contact details
 * (FR-NOT-004).
 */
final class BillingNotifications
{
    public function __construct(
        private readonly Recipients $recipients,
        private readonly NotificationWriter $writer,
    ) {}

    public function subscribe(Dispatcher $events): void
    {
        $events->listen(DiscountApprovalRequested::class, [self::class, 'discountRequested']);
        $events->listen(DiscountDecided::class, [self::class, 'discountDecided']);
        $events->listen(LateWorkRecorded::class, [self::class, 'lateWork']);
        $events->listen(AdditionalServiceRequested::class, [self::class, 'lateRequest']);
    }

    public function discountRequested(DiscountApprovalRequested $event): void
    {
        $request = ApprovalRequest::query()->with('order.customer')->findOrFail($event->approvalRequestId);
        $requester = User::query()->whereKey($event->actorId)->value('name') ?? 'a colleague';

        $this->writer->send($this->recipients->withPermission('discount.approve'), 'discount.pending',
            'Discount waiting for approval: '.$this->scope($request), $this->visit($request->order).", asked for by {$requester}",
            $this->data($request), $event->actorId);
    }

    public function discountDecided(DiscountDecided $event): void
    {
        $request = ApprovalRequest::query()->with('order.customer')->findOrFail($event->approvalRequestId);
        $decision = $event->approved ? 'approved' : 'not approved';

        $this->writer->send($this->recipients->users([$request->requested_by]), 'discount.decided',
            "Discount {$decision}: ".$this->scope($request), $this->visit($request->order),
            $this->data($request) + ['approved' => $event->approved], $event->actorId);
    }

    public function lateWork(LateWorkRecorded $event): void
    {
        $execution = Execution::query()->with('item.order.customer')->findOrFail($event->executionId);
        $item = $execution->item;

        if ($this->isBilled($item)) {
            return;
        }

        $this->highPriority($item, "Work recorded after the bill: {$item->name_snapshot}", $event->actorId, $execution->id);
    }

    public function lateRequest(AdditionalServiceRequested $event): void
    {
        $item = OrderItem::query()->with('order.customer')->findOrFail($event->orderItemId);

        if ($item->order->status !== OrderStatus::Finalised) {
            return;
        }

        $this->highPriority($item, "Extra service asked for after the bill: {$item->name_snapshot}", $event->actorId, null);
    }

    private function highPriority(OrderItem $item, string $title, int $actorId, ?int $executionId): void
    {
        $this->writer->send($this->recipients->withPermission('dashboard.view'), 'exception.r7', $title,
            "{$this->visit($item->order)}. It is not on the invoice.",
            array_filter(['order_id' => $item->service_order_id, 'order_item_id' => $item->id, 'execution_id' => $executionId, 'reference' => $item->order->reference, 'high_priority' => true]),
            $actorId);
    }

    private function isBilled(OrderItem $item): bool
    {
        $invoice = Invoice::query()->live()->with('currentRevision')->where('service_order_id', $item->service_order_id)->first();

        return $invoice?->currentRevision !== null
            && InvoiceLine::query()->where('invoice_revision_id', $invoice->currentRevision->id)->where('order_item_id', $item->id)->exists();
    }

    private function scope(ApprovalRequest $request): string
    {
        $discount = Discount::query()->with('item')->find($request->subject_id);

        return $discount?->item === null ? 'the whole bill' : $discount->item->name_snapshot;
    }

    private function visit(ServiceOrder $order): string
    {
        return "Visit {$order->reference} for {$order->displayName()}";
    }

    /**
     * @return array<string, int|string>
     */
    private function data(ApprovalRequest $request): array
    {
        return ['order_id' => $request->service_order_id, 'approval_request_id' => $request->id, 'reference' => $request->order->reference];
    }
}
