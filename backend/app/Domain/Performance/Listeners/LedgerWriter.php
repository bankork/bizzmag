<?php

namespace App\Domain\Performance\Listeners;

use App\Domain\Billing\Calculators\LineType;
use App\Domain\Billing\Events\InvoiceRevisionCreated;
use App\Domain\Billing\Events\InvoiceVoided;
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
use App\Domain\Performance\Events\LedgerChanged;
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
 * never edited. A bill correction supersedes the rows of the previous
 * revision and writes the new one's; a void supersedes them all. Products, lines without work and services not on the bill
 * get no rows (BR-013). Each change announces LedgerChanged with the people
 * it touched, for bonus adjustments.
 */
final class LedgerWriter
{
    public function __construct(private readonly AllocationCalculator $calculator) {}

    public function subscribe(Dispatcher $events): void
    {
        $events->listen(InvoiceRevisionCreated::class, [self::class, 'revisionCreated']);
        $events->listen(WorkChanged::class, [self::class, 'workChanged']);
        $events->listen(InvoiceVoided::class, [self::class, 'invoiceVoided']);
    }

    public function revisionCreated(InvoiceRevisionCreated $event): void
    {
        $revision = InvoiceRevision::query()->with('lines')->findOrFail($event->invoiceRevisionId);
        $touched = $this->supersedeInvoice($revision->invoice_id, 'amended', $revision->id);

        foreach ($revision->lines as $line) {
            $touched = [...$touched, ...$this->write($revision, $line)];
        }

        $this->announce($revision->business_id, $revision->invoice_id, $touched);
    }

    public function workChanged(WorkChanged $event): void
    {
        $item = OrderItem::query()->find($event->orderItemId);
        $order = $item === null ? null : ServiceOrder::query()->find($item->service_order_id);

        if ($order === null || $order->status !== OrderStatus::Finalised) {
            return;
        }

        $invoice = Invoice::query()->live()->with('currentRevision')->where('service_order_id', $order->id)->first();
        $revision = $invoice?->currentRevision;
        $line = $revision === null ? null : InvoiceLine::query()->where('invoice_revision_id', $revision->id)->where('order_item_id', $item->id)->first();

        if ($revision === null || $line === null) {
            return;
        }

        $superseded = LedgerEntry::query()->where('invoice_line_id', $line->id)->current()->get()
            ->each(fn (LedgerEntry $entry) => $entry->forceFill(['superseded_at' => now(), 'superseded_reason' => 'work_changed'])->save());

        $this->announce($revision->business_id, $revision->invoice_id, [...$superseded->pluck('employee_id')->all(), ...$this->write($revision, $line)]);
    }

    public function invoiceVoided(InvoiceVoided $event): void
    {
        $invoice = Invoice::query()->find($event->invoiceId);
        $touched = $this->supersedeInvoice($event->invoiceId, 'voided');

        if ($invoice !== null) {
            $this->announce($invoice->business_id, $invoice->id, $touched);
        }
    }

    /**
     * @param  list<int|string>  $employeeIds
     */
    private function announce(int $businessId, int $invoiceId, array $employeeIds): void
    {
        $ids = array_values(array_unique(array_map('intval', $employeeIds)));
        sort($ids);

        if ($ids !== []) {
            LedgerChanged::dispatch($businessId, $invoiceId, $ids);
        }
    }

    /**
     * Supersede the current rows of an invoice's revisions, except one.
     *
     * @return list<int> The people whose rows were superseded.
     */
    private function supersedeInvoice(int $invoiceId, string $reason, ?int $exceptRevisionId = null): array
    {
        $revisionIds = InvoiceRevision::query()->where('invoice_id', $invoiceId)
            ->when($exceptRevisionId !== null, fn ($query) => $query->whereKeyNot($exceptRevisionId))->pluck('id');

        return LedgerEntry::query()->whereIn('invoice_revision_id', $revisionIds)->current()->get()
            ->each(fn (LedgerEntry $entry) => $entry->forceFill(['superseded_at' => now(), 'superseded_reason' => $reason])->save())
            ->pluck('employee_id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * @return list<int> The people credited.
     */
    private function write(InvoiceRevision $revision, InvoiceLine $line): array
    {
        if ($line->type !== LineType::Service) {
            return [];
        }

        $work = Execution::query()->with('contributors')->where('order_item_id', $line->order_item_id)->active()->first();

        if ($work === null || $work->contributors->isEmpty()) {
            return [];
        }

        $credited = [];

        $method = $work->allocation_method === AllocationMethod::Equal ? AllocationMethod::Equal : AllocationMethod::Custom;
        $inputs = $work->contributors->sortBy('id')->values()
            ->map(fn (ExecutionContributor $contributor) => new ContributorInput(
                (int) $contributor->employee_id,
                $contributor->is_primary,
                $method === AllocationMethod::Custom ? $contributor->share_bp : null,
            ))->all();

        foreach ($this->calculator->allocate($line->net_kobo, $method, $inputs) as $allocation) {
            /** @var ContributorAllocation $allocation */
            $credited[] = $allocation->employeeId;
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

        return $credited;
    }
}
