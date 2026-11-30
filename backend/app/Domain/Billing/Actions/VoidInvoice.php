<?php

namespace App\Domain\Billing\Actions;

use App\Domain\Billing\Events\InvoiceVoided;
use App\Domain\Billing\Models\Invoice;
use App\Domain\Billing\Models\InvoiceRevision;
use App\Domain\Billing\Models\InvoiceStatus;
use App\Domain\Billing\Support\PaidSoFar;
use App\Domain\Identity\Support\SegregationOfDuties;
use App\Domain\Orders\Exceptions\OrderHasPayments;
use App\Domain\Orders\Models\OrderStatus;
use App\Domain\Orders\Support\EloquentOrderLock;
use App\Domain\Shared\Audit\AuditEntry;
use App\Domain\Shared\Audit\AuditRecorder;
use App\Domain\Shared\Exceptions\InvalidTransition;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Voids a bill with nothing paid on it, with a reason (FR-INV-015, SRS
 * §6.1 Finalised → Open).
 *
 * The invoice keeps its number and is marked Voided; its staff credit is
 * superseded in the same transaction; the visit reopens for changes. When
 * it is billed again it gets a new number. Segregation of duties against
 * the person who finalised it, owner exempt and flagged (BR-040).
 */
final class VoidInvoice
{
    public function __construct(
        private readonly EloquentOrderLock $orders,
        private readonly PaidSoFar $paid,
        private readonly SegregationOfDuties $duties,
        private readonly AuditRecorder $audit,
    ) {}

    public function __invoke(User $actor, Invoice $invoice, string $reason): Invoice
    {
        return DB::transaction(function () use ($actor, $invoice, $reason): Invoice {
            $order = $this->orders->lock($invoice->service_order_id);
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);

            if ($invoice->isVoided() || $order->status !== OrderStatus::Finalised) {
                throw new InvalidTransition('This bill has already been voided.');
            }

            if ($this->paid->forOrder($order->id) > 0) {
                throw new OrderHasPayments('Money has been paid on this bill. Refund or reverse it before voiding the bill.');
            }

            $finalisedBy = (int) InvoiceRevision::query()->where('invoice_id', $invoice->id)->where('revision_no', 1)->value('created_by');
            $exempt = $this->duties->check($actor, [$finalisedBy]);

            $invoice->forceFill([
                'status' => InvoiceStatus::Voided,
                'voided_at' => now(),
                'voided_by' => $actor->id,
                'void_reason' => $reason,
            ])->save();

            $order->forceFill([
                'status' => OrderStatus::Open,
                'finalised_at' => null,
                'finalised_business_day' => null,
                'late_window_ends_at' => null,
            ])->save();

            InvoiceVoided::dispatch($invoice->id);

            $this->audit->record(new AuditEntry('invoice.voided', 'invoice', $invoice->id,
                before: ['status' => InvoiceStatus::Finalised->value, 'order_status' => OrderStatus::Finalised->value],
                after: ['status' => InvoiceStatus::Voided->value, 'order_status' => OrderStatus::Open->value, 'number' => $invoice->number],
                reason: $reason, actorId: $actor->id, orderId: $order->id, sodExempt: $exempt));

            return $invoice;
        }, 3);
    }
}
