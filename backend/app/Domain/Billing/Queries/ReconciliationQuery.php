<?php

namespace App\Domain\Billing\Queries;

use App\Domain\Billing\Models\FinalisationException;
use App\Domain\Billing\Models\Invoice;
use App\Domain\Billing\Models\InvoiceLine;
use App\Domain\Billing\Models\ReconciliationDecision;
use App\Domain\Execution\Models\Execution;
use App\Domain\Execution\Models\ExecutionStatus;
use App\Domain\Orders\Models\ItemOrigin;
use App\Domain\Orders\Models\ItemStatus;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Orders\Models\ServiceOrder;

/**
 * Reconciliation, worked out from the records every time (FR-REC-001,
 * FR-REC-008). Nothing here is stored; the same records always give the
 * same findings.
 *
 * R1 to R4 only matter while the visit is open, because they decide
 * whether it can be billed. After the bill, work on a service that is not
 * on it is R7 instead.
 */
final class ReconciliationQuery
{
    /**
     * @return list<Finding>
     */
    public function forOrder(ServiceOrder $order): array
    {
        $items = OrderItem::query()->with('assignments')->where('service_order_id', $order->id)->orderBy('id')->get();
        $active = Execution::query()->with('contributors')->whereIn('order_item_id', $items->modelKeys())->active()->get()->keyBy('order_item_id');
        $decided = ReconciliationDecision::query()->whereIn('order_item_id', $items->modelKeys())->get()
            ->map(fn (ReconciliationDecision $decision) => $decision->order_item_id.':'.$decision->execution_id)->all();
        $billedItemIds = $this->billedItemIds($order);
        $open = $order->isOpen();
        $findings = [];

        foreach ($items as $item) {
            /** @var Execution|null $work */
            $work = $active->get($item->id);
            $name = $item->name_snapshot;

            if ($open) {
                if ($item->isService() && $item->status->isBillable() && $work === null) {
                    $findings[] = new Finding(Discrepancy::R1, $item->id, null, $name);
                }

                if ($work !== null && $work->status === ExecutionStatus::Disputed && $item->status->acceptsWork()) {
                    $findings[] = new Finding(Discrepancy::R2, $item->id, $work->id, $name);
                }

                if ($item->status === ItemStatus::PendingApproval) {
                    $findings[] = new Finding(Discrepancy::R3, $item->id, $work?->id, $name);
                }

                if ($item->status === ItemStatus::Cancelled && $work !== null && ! in_array($item->id.':'.$work->id, $decided, true)) {
                    $findings[] = new Finding(Discrepancy::R4, $item->id, $work->id, $name);
                }
            }

            if ($item->status === ItemStatus::Rejected && $work !== null) {
                $findings[] = new Finding(Discrepancy::R5, $item->id, $work->id, $name);
            }

            if ($work !== null && $item->assignments->isNotEmpty()
                && array_diff($work->contributorIds(), $item->assignments->pluck('employee_id')->map(fn ($id) => (int) $id)->all()) !== []) {
                $findings[] = new Finding(Discrepancy::R6, $item->id, $work->id, $name);
            }

            if (! $open && $billedItemIds !== null && ! in_array($item->id, $billedItemIds, true)) {
                if ($work !== null && $work->late) {
                    $findings[] = new Finding(Discrepancy::R7, $item->id, $work->id, $name);
                } elseif ($this->isLateRequest($item, $order)) {
                    $findings[] = new Finding(Discrepancy::R7, $item->id, null, $name);
                }
            }

            if ($item->override_price_kobo !== null && $item->status !== ItemStatus::Cancelled) {
                $findings[] = new Finding(Discrepancy::R8, $item->id, null, $name);
            }
        }

        if (FinalisationException::query()->where('service_order_id', $order->id)->exists()) {
            $findings[] = new Finding(Discrepancy::R9);
        }

        return $findings;
    }

    /**
     * @param  list<Finding>  $findings
     * @return list<Finding>
     */
    public static function blocking(array $findings): array
    {
        return array_values(array_filter($findings, fn (Finding $finding) => $finding->code->isBlocking()));
    }

    /**
     * An extra service asked for after the bill (FR-ADD-011).
     */
    public function isLateRequest(OrderItem $item, ServiceOrder $order): bool
    {
        return $item->origin === ItemOrigin::AdditionalRequest
            && $order->finalised_at !== null
            && $item->created_at !== null
            && $item->created_at->greaterThanOrEqualTo($order->finalised_at);
    }

    /**
     * Items on the current invoice revision, or null without an invoice.
     *
     * @return list<int>|null
     */
    private function billedItemIds(ServiceOrder $order): ?array
    {
        $invoice = Invoice::query()->live()->with('currentRevision')->where('service_order_id', $order->id)->first();

        if ($invoice === null || $invoice->currentRevision === null) {
            return null;
        }

        return InvoiceLine::query()->where('invoice_revision_id', $invoice->currentRevision->id)
            ->pluck('order_item_id')->map(fn ($id) => (int) $id)->all();
    }
}
