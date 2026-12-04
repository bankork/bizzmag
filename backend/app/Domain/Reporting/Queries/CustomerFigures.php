<?php

namespace App\Domain\Reporting\Queries;

use App\Domain\Billing\Support\OwedInvoices;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * What each customer has done with the salon: visits that were not
 * cancelled, the last and first of them, what live bills came to less
 * refunds, and what is still owed on them (the same balance rule as the
 * Outstanding report). As SQL on a query over `customers`, so the list can
 * filter and sort on them, and as one profile for the customer page.
 */
final class CustomerFigures
{
    public const VISITS = "(SELECT COUNT(*) FROM service_orders AS cf_visit WHERE cf_visit.customer_id = customers.id AND cf_visit.status != 'cancelled')";

    public const LAST_VISIT = "(SELECT MAX(cf_last.opened_at) FROM service_orders AS cf_last WHERE cf_last.customer_id = customers.id AND cf_last.status != 'cancelled')";

    public const FIRST_VISIT = "(SELECT MIN(cf_first.opened_at) FROM service_orders AS cf_first WHERE cf_first.customer_id = customers.id AND cf_first.status != 'cancelled')";

    public const SPENT = "(COALESCE((SELECT SUM(cf_revision.total_kobo) FROM invoices AS cf_invoice
            JOIN service_orders AS cf_billed ON cf_billed.id = cf_invoice.service_order_id
            JOIN invoice_revisions AS cf_revision ON cf_revision.invoice_id = cf_invoice.id AND cf_revision.revision_no = cf_invoice.current_revision_no
            WHERE cf_billed.customer_id = customers.id AND cf_invoice.status != 'voided'), 0)
        - COALESCE((SELECT SUM(cf_refund.amount_kobo) FROM refunds AS cf_refund
            JOIN service_orders AS cf_refunded ON cf_refunded.id = cf_refund.service_order_id
            WHERE cf_refunded.customer_id = customers.id), 0))";

    public const OWES = '(COALESCE((SELECT SUM(GREATEST('.OwedInvoices::BALANCE_SQL.", 0)) FROM invoices
            JOIN service_orders AS cf_owed ON cf_owed.id = invoices.service_order_id
            WHERE cf_owed.customer_id = customers.id AND invoices.status != 'voided'), 0))";

    public const SEGMENTS = ['all', 'regular', 'new', 'owing', 'removed'];

    public const SORTS = ['recent', 'name', 'spent', 'balance', 'visits'];

    /** Six visits or more makes a regular. */
    public const REGULAR_VISITS = 6;

    /**
     * Adds the figures as columns to a query on `customers`.
     */
    public static function select(Builder $customers): void
    {
        $customers->addSelect([
            DB::raw(self::VISITS.' AS visits'),
            DB::raw(self::LAST_VISIT.' AS last_visit_at'),
            DB::raw(self::SPENT.' AS spent_kobo'),
            DB::raw(self::OWES.' AS owes_kobo'),
        ]);
    }

    /**
     * Keeps one segment: a balance first, then regulars and first-timers.
     */
    public static function segment(Builder $customers, string $segment): void
    {
        match ($segment) {
            'removed' => $customers->whereNotNull('customers.anonymised_at'),
            'owing' => $customers->whereNull('customers.anonymised_at')->whereRaw(self::OWES.' > 0'),
            'regular' => $customers->whereNull('customers.anonymised_at')->whereRaw(self::OWES.' = 0')->whereRaw(self::VISITS.' >= ?', [self::REGULAR_VISITS]),
            'new' => $customers->whereNull('customers.anonymised_at')->whereRaw(self::OWES.' = 0')->whereRaw(self::VISITS.' <= 1'),
            default => $customers->whereNull('customers.anonymised_at'),
        };
    }

    public static function sort(Builder $customers, string $sort): void
    {
        match ($sort) {
            'recent' => $customers->orderByRaw(self::LAST_VISIT.' IS NULL')->orderByRaw(self::LAST_VISIT.' DESC'),
            'spent' => $customers->orderByRaw(self::SPENT.' DESC'),
            'balance' => $customers->orderByRaw(self::OWES.' DESC'),
            'visits' => $customers->orderByRaw(self::VISITS.' DESC'),
            default => null,
        };

        $customers->orderBy('customers.name')->orderBy('customers.id');
    }

    /**
     * How many customers are in each segment, and the figures above the list.
     *
     * @param  Builder  $customers  A query on the salon's `customers`.
     * @return array{counts: array<string, int>, summary: array{customers: int, added_this_month: int, regulars: int, first_visit_this_month: int, owed_kobo: int, owing: int}}
     */
    public static function overview(Builder $customers, string $monthStartsAt): array
    {
        $rows = (clone $customers)->select([
            DB::raw('customers.anonymised_at IS NULL AS live'),
            DB::raw(self::VISITS.' AS visits'),
            DB::raw(self::OWES.' AS owes'),
            DB::raw(self::FIRST_VISIT.' AS first_visit'),
            'customers.created_at',
        ]);

        $total = DB::query()->fromSub($rows, 'c')->selectRaw('
            COALESCE(SUM(live), 0) AS everyone,
            COALESCE(SUM(live AND owes > 0), 0) AS owing,
            COALESCE(SUM(live AND owes = 0 AND visits >= ?), 0) AS regular,
            COALESCE(SUM(live AND owes = 0 AND visits <= 1), 0) AS fresh,
            COALESCE(SUM(NOT live), 0) AS removed,
            COALESCE(SUM(CASE WHEN live THEN owes ELSE 0 END), 0) AS owed_kobo,
            COALESCE(SUM(live AND visits >= ?), 0) AS regulars,
            COALESCE(SUM(live AND first_visit >= ?), 0) AS first_visit_this_month,
            COALESCE(SUM(live AND created_at >= ?), 0) AS added_this_month', [self::REGULAR_VISITS, self::REGULAR_VISITS, $monthStartsAt, $monthStartsAt])->first();

        return [
            'counts' => [
                'all' => (int) $total->everyone,
                'regular' => (int) $total->regular,
                'new' => (int) $total->fresh,
                'owing' => (int) $total->owing,
                'removed' => (int) $total->removed,
            ],
            'summary' => [
                'customers' => (int) $total->everyone,
                'added_this_month' => (int) $total->added_this_month,
                'regulars' => (int) $total->regulars,
                'first_visit_this_month' => (int) $total->first_visit_this_month,
                'owed_kobo' => (int) $total->owed_kobo,
                'owing' => (int) $total->owing,
            ],
        ];
    }
}
