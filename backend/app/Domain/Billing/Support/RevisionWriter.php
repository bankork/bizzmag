<?php

namespace App\Domain\Billing\Support;

use App\Domain\Billing\Calculators\LineBreakdown;
use App\Domain\Billing\Models\Invoice;
use App\Domain\Billing\Models\InvoiceLine;
use App\Domain\Billing\Models\InvoiceRevision;
use App\Domain\Orders\Models\OrderItem;
use App\Models\User;

/**
 * Writes one revision of an invoice and its lines from a priced draft
 * (SRS §7.6.8). Finalisation writes revision 1 and amendments the next
 * ones, through this one path, so both store exactly the same figures.
 * Revisions and lines are never changed afterwards (FR-INV-008).
 */
final class RevisionWriter
{
    /**
     * @param  array{reason?: ?string, change_set?: ?array<string, mixed>, refund_id?: ?int}  $extra
     */
    public function write(Invoice $invoice, int $revisionNo, Draft $draft, User $actor, string $businessDay, array $extra = []): InvoiceRevision
    {
        $breakdown = $draft->breakdown;
        $invoiceDiscount = $draft->invoiceDiscount();

        $revision = InvoiceRevision::query()->create([
            'invoice_id' => $invoice->id,
            'revision_no' => $revisionNo,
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
            'reason' => $extra['reason'] ?? null,
            'change_set' => $extra['change_set'] ?? null,
            'refund_id' => $extra['refund_id'] ?? null,
            'created_by' => $actor->id,
            'business_day' => $businessDay,
        ]);

        $items = $draft->items->keyBy('id');

        foreach ($breakdown->lines as $position => $line) {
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

        return $revision;
    }
}
