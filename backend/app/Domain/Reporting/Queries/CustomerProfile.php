<?php

namespace App\Domain\Reporting\Queries;

use App\Domain\Billing\Support\OwedInvoices;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The customer page beyond contact details (FR-CUS-010): their figures,
 * what they usually book and who usually serves them, every bill with
 * what was paid and what is owed, and the payments on their visits.
 * Read from the tables, inside one salon.
 */
final class CustomerProfile
{
    /**
     * Visits, spend and balance for one customer.
     *
     * @return array{visits: int, first_visit_at: ?string, last_visit_at: ?string, spent_kobo: int, bills: int, average_bill_kobo: int, owes_kobo: int, owing_bills: int, oldest_owed_day: ?string}
     */
    public function figures(int $businessId, int $customerId): array
    {
        $row = DB::table('customers')->where('business_id', $businessId)->where('id', $customerId)->select([
            DB::raw(CustomerFigures::VISITS.' AS visits'),
            DB::raw(CustomerFigures::FIRST_VISIT.' AS first_visit_at'),
            DB::raw(CustomerFigures::LAST_VISIT.' AS last_visit_at'),
            DB::raw(CustomerFigures::SPENT.' AS spent_kobo'),
            DB::raw(CustomerFigures::OWES.' AS owes_kobo'),
        ])->first();

        $bills = $this->bills($businessId, $customerId);
        $live = array_values(array_filter($bills, fn (array $bill) => $bill['status'] !== 'voided'));
        $owing = array_values(array_filter($live, fn (array $bill) => $bill['balance_kobo'] > 0));
        $spent = (int) ($row->spent_kobo ?? 0);

        return [
            'visits' => (int) ($row->visits ?? 0),
            'first_visit_at' => self::instant($row->first_visit_at ?? null),
            'last_visit_at' => self::instant($row->last_visit_at ?? null),
            'spent_kobo' => $spent,
            'bills' => count($live),
            'average_bill_kobo' => count($live) > 0 ? intdiv($spent, count($live)) : 0,
            'owes_kobo' => (int) ($row->owes_kobo ?? 0),
            'owing_bills' => count($owing),
            'oldest_owed_day' => $owing === [] ? null : min(array_column($owing, 'billed_day')),
        ];
    }

    /**
     * The services booked most often, on visits that were not cancelled.
     *
     * @return list<array{name: string, count: int}>
     */
    public function usuallyBooks(int $businessId, int $customerId, int $limit = 3): array
    {
        return DB::table('order_items')
            ->join('service_orders', 'service_orders.id', '=', 'order_items.service_order_id')
            ->where('service_orders.business_id', $businessId)
            ->where('service_orders.customer_id', $customerId)
            ->where('service_orders.status', '!=', 'cancelled')
            ->where('order_items.type', 'service')
            ->whereIn('order_items.status', ['requested', 'approved'])
            ->groupBy('order_items.catalogue_item_id')
            ->selectRaw('MAX(order_items.name_snapshot) AS name, COUNT(*) AS times')
            ->orderByDesc('times')->orderBy('name')
            ->limit($limit)
            ->get()
            ->map(fn ($row) => ['name' => (string) $row->name, 'count' => (int) $row->times])
            ->values()->all();
    }

    /**
     * The people credited most often with this customer's services.
     *
     * @return list<array{employee_id: int, name: string, job_title: ?string, count: int}>
     */
    public function servedBy(int $businessId, int $customerId, int $limit = 3): array
    {
        return DB::table('execution_contributors')
            ->join('executions', 'executions.id', '=', 'execution_contributors.execution_id')
            ->join('order_items', 'order_items.id', '=', 'executions.order_item_id')
            ->join('service_orders', 'service_orders.id', '=', 'order_items.service_order_id')
            ->join('employee_profiles', 'employee_profiles.id', '=', 'execution_contributors.employee_id')
            ->join('users', 'users.id', '=', 'employee_profiles.user_id')
            ->where('executions.business_id', $businessId)
            ->whereNotNull('executions.active_item_key')
            ->where('service_orders.customer_id', $customerId)
            ->groupBy('execution_contributors.employee_id')
            ->selectRaw('execution_contributors.employee_id, MAX(users.name) AS name, MAX(employee_profiles.job_title) AS job_title, COUNT(*) AS times')
            ->orderByDesc('times')->orderBy('name')
            ->limit($limit)
            ->get()
            ->map(fn ($row) => ['employee_id' => (int) $row->employee_id, 'name' => (string) $row->name, 'job_title' => $row->job_title === null ? null : (string) $row->job_title, 'count' => (int) $row->times])
            ->values()->all();
    }

