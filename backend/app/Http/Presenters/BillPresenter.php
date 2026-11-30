<?php

namespace App\Http\Presenters;

use App\Domain\Billing\Calculators\LineBreakdown;
use App\Domain\Billing\Models\ApprovalRequest;
use App\Domain\Billing\Models\ApprovalStatus;
use App\Domain\Billing\Models\Discount;
use App\Domain\Billing\Models\DiscountStatus;
use App\Domain\Billing\Models\FinalisationException;
use App\Domain\Billing\Models\Invoice;
use App\Domain\Billing\Models\InvoiceLine;
use App\Domain\Billing\Models\InvoiceRevision;
use App\Domain\Billing\Queries\Finding;
use App\Domain\Billing\Queries\ReconciliationQuery;
use App\Domain\Billing\Support\DiscountLimits;
use App\Domain\Billing\Support\Draft;
use App\Domain\Billing\Support\DraftInvoice;
use App\Domain\Billing\Support\PaidSoFar;
use App\Domain\Identity\Support\DiscountCap;
use App\Domain\Orders\Models\ServiceOrder;
use App\Models\User;

/**
 * API view of bills: the draft with its problems and discounts, and issued
 * invoices with their revisions (FR-INV-001, FR-INV-004). All amounts come
 * from the server. Only reached with invoice.view, which employees do not
 * have (BR-041).
 */
