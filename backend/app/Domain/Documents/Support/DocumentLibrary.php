<?php

namespace App\Domain\Documents\Support;

use App\Domain\Billing\Models\Invoice;
use App\Domain\Documents\Actions\RenderInvoicePdf;
use App\Domain\Documents\Actions\RenderReceiptPdf;
use App\Domain\Documents\Models\DocumentType;
use App\Domain\Orders\Models\ServiceOrder;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\Models\Receipt;
use App\Domain\Shared\Exceptions\RecordNotFound;

/**
 * Finds an invoice or receipt in the current business and renders it.
 * Sharing, email and the public link all go through here, so each only
 * ever reaches the one document it names.
 */
final class DocumentLibrary
{
    public function __construct(
        private readonly RenderInvoicePdf $invoices,
        private readonly RenderReceiptPdf $receipts,
    ) {}

    public function find(DocumentType $type, int $id): Invoice|Receipt
    {
        $document = match ($type) {
            DocumentType::Invoice => Invoice::query()->whereKey($id)->first(),
            DocumentType::Receipt => Receipt::query()->whereKey($id)->first(),
        };

        return $document ?? throw new RecordNotFound;
    }

    public function orderOf(Invoice|Receipt $document): ServiceOrder
    {
        $orderId = $document instanceof Invoice
            ? $document->service_order_id
            : Payment::query()->whereKey($document->payment_id)->value('service_order_id');

        return ServiceOrder::query()->with('customer')->findOrFail($orderId);
    }

    public function pdf(Invoice|Receipt $document): string
    {
        return $document instanceof Invoice ? ($this->invoices)($document) : ($this->receipts)($document);
    }

    /**
     * A safe file name such as INV-2026-00014-R2.pdf.
     */
    public function filename(Invoice|Receipt $document): string
    {
        $number = $document instanceof Invoice ? $document->numberFor($document->current_revision_no) : $document->number;

        return preg_replace('/[^A-Za-z0-9\-_.]/', '-', $number).'.pdf';
    }

    public function title(Invoice|Receipt $document): string
    {
        return $document instanceof Invoice
            ? 'Invoice '.$document->numberFor($document->current_revision_no)
            : 'Receipt '.$document->number;
    }
}
