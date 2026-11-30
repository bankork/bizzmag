<?php

namespace App\Domain\Billing\Actions;

use App\Domain\Billing\Calculators\DiscountKind;
use App\Domain\Billing\Calculators\LineBreakdown;
use App\Domain\Billing\Events\InvoiceRevisionCreated;
use App\Domain\Billing\Exceptions\ApproverCapExceeded;
use App\Domain\Billing\Exceptions\DiscountTooLarge;
use App\Domain\Billing\Exceptions\NothingToBill;
use App\Domain\Billing\Exceptions\TotalChanged;
use App\Domain\Billing\Models\Discount;
use App\Domain\Billing\Models\DiscountStatus;
use App\Domain\Billing\Models\Invoice;
use App\Domain\Billing\Models\InvoiceRevision;
use App\Domain\Billing\Models\R4Decision;
use App\Domain\Billing\Models\ReconciliationDecision;
use App\Domain\Billing\Support\AmendmentChangeSet;
use App\Domain\Billing\Support\DiscountBook;
use App\Domain\Billing\Support\DiscountLimits;
use App\Domain\Billing\Support\Draft;
use App\Domain\Billing\Support\DraftInvoice;
use App\Domain\Billing\Support\RevisionWriter;
use App\Domain\Business\Models\Business;
use App\Domain\Catalogue\Models\CatalogueItem;
use App\Domain\Execution\Actions\CancelExecution;
use App\Domain\Execution\Models\Execution;
use App\Domain\Identity\Support\SegregationOfDuties;
use App\Domain\Orders\Events\AdditionalServiceDecided;
use App\Domain\Orders\Exceptions\AlreadyDecided;
use App\Domain\Orders\Exceptions\ItemNotOrderable;
use App\Domain\Orders\Models\ItemOrigin;
use App\Domain\Orders\Models\ItemStatus;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Orders\Models\OrderStatus;
use App\Domain\Orders\Models\ServiceOrder;
use App\Domain\Orders\Support\EloquentOrderLock;
use App\Domain\Orders\Support\ItemSnapshot;
use App\Domain\Shared\Audit\AuditEntry;
use App\Domain\Shared\Audit\AuditRecorder;
use App\Domain\Shared\Exceptions\AccessDenied;
use App\Domain\Shared\Exceptions\InvalidTransition;
use App\Domain\Shared\Payments\VisitMoney;
use App\Domain\Shared\Time\BusinessDay;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Corrects a final bill with a new revision (FR-INV-007, FR-INV-013, SRS
 * §6.5 revision n → n+1, §14.20).
 *
 * One atomic command with a change set: remove services or products,
 * reinstate removed ones (deciding R4 where work was recorded), add items,
 * approve extra services asked for after the bill (FR-ADD-011), change
 * prices, and change discounts. The preview runs the same code and rolls
 * it back.
 *
 * Rules on top of invoice.amend: removing or reinstating recorded work
 * needs execution.correct, approving an extra service needs
 * additional.decide, both with segregation of duties (owner exempt and
 * flagged). A discount stays within the corrector's own cap, with no
 * approval round (P5 Q2). When the new total is below what was paid, a
 * refund of at least the difference is saved with it, or nothing is.
 *
 * Revision n is never touched; revision n+1 becomes current, and the staff
 * credit is rewritten for it in the same transaction.
 */
final class AmendInvoice
{
    public function __construct(
        private readonly EloquentOrderLock $orders,
        private readonly DraftInvoice $drafts,
        private readonly DiscountLimits $limits,
        private readonly DiscountBook $book,
        private readonly RevisionWriter $revisions,
        private readonly CancelExecution $executions,
        private readonly SegregationOfDuties $duties,
        private readonly VisitMoney $money,
        private readonly AuditRecorder $audit,
    ) {}

    /**
     * The bill as it would be after the changes, without saving anything.
     *
     * @return array<string, mixed>
     */
    public function preview(User $actor, ServiceOrder $order, AmendmentChangeSet $changes): array
    {
        DB::beginTransaction();

        try {
            $order = $this->orders->lock($order->id);
            [$invoice, $draft] = $this->apply($actor, $order, $changes);
            $current = $this->current($invoice);
            $paid = $this->money->netPaid($order->id);
            $total = $draft->totalKobo();

            return [
                'invoice_id' => $invoice->id,
                'current' => ['revision_no' => $current->revision_no, 'total_kobo' => $current->total_kobo],
                'proposed' => [
                    'revision_no' => $current->revision_no + 1,
                    ...$draft->breakdown->toArray(),
                    'lines' => array_map(fn (LineBreakdown $line) => $line->toArray() + ['order_item_id' => $line->key], $draft->breakdown->lines),
                ],
                'paid_kobo' => $paid,
                'refund_required_kobo' => max(0, $paid - $total),
                'balance_after_kobo' => max(0, $total - $paid),
            ];
        } finally {
            DB::rollBack();
        }
    }