final class BillPresenter
{
    public function __construct(
        private readonly DraftInvoice $drafts,
        private readonly ReconciliationQuery $reconciliation,
        private readonly DiscountLimits $limits,
        private readonly PaidSoFar $paid,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function preview(ServiceOrder $order, User $viewer): array
    {
        $findings = $this->reconciliation->forOrder($order);
        $invoice = Invoice::query()->live()->where('service_order_id', $order->id)->first();
        $view = [
            'order_id' => $order->id,
            'status' => $order->status->value,
            'findings' => array_map(fn (Finding $finding) => $finding->toArray(), $findings),
            'invoice' => $invoice === null ? null : ['id' => $invoice->id, 'number' => $invoice->number],
        ];

        if (! $order->isOpen()) {
            return $view;
        }

        $draft = $this->drafts->for($order);
        $blocking = ReconciliationQuery::blocking($findings);
        $paid = $this->paid->forOrder($order->id);

        return $view + [
            'can_finalise' => $blocking === [] && $draft->problems === [] && ! $draft->isEmpty(),
            'nothing_to_bill' => $draft->isEmpty(),
            'blocking' => array_map(fn (Finding $finding) => $finding->toArray(), $blocking),
            'breakdown' => $this->breakdown($draft),
            'problems' => $draft->problems,
            'discounts' => $draft->discounts->load(['item', 'applier', 'approver'])->map(fn (Discount $discount) => $this->discount($discount, $this->limits->amountOf($draft, $discount)))->values()->all(),
            'pending_discounts' => $this->pending($order, $viewer),
            'paid_kobo' => $paid,
            'balance_kobo' => max(0, $draft->totalKobo() - $paid),
            'my_discount_cap' => DiscountCap::for($viewer),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function invoice(Invoice $invoice): array
    {
        $invoice->load(['revisions.lines', 'revisions.creator', 'order.customer', 'voider']);
        $current = $invoice->revisions->firstWhere('revision_no', $invoice->current_revision_no);
        $exception = FinalisationException::query()->with('creator')->where('invoice_id', $invoice->id)->latest('id')->first();
        $paid = $invoice->isVoided() ? 0 : $this->paid->forOrder($invoice->service_order_id);

        return $this->summary($invoice, $current) + [
            'void' => $invoice->isVoided() ? [
                'reason' => $invoice->void_reason,
                'by' => $invoice->voider?->name,
                'at' => $invoice->voided_at?->toIso8601String(),
            ] : null,
            'current_revision_no' => $invoice->current_revision_no,
            'revisions' => $invoice->revisions->map(fn (InvoiceRevision $revision) => $this->revision($revision, $invoice))->values()->all(),
            'exception' => $exception === null ? null : [
                'reason' => $exception->reason,
                'by' => $exception->creator->name,
                'at' => $exception->created_at->toIso8601String(),
                'discrepancies' => $exception->discrepancies,
            ],
            'paid_kobo' => $paid,
            'balance_kobo' => $invoice->isVoided() ? 0 : max(0, ($current->total_kobo ?? 0) - $paid),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function summary(Invoice $invoice, ?InvoiceRevision $current): array
    {
        return [
            'id' => $invoice->id,
            'number' => $invoice->number,
            'order' => [
                'id' => $invoice->service_order_id,
                'reference' => $invoice->order->reference,
                'customer_name' => $invoice->order->displayName(),
            ],
            'number_printed' => $invoice->numberFor($current->revision_no ?? 1),
            'status' => $invoice->status->value,
            'business_day' => $current?->business_day,
            'finalised_at' => $invoice->created_at?->toIso8601String(),
            'total_kobo' => $current->total_kobo ?? 0,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function revision(InvoiceRevision $revision, Invoice $invoice): array
    {
        return [
            'revision_no' => $revision->revision_no,
            'business_day' => $revision->business_day,
            'created_at' => $revision->created_at->toIso8601String(),
            'created_by' => $revision->creator->name,
            'reason' => $revision->reason,
            'number_printed' => $invoice->numberFor($revision->revision_no),
            'refund_id' => $revision->refund_id,
            'subtotal_kobo' => $revision->subtotal_kobo,
            'line_discount_kobo' => $revision->line_discount_kobo,
            'invoice_discount_kobo' => $revision->invoice_discount_kobo,
            'invoice_discount' => $revision->invoice_discount_kind === null ? null : ['kind' => $revision->invoice_discount_kind, 'value' => $revision->invoice_discount_value],
            'tax' => ['enabled' => $revision->tax_enabled, 'name' => $revision->tax_name, 'rate_bp' => $revision->tax_rate_bp, 'mode' => $revision->tax_mode->value],
            'tax_kobo' => $revision->tax_kobo,
            'net_kobo' => $revision->net_kobo,
            'total_kobo' => $revision->total_kobo,
            'lines' => $revision->lines->map(fn (InvoiceLine $line) => [
                'order_item_id' => $line->order_item_id,
                'type' => $line->type->value,
                'description' => $line->description,
                'quantity' => $line->quantity,
                'unit_price_kobo' => $line->unit_price_kobo,
                'original_price_kobo' => $line->original_price_kobo,
                'line_value_kobo' => $line->line_value_kobo,
                'line_discount_kobo' => $line->line_discount_kobo,
                'invoice_discount_share_kobo' => $line->invoice_discount_share_kobo,
                'net_kobo' => $line->net_kobo,
                'tax_kobo' => $line->tax_kobo,
                'line_total_kobo' => $line->line_total_kobo,
                'taxable' => $line->taxable,
            ])->values()->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function breakdown(Draft $draft): array
    {
        $view = $draft->breakdown->toArray();
        $view['lines'] = array_map(fn (LineBreakdown $line) => $line->toArray() + ['order_item_id' => $line->key], $draft->breakdown->lines);

        return $view;
    }

    /**
     * @return array<string, mixed>
     */
    private function discount(Discount $discount, ?int $amountKobo): array
    {
        return [
            'id' => $discount->id,
            'order_item_id' => $discount->order_item_id,
            'item_name' => $discount->item?->name_snapshot,
            ...$discount->value(),
            'amount_kobo' => $amountKobo,
            'reason' => $discount->reason,
            'status' => $discount->status->value,
            'applied_by' => $discount->applier->name,
            'approved_by' => $discount->approver?->name,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function pending(ServiceOrder $order, User $viewer): array
    {
        return Discount::query()->with(['item', 'applier', 'approvalRequest'])
            ->where('service_order_id', $order->id)->where('status', DiscountStatus::Pending)
            ->whereHas('approvalRequest', fn ($request) => $request->where('status', ApprovalStatus::Pending))
            ->orderBy('id')->get()
            ->map(fn (Discount $discount) => $this->discount($discount, null) + [
                'approval_request_id' => $discount->approval_request_id,
                'requested_at' => $discount->created_at?->toIso8601String(),
                'mine' => $discount->applied_by === $viewer->id,
            ])->values()->all();
    }

    /**
     * An over-limit discount request for the approvals queue.
     *
     * @return array<string, mixed>
     */
    public function approval(ApprovalRequest $request, Discount $discount, Draft $draft): array
    {
        $candidate = (clone $discount)->forceFill(['status' => DiscountStatus::Active]);
        $priced = $this->drafts->for($request->order, ['replace' => $candidate]);

        return [
            'type' => ApprovalRequest::DISCOUNT,
            'approval_request_id' => $request->id,
            'name' => $discount->item === null ? 'Discount on the whole bill' : 'Discount on '.$discount->item->name_snapshot,
            ...$discount->value(),
            'amount_kobo' => $this->limits->amountOf($priced, $candidate),
            'total_now_kobo' => $draft->totalKobo(),
            'total_after_kobo' => $priced->totalKobo(),
            'note' => $discount->reason,
            'requested_by' => ['id' => $request->requested_by, 'name' => $request->requester->name],
            'requested_at' => $request->created_at?->toIso8601String(),
            'order' => ['id' => $request->service_order_id, 'reference' => $request->order->reference, 'customer_name' => $request->order->displayName()],
        ];
    }
}
