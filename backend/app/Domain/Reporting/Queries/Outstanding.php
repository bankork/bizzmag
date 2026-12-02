<?php

namespace App\Domain\Reporting\Queries;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * What customers still owe on live bills (FR-DASH-003): each invoice with a
 * balance, oldest first, and the balances by age since the bill. Part
 * payments on visits not billed yet are not debts and are left out.
 */
final class Outstanding
{
    public const AGES = ['0-7' => [0, 7], '8-30' => [8, 30], '31-60' => [31, 60], '61+' => [61, PHP_INT_MAX]];

    /**
     * @return list<array{invoice_id: int, number: string, order_id: int, reference: string, customer_name: string, billed_day: string, total_kobo: int, paid_kobo: int, balance_kobo: int, age_days: int}>
     */
    public function invoices(int $businessId, string $today): array
    {
        $paid = DB::table('payments')->where('payments.business_id', $businessId)
            ->leftJoin('payment_reversals', 'payment_reversals.payment_id', '=', 'payments.id')
            ->whereNull('payment_reversals.id')
            ->groupBy('payments.service_order_id')->selectRaw('payments.service_order_id AS order_id, SUM(payments.amount_kobo) AS total');
        $refunded = DB::table('refunds')->where('business_id', $businessId)->groupBy('service_order_id')->selectRaw('service_order_id AS order_id, SUM(amount_kobo) AS total');

        $rows = DB::table('invoices')
            ->join('invoice_revisions as first_revision', function ($join): void {
                $join->on('first_revision.invoice_id', '=', 'invoices.id')->where('first_revision.revision_no', 1);
            })
            ->join('invoice_revisions as current_revision', function ($join): void {
                $join->on('current_revision.invoice_id', '=', 'invoices.id')->whereColumn('current_revision.revision_no', 'invoices.current_revision_no');
            })
            ->join('service_orders', 'service_orders.id', '=', 'invoices.service_order_id')
            ->leftJoin('customers', 'customers.id', '=', 'service_orders.customer_id')
            ->leftJoinSub($paid, 'paid', 'paid.order_id', '=', 'invoices.service_order_id')
            ->leftJoinSub($refunded, 'refunded', 'refunded.order_id', '=', 'invoices.service_order_id')
            ->where('invoices.business_id', $businessId)
            ->where('invoices.status', '!=', 'voided')
            ->whereRaw('current_revision.total_kobo - COALESCE(paid.total, 0) + COALESCE(refunded.total, 0) > 0')
            ->orderBy('first_revision.business_day')->orderBy('invoices.id')
            ->selectRaw('invoices.id, invoices.number, invoices.current_revision_no, invoices.service_order_id, service_orders.reference, customers.name AS customer_name, service_orders.guest_name,
                first_revision.business_day AS billed_day, current_revision.total_kobo, COALESCE(paid.total, 0) - COALESCE(refunded.total, 0) AS paid_kobo')
            ->get();

        $day = CarbonImmutable::parse($today);

        return $rows->map(fn ($row) => [
            'invoice_id' => (int) $row->id,
            'number' => $row->current_revision_no > 1 ? "{$row->number}-R{$row->current_revision_no}" : (string) $row->number,
            'order_id' => (int) $row->service_order_id,
            'reference' => (string) $row->reference,
            'customer_name' => (string) ($row->customer_name ?? $row->guest_name ?? 'Guest'),
            'billed_day' => (string) $row->billed_day,
            'total_kobo' => (int) $row->total_kobo,
            'paid_kobo' => (int) $row->paid_kobo,
            'balance_kobo' => (int) $row->total_kobo - (int) $row->paid_kobo,
            'age_days' => (int) CarbonImmutable::parse((string) $row->billed_day)->diffInDays($day),
        ])->values()->all();
    }

    /**
     * @param  list<array{balance_kobo: int, age_days: int}>  $invoices
     * @return array{total_kobo: int, invoices: int, by_age: list<array{age: string, balance_kobo: int, invoices: int}>}
     */
    public static function summary(array $invoices): array
    {
        $ages = [];

        foreach (self::AGES as $label => [$min, $max]) {
            $within = array_filter($invoices, fn (array $invoice) => $invoice['age_days'] >= $min && $invoice['age_days'] <= $max);
            $ages[] = ['age' => $label, 'balance_kobo' => array_sum(array_column($within, 'balance_kobo')), 'invoices' => count($within)];
        }

        return ['total_kobo' => array_sum(array_column($invoices, 'balance_kobo')), 'invoices' => count($invoices), 'by_age' => $ages];
    }
}
