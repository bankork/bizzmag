<?php

namespace App\Domain\Documents\Actions;

use App\Domain\Business\Models\Business;
use App\Domain\Documents\Support\BusinessHeader;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\Models\Receipt;
use Barryvdh\DomPDF\Facade\Pdf;

/**
 * The A4 receipt of one payment (FR-RCT-002, FR-RCT-004, FR-RCT-008).
 * Printed from the snapshot taken when the payment was recorded, so it
 * reads the same every time (FR-RCT-006). A part payment is labelled as
 * such (FR-RCT-002), and a reversed payment shows REVERSED (FR-RCT-010).
 * Customer name only, no staff names. Generated on request, never stored.
 */
final class RenderReceiptPdf
{
    public function __construct(private readonly BusinessHeader $header) {}

    public function __invoke(Receipt $receipt): string
    {
        return Pdf::setOption('isFontSubsettingEnabled', true)->loadView('documents.receipt', $this->data($receipt))->setPaper('a4')->output();
    }

    /**
     * Everything the template prints.
     *
     * @return array<string, mixed>
     */
    public function data(Receipt $receipt): array
    {
        $payment = Payment::query()->with('reversal')->findOrFail($receipt->payment_id);
        $business = Business::query()->findOrFail($receipt->business_id);
        $timezone = $business->timezone;

        return [
            'business' => $this->header->for($business, $business->receipt_footer),
            'receipt' => [
                'number' => $receipt->number,
                'date' => $payment->recorded_at->setTimezone($timezone)->format('j F Y, g:i a'),
                'visit' => $receipt->order_reference,
                'invoice' => $receipt->invoice_number,
                'customer' => $receipt->customer_name,
                'part_payment' => $receipt->part_payment,
                'method' => $payment->method->label(),
                'reference' => $payment->external_reference ?? '',
                'amount' => RenderInvoicePdf::naira($payment->amount_kobo),
                'total' => RenderInvoicePdf::naira($receipt->total_kobo),
                'paid' => RenderInvoicePdf::naira($receipt->net_paid_kobo),
                'balance' => RenderInvoicePdf::naira($receipt->balance_kobo),
                'reversed' => $payment->reversal !== null,
                'reversed_on' => $payment->reversal?->created_at->setTimezone($timezone)->format('j F Y'),
            ],
        ];
    }
}