    /**
     * Every bill, newest first, with what was paid and what is still owed.
     *
     * @return list<array{invoice_id: int, number: string, order_id: int, reference: string, billed_day: string, items: list<string>, total_kobo: int, paid_kobo: int, balance_kobo: int, status: string}>
     */
    public function bills(int $businessId, int $customerId): array
    {
        $rows = DB::table('invoices')
            ->join('service_orders', 'service_orders.id', '=', 'invoices.service_order_id')
            ->join('invoice_revisions as first_revision', function ($join): void {
                $join->on('first_revision.invoice_id', '=', 'invoices.id')->where('first_revision.revision_no', 1);
            })
            ->join('invoice_revisions as current_revision', function ($join): void {
                $join->on('current_revision.invoice_id', '=', 'invoices.id')->whereColumn('current_revision.revision_no', 'invoices.current_revision_no');
            })
            ->where('invoices.business_id', $businessId)
            ->where('service_orders.customer_id', $customerId)
            ->orderByDesc('first_revision.business_day')->orderByDesc('invoices.id')
            ->limit(100)
            ->selectRaw('invoices.id, invoices.number, invoices.current_revision_no, invoices.status, invoices.service_order_id, service_orders.reference,
                first_revision.business_day AS billed_day, current_revision.total_kobo, '.OwedInvoices::BALANCE_SQL.' AS balance')
            ->get();

        $items = DB::table('order_items')->whereIn('service_order_id', $rows->pluck('service_order_id')->all())
            ->whereIn('status', ['requested', 'approved'])->orderBy('id')
            ->get(['service_order_id', 'name_snapshot'])
            ->groupBy('service_order_id');

        return $rows->map(function ($row) use ($items): array {
            $voided = $row->status === 'voided';
            $total = (int) $row->total_kobo;
            $balance = $voided ? 0 : max(0, (int) $row->balance);
            $paid = $total - (int) $row->balance;

            return [
                'invoice_id' => (int) $row->id,
                'number' => $row->current_revision_no > 1 ? "{$row->number}-R{$row->current_revision_no}" : (string) $row->number,
                'order_id' => (int) $row->service_order_id,
                'reference' => (string) $row->reference,
                'billed_day' => (string) $row->billed_day,
                'items' => ($items[$row->service_order_id] ?? collect())->pluck('name_snapshot')->map(fn ($name) => (string) $name)->values()->all(),
                'total_kobo' => $total,
                'paid_kobo' => $paid,
                'balance_kobo' => $balance,
                'status' => $voided ? 'voided' : ($balance === 0 ? 'paid' : ($paid > 0 ? 'partially_paid' : 'unpaid')),
            ];
        })->values()->all();
    }

    /**
     * Payments and refunds on this customer's visits, newest first.
     *
     * @return list<array{kind: string, amount_kobo: int, method: string, at: string, by: string, reference: string, reversed: bool}>
     */
    public function payments(int $businessId, int $customerId, int $limit = 20): array
    {
        $payments = DB::table('payments')
            ->join('service_orders', 'service_orders.id', '=', 'payments.service_order_id')
            ->join('users', 'users.id', '=', 'payments.recorded_by')
            ->where('payments.business_id', $businessId)
            ->where('service_orders.customer_id', $customerId)
            ->orderByDesc('payments.recorded_at')->limit($limit)
            ->selectRaw('payments.amount_kobo, payments.method, payments.recorded_at AS at, users.name AS by_name, service_orders.reference,
                EXISTS (SELECT 1 FROM payment_reversals WHERE payment_reversals.payment_id = payments.id) AS reversed')
            ->get()
            ->map(fn ($row) => ['kind' => 'payment', 'amount_kobo' => (int) $row->amount_kobo, 'method' => (string) $row->method, 'at' => (string) self::instant($row->at), 'by' => (string) $row->by_name, 'reference' => (string) $row->reference, 'reversed' => (bool) $row->reversed]);

        $refunds = DB::table('refunds')
            ->join('service_orders', 'service_orders.id', '=', 'refunds.service_order_id')
            ->join('users', 'users.id', '=', 'refunds.created_by')
            ->where('refunds.business_id', $businessId)
            ->where('service_orders.customer_id', $customerId)
            ->orderByDesc('refunds.created_at')->limit($limit)
            ->selectRaw('refunds.amount_kobo, refunds.method, refunds.created_at AS at, users.name AS by_name, service_orders.reference')
            ->get()
            ->map(fn ($row) => ['kind' => 'refund', 'amount_kobo' => (int) $row->amount_kobo, 'method' => (string) $row->method, 'at' => (string) self::instant($row->at), 'by' => (string) $row->by_name, 'reference' => (string) $row->reference, 'reversed' => false]);

        return $payments->concat($refunds)->sortByDesc('at')->take($limit)->values()->all();
    }

    /**
     * Changes to the customer record, newest first.
     *
     * @return list<array{action: string, at: string, by: ?string, fields: list<string>}>
     */
    public function activity(int $businessId, int $customerId, int $limit = 30): array
    {
        return DB::table('audit_events')
            ->leftJoin('users', 'users.id', '=', 'audit_events.actor_id')
            ->where('audit_events.business_id', $businessId)
            ->where('audit_events.subject_type', 'customer')
            ->where('audit_events.subject_id', $customerId)
            ->orderByDesc('audit_events.id')->limit($limit)
            ->get(['audit_events.action', 'audit_events.created_at', 'audit_events.after', 'users.name'])
            ->map(function ($row): array {
                $after = json_decode((string) $row->after, true);
                $fields = is_array($after) && isset($after['fields']) && is_array($after['fields']) ? array_values(array_map('strval', $after['fields'])) : [];

                return ['action' => (string) $row->action, 'at' => (string) self::instant($row->created_at), 'by' => $row->name === null ? null : (string) $row->name, 'fields' => $fields];
            })->values()->all();
    }

    private static function instant(mixed $value): ?string
    {
        return $value === null ? null : CarbonImmutable::parse((string) $value, 'UTC')->toIso8601String();
    }
}
