<?php

namespace App\Domain\Billing\Support;

use Illuminate\Contracts\Database\Query\Builder;

/**
 * Live bills that still have money owed: the current revision's total is
 * more than payments, less reversed payments and refunds, on the visit
 * (SRS §7.6.5). The same rule as the Outstanding report, as a filter for
 * the desk's lists. Read from the tables directly, so Billing does not
 * depend on the Payments module.
 */
final class OwedInvoices
{
    /**
     * Balance owed on an invoice row, in SQL, for a query on `invoices`.
     */
    public const BALANCE_SQL = '(SELECT owed_revision.total_kobo FROM invoice_revisions AS owed_revision
            WHERE owed_revision.invoice_id = invoices.id AND owed_revision.revision_no = invoices.current_revision_no)
        - COALESCE((SELECT SUM(owed_payment.amount_kobo) FROM payments AS owed_payment
            WHERE owed_payment.service_order_id = invoices.service_order_id
            AND NOT EXISTS (SELECT 1 FROM payment_reversals AS owed_reversal WHERE owed_reversal.payment_id = owed_payment.id)), 0)
        + COALESCE((SELECT SUM(owed_refund.amount_kobo) FROM refunds AS owed_refund WHERE owed_refund.service_order_id = invoices.service_order_id), 0)';

    /**
     * Limit a query on `invoices` to live bills with a balance.
     */
    public static function only(Builder $invoices): void
    {
        $invoices->where('invoices.status', '!=', 'voided')->whereRaw(self::BALANCE_SQL.' > 0');
    }
}