    /**
     * @param  int  $displayedTotalKobo  The new total the person saw in the preview.
     */
    public function __invoke(User $actor, ServiceOrder $order, AmendmentChangeSet $changes, int $displayedTotalKobo): InvoiceRevision
    {
        return DB::transaction(function () use ($actor, $order, $changes, $displayedTotalKobo): InvoiceRevision {
            $order = $this->orders->lock($order->id);
            [$invoice, $draft, $exempt] = $this->apply($actor, $order, $changes);

            if ($draft->totalKobo() !== $displayedTotalKobo) {
                throw new TotalChanged(context: ['breakdown' => $draft->breakdown->toArray()]);
            }

            $current = $this->current($invoice);
            $refundId = $this->money->settle($actor, $order->id, $changes->refund, $changes->reason, $draft->totalKobo());
            $business = Business::query()->findOrFail($order->business_id);

            $revision = $this->revisions->write($invoice, $current->revision_no + 1, $draft, $actor, (string) BusinessDay::today($business->timezone), [
                'reason' => $changes->reason,
                'change_set' => $changes->toArray(),
                'refund_id' => $refundId,
            ]);
            $invoice->forceFill(['current_revision_no' => $revision->revision_no])->save();

            $this->audit->record(new AuditEntry('invoice.amended', 'invoice', $invoice->id,
                before: ['revision_no' => $current->revision_no, 'total_kobo' => $current->total_kobo],
                after: ['revision_no' => $revision->revision_no, 'total_kobo' => $revision->total_kobo, 'changes' => $changes->toArray(), 'refund_id' => $refundId],
                reason: $changes->reason, actorId: $actor->id, orderId: $order->id, sodExempt: $exempt));

            InvoiceRevisionCreated::dispatch($revision->id);

            foreach ($changes->approveItemIds as $itemId) {
                AdditionalServiceDecided::dispatch($itemId, true, $actor->id);
            }

            return $revision;
        }, 3);
    }

    /**
     * Applies the changes to the visit's items and discounts and prices the
     * result. The caller holds the visit lock.
     *
     * @return array{0: Invoice, 1: Draft, 2: bool}
     */
    private function apply(User $actor, ServiceOrder $order, AmendmentChangeSet $changes): array
    {
        if ($order->status !== OrderStatus::Finalised) {
            throw new InvalidTransition('Only a billed visit can be corrected. Change an open visit directly.');
        }

        if ($changes->isEmpty()) {
            throw new InvalidTransition('Choose at least one change to the bill.');
        }

        $invoice = Invoice::query()->live()->where('service_order_id', $order->id)->lockForUpdate()->first()
            ?? throw new InvalidTransition('This visit has no bill to correct.');
        $exempt = false;

        foreach ($changes->removeItemIds as $itemId) {
            $exempt = $this->remove($actor, $this->item($order, $itemId), $changes->reason) || $exempt;
        }

        foreach ($changes->reinstateItemIds as $itemId) {
            $exempt = $this->reinstate($actor, $this->item($order, $itemId), $changes->reason) || $exempt;
        }

        foreach ($changes->addItems as $spec) {
            $this->add($actor, $order, $spec['catalogue_item_id'], $spec['quantity']);
        }

        foreach ($changes->approveItemIds as $itemId) {
            $exempt = $this->approve($actor, $this->item($order, $itemId), $changes->reason) || $exempt;
        }

        foreach ($changes->prices as $price) {
            $this->price($actor, $this->item($order, $price['order_item_id']), $price['price_kobo'], $changes->reason);
        }

        foreach ($changes->discounts as $discount) {
            $this->discount($actor, $order, $discount['order_item_id'], $discount, $changes->reason);
        }

        $draft = $this->drafts->for($order);

        if ($draft->isEmpty()) {
            throw new NothingToBill('Nothing would be left on the bill. Void the bill instead.');
        }

        if ($draft->problems !== []) {
            throw new DiscountTooLarge(context: ['problems' => $draft->problems]);
        }

        return [$invoice, $draft, $exempt];
    }

