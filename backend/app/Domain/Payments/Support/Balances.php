<?php

namespace App\Domain\Payments\Support;

use App\Domain\Billing\Models\Invoice;
use App\Domain\Billing\Models\InvoiceRevision;
use App\Domain\Billing\Support\DraftInvoice;
use App\Domain\Orders\Models\OrderStatus;
use App\Domain\Orders\Models\ServiceOrder;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\Models\PaymentReversal;
use App\Domain\Payments\Models\Refund;
use Illuminate\Support\Collection;

/**
 * The one place that works out what a visit has paid and still owes (SRS
 * §7.6.5). Every screen, document and check uses it, so they agree.
 *
 *     net_paid      = payments − reversed payments − refunds
 *     current_total = draft total (open visit)
 *                   = current revision total (billed visit)
 *     balance       = current_total − net_paid
 *
 * An unverified transfer counts towards the balance (BR-036).
 */
final class Balances
{
    public function __construct(private readonly DraftInvoice $drafts) {}

    public function netPaid(int $orderId): int
    {
        $paid = (int) Payment::query()->where('service_order_id', $orderId)->sum('amount_kobo');
        $reversed = (int) Payment::query()->where('service_order_id', $orderId)
            ->whereIn('id', PaymentReversal::query()->select('payment_id'))->sum('amount_kobo');
        $refunded = (int) Refund::query()->where('service_order_id', $orderId)->sum('amount_kobo');

        return $paid - $reversed - $refunded;
    }

    /**
     * Net paid for many visits in three queries, for lists.
     *
     * @param  list<int>  $orderIds
     * @return array<int, int> Order ID => net paid.
     */
    public function netPaidFor(array $orderIds): array
    {
        if ($orderIds === []) {
            return [];
        }

        $paid = $this->sumBy(Payment::query()->whereIn('service_order_id', $orderIds)->groupBy('service_order_id')
            ->selectRaw('service_order_id, SUM(amount_kobo) AS total')->get());
        $reversed = $this->sumBy(Payment::query()->whereIn('service_order_id', $orderIds)
            ->whereIn('id', PaymentReversal::query()->select('payment_id'))->groupBy('service_order_id')
            ->selectRaw('service_order_id, SUM(amount_kobo) AS total')->get());
        $refunded = $this->sumBy(Refund::query()->whereIn('service_order_id', $orderIds)->groupBy('service_order_id')
            ->selectRaw('service_order_id, SUM(amount_kobo) AS total')->get());
        $net = [];

        foreach ($orderIds as $id) {
            $net[$id] = ($paid[$id] ?? 0) - ($reversed[$id] ?? 0) - ($refunded[$id] ?? 0);
        }

        return $net;
    }

    public function currentTotal(ServiceOrder $order): int
    {
        return match ($order->status) {
            OrderStatus::Open => $this->drafts->for($order)->totalKobo(),
            OrderStatus::Finalised => $this->invoiceTotal($order->id),
            OrderStatus::Cancelled => 0,
        };
    }

    public function of(ServiceOrder $order): Balance
    {
        return new Balance($this->currentTotal($order), $this->netPaid($order->id));
    }

    private function invoiceTotal(int $orderId): int
    {
        $invoice = Invoice::query()->live()->where('service_order_id', $orderId)->first();

        if ($invoice === null) {
            return 0;
        }

        return (int) InvoiceRevision::query()->where('invoice_id', $invoice->id)
            ->where('revision_no', $invoice->current_revision_no)->value('total_kobo');
    }

    /**
     * @param  Collection<int, covariant \Illuminate\Database\Eloquent\Model>  $rows
     * @return array<int, int>
     */
    private function sumBy(Collection $rows): array
    {
        $sums = [];

        foreach ($rows as $row) {
            $sums[(int) $row->getAttribute('service_order_id')] = (int) $row->getAttribute('total');
        }

        return $sums;
    }
}
