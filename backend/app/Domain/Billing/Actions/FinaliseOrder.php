<?php

namespace App\Domain\Billing\Actions;

use App\Domain\Billing\Calculators\LineBreakdown;
use App\Domain\Billing\Events\InvoiceRevisionCreated;
use App\Domain\Billing\Exceptions\DiscountTooLarge;
use App\Domain\Billing\Exceptions\FinalisationBlocked;
use App\Domain\Billing\Exceptions\NothingToBill;
use App\Domain\Billing\Exceptions\PaidExceedsTotal;
use App\Domain\Billing\Exceptions\TotalChanged;
use App\Domain\Billing\Models\FinalisationException;
use App\Domain\Billing\Models\Invoice;
use App\Domain\Billing\Models\InvoiceLine;
use App\Domain\Billing\Models\InvoiceRevision;
use App\Domain\Billing\Models\InvoiceStatus;
use App\Domain\Billing\Queries\Finding;
use App\Domain\Billing\Queries\ReconciliationQuery;
use App\Domain\Billing\Support\DiscountBook;
use App\Domain\Billing\Support\Draft;
use App\Domain\Billing\Support\DraftInvoice;
use App\Domain\Billing\Support\PaidSoFar;
use App\Domain\Business\Models\Business;
use App\Domain\Business\Settings\BusinessSettings;
use App\Domain\Business\Settings\NumberFormat;
use App\Domain\Orders\Exceptions\OrderNotOpen;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Orders\Models\OrderStatus;
use App\Domain\Orders\Models\ServiceOrder;
use App\Domain\Orders\Support\EloquentOrderLock;
use App\Domain\Shared\Audit\AuditEntry;
use App\Domain\Shared\Audit\AuditRecorder;
use App\Domain\Shared\Exceptions\AccessDenied;
use App\Domain\Shared\Sequences\Sequence;
use App\Domain\Shared\Time\BusinessDay;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Turns an open visit into a locked invoice (FR-INV-005, SRS §6.1).
 *
 * Lock order: the visit, then the invoice sequence (§7.7.1). Every check
 * runs after the lock, so a second finalisation waits and then finds the
 * visit already billed. UNIQUE(service_order_id) on invoices is the
 * database's backstop.
 *
 * In one transaction: invoice number, revision 1 with the tax setting,
 * the lines, the visit marked Finalised with its business day and the end
 * of the late window, pending discount requests withdrawn, a finalisation
 * exception when the gate was overridden, the audit event, and the staff
 * credit (through InvoiceRevisionCreated, handled synchronously).
 */
final class FinaliseOrder
{
    public const SEQUENCE_KEY = 'invoice';

    public function __construct(
        private readonly EloquentOrderLock $orders,
        private readonly ReconciliationQuery $reconciliation,
        private readonly DraftInvoice $drafts,
        private readonly DiscountBook $discounts,
        private readonly PaidSoFar $paid,
        private readonly Sequence $sequence,
        private readonly BusinessSettings $settings,
        private readonly AuditRecorder $audit,
    ) {}

