<?php

namespace App\Domain\Reporting\Queries;

use App\Domain\Reporting\Support\Period;

/**
 * Discounts and tax on the bills of the period (FR-DASH-014), from each
 * live invoice's current revision, on the same rows as billed revenue.
 */
final class DiscountsAndTax
{
    public function __construct(private readonly Money $money) {}

    /**
     * @return array{invoices: int, subtotal_kobo: int, line_discount_kobo: int, bill_discount_kobo: int, discount_kobo: int, invoices_with_discount: int, tax_kobo: int, total_kobo: int}
     */
    public function for(int $businessId, Period $period): array
    {
        $row = $this->money->billedInvoices($businessId, $period)->selectRaw('COUNT(*) AS invoices,
            COALESCE(SUM(current_revision.subtotal_kobo), 0) AS subtotal,
            COALESCE(SUM(current_revision.line_discount_kobo), 0) AS line_discount,
            COALESCE(SUM(current_revision.invoice_discount_kobo), 0) AS bill_discount,
            COALESCE(SUM(CASE WHEN current_revision.line_discount_kobo + current_revision.invoice_discount_kobo > 0 THEN 1 ELSE 0 END), 0) AS discounted,
            COALESCE(SUM(current_revision.tax_kobo), 0) AS tax,
            COALESCE(SUM(current_revision.total_kobo), 0) AS total')->first();

        return [
            'invoices' => (int) ($row->invoices ?? 0),
            'subtotal_kobo' => (int) ($row->subtotal ?? 0),
            'line_discount_kobo' => (int) ($row->line_discount ?? 0),
            'bill_discount_kobo' => (int) ($row->bill_discount ?? 0),
            'discount_kobo' => (int) ($row->line_discount ?? 0) + (int) ($row->bill_discount ?? 0),
            'invoices_with_discount' => (int) ($row->discounted ?? 0),
            'tax_kobo' => (int) ($row->tax ?? 0),
            'total_kobo' => (int) ($row->total ?? 0),
        ];
    }
}
