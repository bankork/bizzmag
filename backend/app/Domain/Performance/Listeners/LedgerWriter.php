<?php

namespace App\Domain\Performance\Listeners;

use App\Domain\Billing\Calculators\LineType;
use App\Domain\Billing\Events\InvoiceRevisionCreated;
use App\Domain\Billing\Models\Invoice;
use App\Domain\Billing\Models\InvoiceLine;
use App\Domain\Billing\Models\InvoiceRevision;
use App\Domain\Execution\Allocation\AllocationCalculator;
use App\Domain\Execution\Allocation\AllocationMethod;
use App\Domain\Execution\Allocation\ContributorAllocation;
use App\Domain\Execution\Allocation\ContributorInput;
use App\Domain\Execution\Events\WorkChanged;
use App\Domain\Execution\Models\Execution;
use App\Domain\Execution\Models\ExecutionContributor;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Orders\Models\OrderStatus;
use App\Domain\Orders\Models\ServiceOrder;
use App\Domain\Performance\Models\LedgerEntry;
use Illuminate\Events\Dispatcher;

/**
 * Writes staff credit in money (DR-007, FR-ATTR-012, SRS §7.6.4).
 *
 * For every billed service line with active work, each person gets their
 * share of the line's value after all discounts and before tax (BR-011).
 * Non-primary amounts are rounded half up and the primary receives the
 * remainder, so the rows add up exactly to the line net (I-5).
 *
 * Runs inside the transaction that caused it. When the work on a billed
 * line changes later (correction, split override, cancellation, late
 * work), the line's rows are superseded and new ones written; rows are
 * never edited. Products, lines without work and services not on the bill
 * get no rows (BR-013).
 */
final class LedgerWriter
{
    public function __construct(private readonly AllocationCalculator $calculator) {}

    public function subscribe(Dispatcher $events): void
    {
        $events->listen(InvoiceRevisionCreated::class, [self::class, 'revisionCreated']);
        $events->listen(WorkChanged::class, [self::class, 'workChanged']);
    }

    public function revisionCreated(InvoiceRevisionCreated $event): void
    {
        $revision = InvoiceRevision::query()->with('lines')->findOrFail($event->invoiceRevisionId);

        foreach ($revision->lines as $line) {
            $this->write($revision, $line);
        }
    }

    public function workChanged(WorkChanged $event): void
    {
        $item = OrderItem::query()->find($event->orderItemId);
        $order = $item === null ? null : ServiceOrder::query()->find($item->service_order_id);

        if ($order === null || $order->status !== OrderStatus::Finalised) {
            return;
        }

        $invoice = Invoice::query()->with('currentRevision')->where('service_order_id', $order->id)->first();
        $revision = $invoice?->currentRevision;
        $line = $revision === null ? null : InvoiceLine::query()->where('invoice_revision_id', $revision->id)->where('order_item_id', $item->id)->first();

        if ($revision === null || $line === null) {
            return;
        }

        LedgerEntry::query()->where('invoice_line_id', $line->id)->current()->get()
            ->each(fn (LedgerEntry $entry) => $entry->forceFill(['superseded_at' => now(), 'superseded_reason' => 'work_changed'])->save());

        $this->write($revision, $line);
    }

    private function write(InvoiceRevision $revision, InvoiceLine $line): void
    {
        if ($line->type !== LineType::Service) {
            return;
        }

        $work = Execution::query()->with('contributors')->where('order_item_id', $line->order_item_id)->active()->first();

        if ($work === null || $work->contributors->isEmpty()) {
            return;
        }

        $method = $work->allocation_method === AllocationMethod::Equal ? AllocationMethod::Equal : AllocationMethod::Custom;
        $inputs = $work->contributors->sortBy('id')->values()
            ->map(fn (ExecutionContributor $contributor) => new ContributorInput(
                (int) $contributor->employee_id,
                $contributor->is_primary,
                $method === AllocationMethod::Custom ? $contributor->share_bp : null,
            ))->all();

        foreach ($this->calculator->allocate($line->net_kobo, $method, $inputs) as $allocation) {
            /** @var ContributorAllocation $allocation */
            LedgerEntry::query()->create([
                'business_id' => $revision->business_id,
                'invoice_revision_id' => $revision->id,
                'invoice_line_id' => $line->id,
                'execution_id' => $work->id,
                'employee_id' => $allocation->employeeId,
                'is_primary' => $allocation->isPrimary,
                'share_bp' => $allocation->shareBasisPoints,
                'allocated_kobo' => $allocation->allocatedKobo,
                'participated_kobo' => $allocation->participatedKobo,
                'business_day' => $revision->business_day,
            ]);
        }
    }
}