    private function remove(User $actor, OrderItem $item, string $reason): bool
    {
        if (! $item->status->isBillable()) {
            throw new InvalidTransition("{$item->name_snapshot} is not on the bill, so it cannot be removed.");
        }

        $work = Execution::query()->where('order_item_id', $item->id)->active()->lockForUpdate()->first();
        $exempt = false;

        if ($work !== null) {
            $this->require($actor, 'execution.correct');
            $exempt = $this->duties->check($actor, [$work->submitted_by, $work->disputed_by]);
            $this->executions->cancel($work, $actor, $reason);
        }

        $item->forceFill([
            'status' => ItemStatus::Cancelled,
            'cancelled_by' => $actor->id,
            'cancelled_at' => now(),
            'cancel_reason' => $reason,
        ])->save();

        return $exempt;
    }

    private function reinstate(User $actor, OrderItem $item, string $reason): bool
    {
        if ($item->status !== ItemStatus::Cancelled) {
            throw new InvalidTransition("{$item->name_snapshot} has not been removed, so there is nothing to reinstate.");
        }

        $work = Execution::query()->where('order_item_id', $item->id)->active()->lockForUpdate()->first();
        $exempt = false;

        if ($work !== null) {
            $this->require($actor, 'execution.correct');
            $exempt = $this->duties->check($actor, [$work->submitted_by]);

            ReconciliationDecision::query()->create([
                'order_item_id' => $item->id,
                'execution_id' => $work->id,
                'decision' => R4Decision::Reinstate,
                'reason' => $reason,
                'decided_by' => $actor->id,
            ]);
        }

        $item->forceFill(['status' => ItemStatus::Requested])->save();

        return $exempt;
    }

    private function add(User $actor, ServiceOrder $order, int $catalogueItemId, int $quantity): void
    {
        $catalogueItem = CatalogueItem::query()->whereKey($catalogueItemId)->first() ?? throw new ItemNotOrderable;

        OrderItem::query()->create([
            ...ItemSnapshot::of($catalogueItem, $quantity),
            'service_order_id' => $order->id,
            'status' => ItemStatus::Requested,
            'origin' => ItemOrigin::DeskAdd,
            'requested_by' => $actor->id,
        ]);
    }

    private function approve(User $actor, OrderItem $item, string $reason): bool
    {
        if ($item->status !== ItemStatus::PendingApproval) {
            throw new AlreadyDecided;
        }

        $this->require($actor, 'additional.decide');
        $exempt = $this->duties->check($actor, [$item->requested_by]);

        $item->forceFill([
            'status' => ItemStatus::Approved,
            'decided_by' => $actor->id,
            'decided_at' => now(),
            'decision_reason' => $reason,
        ])->save();

        return $exempt;
    }

    private function price(User $actor, OrderItem $item, int $priceKobo, string $reason): void
    {
        if (! $item->status->isBillable()) {
            throw new InvalidTransition("{$item->name_snapshot} is not on the bill, so its price cannot change.");
        }

        $item->forceFill([
            'override_price_kobo' => $priceKobo,
            'override_reason' => $reason,
            'override_by' => $actor->id,
            'override_at' => now(),
        ])->save();
    }

    /**
     * @param  array{order_item_id: ?int, kind: ?DiscountKind, value: int}  $change
     */
    private function discount(User $actor, ServiceOrder $order, ?int $orderItemId, array $change, string $reason): void
    {
        if ($orderItemId !== null && ! $this->item($order, $orderItemId)->status->isBillable()) {
            throw new InvalidTransition('This item is not on the bill, so it cannot have a discount.');
        }

        if ($change['kind'] === null) {
            $this->book->retireActive($order->id, $orderItemId, $actor->id, $reason)
                ?? throw new InvalidTransition('There is no discount there to remove.');

            return;
        }

        $kind = $change['kind'];
        $candidate = new Discount([
            'service_order_id' => $order->id,
            'order_item_id' => $orderItemId,
            'kind' => $kind,
            'value_kobo' => $kind->value === 'fixed' ? $change['value'] : null,
            'value_bp' => $kind->value === 'percent' ? $change['value'] : null,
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

        if (! $this->limits->allows($actor, $draft, $candidate)) {
            throw new ApproverCapExceeded('This discount is above your own limit. Ask the owner to make this correction.');
        }

        $this->book->retireActive($order->id, $orderItemId, $actor->id);
        $candidate->save();
    }

    private function item(ServiceOrder $order, int $itemId): OrderItem
    {
        return OrderItem::query()->where('service_order_id', $order->id)->whereKey($itemId)->lockForUpdate()->first()
            ?? throw new InvalidTransition('That item is not on this visit.');
    }

    private function current(Invoice $invoice): InvoiceRevision
    {
        return InvoiceRevision::query()->where('invoice_id', $invoice->id)->where('revision_no', $invoice->current_revision_no)->firstOrFail();
    }

    private function require(User $actor, string $permission): void
    {
        if (! $actor->checkPermissionTo($permission)) {
            throw AccessDenied::missing($permission);
        }
    }
}