    /**
     * @param  int  $displayedTotalKobo  The total the person saw on screen.
     * @param  string|null  $exceptionReason  Given only when finalising with an exception.
     */
    public function __invoke(User $actor, ServiceOrder $order, int $displayedTotalKobo, ?string $exceptionReason = null): Invoice
    {
        $withException = $exceptionReason !== null;

        if ($withException && ! $actor->checkPermissionTo('invoice.finalise_with_exception')) {
            throw AccessDenied::missing('invoice.finalise_with_exception');
        }

        return DB::transaction(function () use ($actor, $order, $displayedTotalKobo, $exceptionReason, $withException): Invoice {
            $order = $this->orders->lock($order->id);

            if (! $order->isOpen()) {
                throw new OrderNotOpen('This visit has already been billed or cancelled.');
            }

            $blocking = ReconciliationQuery::blocking($this->reconciliation->forOrder($order));

            if ($blocking !== [] && ! $withException) {
                throw new FinalisationBlocked(context: ['discrepancies' => array_map(fn (Finding $finding) => $finding->toArray(), $blocking)]);
            }

            $draft = $this->drafts->for($order);

            if ($draft->isEmpty()) {
                throw new NothingToBill;
            }

            if ($draft->problems !== []) {
                throw new DiscountTooLarge(context: ['problems' => $draft->problems]);
            }

            if ($draft->totalKobo() !== $displayedTotalKobo) {
                throw new TotalChanged(context: ['breakdown' => $draft->breakdown->toArray()]);
            }

            if ($this->paid->forOrder($order->id) > $draft->totalKobo()) {
                throw new PaidExceedsTotal;
            }

            $business = Business::query()->findOrFail($order->business_id);
            $now = CarbonImmutable::now();
            $local = $now->setTimezone($business->timezone);
            $businessDay = (string) BusinessDay::fromInstant($now, $business->timezone);

            $invoice = Invoice::query()->create([
                'service_order_id' => $order->id,
                'number' => $this->number($business->id, $local),
                'current_revision_no' => 1,
                'status' => InvoiceStatus::Finalised,
            ]);

            $revision = $this->revision($invoice, $draft, $actor, $businessDay);
            $this->lines($revision, $draft);

            $order->forceFill([
                'status' => OrderStatus::Finalised,
                'finalised_at' => $now,
                'finalised_business_day' => $businessDay,
                'late_window_ends_at' => $now->addHours($this->settings->integer('windows.late_submission_hours')),
            ])->save();

            $withdrawn = $this->discounts->withdrawPending($order->id, null, 'The visit was billed', allScopes: true);

            if ($withException) {
                FinalisationException::query()->create([
                    'service_order_id' => $order->id,
                    'invoice_id' => $invoice->id,
                    'reason' => $exceptionReason,
                    'discrepancies' => array_map(fn (Finding $finding) => $finding->snapshot(), $blocking),
                    'created_by' => $actor->id,
                ]);
            }

            $this->audit->record(new AuditEntry($withException ? 'invoice.finalised_with_exception' : 'invoice.finalised', 'invoice', $invoice->id, after: [
                'number' => $invoice->number,
                'total_kobo' => $revision->total_kobo,
                'tax' => ['enabled' => $revision->tax_enabled, 'name' => $revision->tax_name, 'rate_bp' => $revision->tax_rate_bp, 'mode' => $revision->tax_mode->value],
                'lines' => $draft->items->count(),
                'discrepancies' => array_map(fn (Finding $finding) => $finding->code->value, $blocking),
                'withdrawn_discount_requests' => $withdrawn,
            ], reason: $exceptionReason, actorId: $actor->id, orderId: $order->id));

            InvoiceRevisionCreated::dispatch($revision->id);

            return $invoice;
        }, 3);
    }

    private function number(int $businessId, CarbonImmutable $local): string
    {
        $format = (string) $this->settings->get('numbering.invoice');
        $sequence = $this->sequence->next(self::SEQUENCE_KEY, NumberFormat::period($format, $local), $businessId);

        return NumberFormat::render($format, $local, $sequence);
    }

    private function revision(Invoice $invoice, Draft $draft, User $actor, string $businessDay): InvoiceRevision
    {
        $breakdown = $draft->breakdown;
        $invoiceDiscount = $draft->invoiceDiscount();

        return InvoiceRevision::query()->create([
            'invoice_id' => $invoice->id,
            'revision_no' => 1,
            'subtotal_kobo' => $breakdown->subtotalKobo,
            'line_discount_kobo' => $breakdown->lineDiscountTotalKobo,
            'invoice_discount_kobo' => $breakdown->invoiceDiscountKobo,
            'invoice_discount_kind' => $invoiceDiscount?->kind->value,
            'invoice_discount_value' => $invoiceDiscount?->value()['value'],
            'tax_kobo' => $breakdown->taxKobo,
            'net_kobo' => $breakdown->netTotalKobo,
            'total_kobo' => $breakdown->totalKobo,
            'tax_enabled' => $breakdown->tax->enabled,
            'tax_name' => $breakdown->tax->enabled ? $breakdown->tax->name : '',
            'tax_rate_bp' => $breakdown->tax->rateBasisPoints,
            'tax_mode' => $breakdown->tax->mode,
            'created_by' => $actor->id,
            'business_day' => $businessDay,
        ]);
    }

    private function lines(InvoiceRevision $revision, Draft $draft): void
    {
        $items = $draft->items->keyBy('id');

        foreach ($draft->breakdown->lines as $position => $line) {
            /** @var LineBreakdown $line */
            /** @var OrderItem $item */
            $item = $items->get($line->key);

            InvoiceLine::query()->create([
                'invoice_revision_id' => $revision->id,
                'order_item_id' => $item->id,
                'position' => $position + 1,
                'type' => $line->type,
                'description' => $line->description,
                'quantity' => $line->quantity,
                'unit_price_kobo' => $line->unitPriceKobo,
                'original_price_kobo' => $item->override_price_kobo !== null ? $item->unit_price_kobo : null,
                'line_value_kobo' => $line->lineValueKobo,
                'line_discount_kobo' => $line->lineDiscountKobo,
                'invoice_discount_share_kobo' => $line->invoiceDiscountShareKobo,
                'net_kobo' => $line->netKobo,
                'tax_kobo' => $line->taxKobo,
                'line_total_kobo' => $line->lineTotalKobo,
                'taxable' => $line->taxable,
            ]);
        }
    }
}
