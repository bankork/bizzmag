<?php

namespace App\Domain\Documents\Actions;

use App\Domain\Billing\Models\Invoice;
use App\Domain\Billing\Models\InvoiceRevision;
use App\Domain\Billing\Support\PaidSoFar;
use App\Domain\Business\Models\Business;
use App\Domain\Documents\Support\BusinessHeader;
use App\Domain\Orders\Models\ServiceOrder;
use App\Domain\Shared\Tax\TaxMode;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;

/**
 * The A4 invoice (FR-INV-004, FR-INV-010, FR-RCT-008). Generated on
 * request and never stored. Shows the customer's name only and no staff
 * names (P4 Q4). Blade escapes everything it prints. Any revision can be
 * printed; a voided invoice carries a VOIDED stamp and owes nothing.
 */
final class RenderInvoicePdf
{
    public function __construct(
        private readonly PaidSoFar $paid,
        private readonly BusinessHeader $header,
    ) {}

    public function __invoke(Invoice $invoice, ?int $revisionNo = null): string
    {
        // Only the characters used are embedded, which keeps the file small
        // enough to share on WhatsApp.
        return Pdf::setOption('isFontSubsettingEnabled', true)->loadView('documents.invoice', $this->data($invoice, $revisionNo))->setPaper('a4')->output();
    }

    /**
     * Everything the template prints.
     *
     * @return array<string, mixed>
     */
    public function data(Invoice $invoice, ?int $revisionNo = null): array
    {
        /** @var InvoiceRevision $revision */
        $revision = InvoiceRevision::query()->with('lines')->where('invoice_id', $invoice->id)
            ->where('revision_no', $revisionNo ?? $invoice->current_revision_no)->firstOrFail();
        $order = ServiceOrder::query()->with('customer')->findOrFail($invoice->service_order_id);
        $business = Business::query()->findOrFail($invoice->business_id);
        $paid = $invoice->isVoided() ? 0 : $this->paid->forOrder($order->id);

        return [
            'business' => $this->header->for($business, $business->invoice_footer),
            'invoice' => [
                'voided' => $invoice->isVoided(),
                'number' => $invoice->numberFor($revision->revision_no),
                'date' => CarbonImmutable::parse($revision->business_day)->format('j F Y'),
                'visit' => $order->reference,
                'customer' => $order->displayName(),
            ],
            'lines' => $revision->lines->map(fn ($line) => [
                'description' => $line->description,
                'quantity' => $line->quantity,
                'unit' => self::naira($line->unit_price_kobo),
                'discount' => $line->line_discount_kobo > 0 ? self::naira($line->line_discount_kobo) : '',
                'amount' => self::naira($line->line_value_kobo - $line->line_discount_kobo),
            ])->all(),
            'totals' => [
                'subtotal' => self::naira($revision->subtotal_kobo),
                'line_discounts' => $revision->line_discount_kobo > 0 ? self::naira($revision->line_discount_kobo) : null,
                'invoice_discount' => $revision->invoice_discount_kobo > 0 ? self::naira($revision->invoice_discount_kobo) : null,
                'invoice_discount_label' => $revision->invoice_discount_kind === 'percent'
                    ? 'Discount on the bill ('.self::percent((int) $revision->invoice_discount_value).')'
                    : 'Discount on the bill',
                'tax' => $revision->tax_enabled && $revision->tax_kobo > 0 ? self::naira($revision->tax_kobo) : null,
                'tax_label' => $revision->tax_name.' '.self::percent($revision->tax_rate_bp).($revision->tax_mode === TaxMode::Inclusive ? ' (included in prices)' : ''),
                'total' => self::naira($revision->total_kobo),
                'paid' => self::naira($paid),
                'balance' => self::naira($invoice->isVoided() ? 0 : max(0, $revision->total_kobo - $paid)),
            ],
        ];
    }

    public static function naira(int $kobo): string
    {
        return '₦'.number_format(intdiv($kobo, 100)).'.'.str_pad((string) ($kobo % 100), 2, '0', STR_PAD_LEFT);
    }

    public static function percent(int $basisPoints): string
    {
        $whole = intdiv($basisPoints, 100);
        $fraction = rtrim(str_pad((string) ($basisPoints % 100), 2, '0', STR_PAD_LEFT), '0');

        return $whole.($fraction === '' ? '' : '.'.$fraction).'%';
    }
}
