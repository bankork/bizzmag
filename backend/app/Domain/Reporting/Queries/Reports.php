<?php

namespace App\Domain\Reporting\Queries;

use App\Domain\Business\Settings\BusinessSettings;
use App\Domain\Payments\Models\PaymentMethod;
use App\Domain\Reporting\Support\Period;
use App\Domain\Reporting\Support\Report;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * The financial reports (roadmap P6 task 3): revenue by day, payments by
 * method, outstanding balances, transfer exceptions, and discounts and tax.
 * Each is built from the same queries as the dashboard (FR-DASH-010).
 */
final class Reports
{
    public const NAMES = ['revenue', 'payments', 'outstanding', 'transfers', 'discounts-tax'];

    public function __construct(
        private readonly Money $money,
        private readonly Outstanding $outstanding,
        private readonly TransferExceptions $transfers,
        private readonly BusinessSettings $settings,
    ) {}

    public function build(string $name, int $businessId, Period $period, string $today): Report
    {
        return match ($name) {
            'revenue' => $this->revenue($businessId, $period),
            'payments' => $this->payments($businessId, $period),
            'outstanding' => $this->outstandingBalances($businessId, $period, $today),
            'transfers' => $this->transferExceptions($businessId, $period, $today),
            'discounts-tax' => $this->discountsAndTax($businessId, $period),
            default => throw new InvalidArgumentException("Unknown report {$name}."),
        };
    }

    private function revenue(int $businessId, Period $period): Report
    {
        $billed = $this->money->billedByDay($businessId, $period);
        $collected = $this->money->collectedByDay($businessId, $period);
        $rows = [];

        for ($day = CarbonImmutable::parse($period->to); $day->toDateString() >= $period->from; $day = $day->subDay()) {
            $date = $day->toDateString();
            $rows[] = [
                'day' => $date,
                'invoices' => $billed[$date]['invoices'] ?? 0,
                'billed_kobo' => $billed[$date]['billed_kobo'] ?? 0,
                'collected_kobo' => $collected[$date] ?? 0,
            ];
        }

        return Report::make('revenue', 'Revenue by day', $period, [
            ['key' => 'day', 'label' => 'Day', 'kind' => 'date'],
            ['key' => 'invoices', 'label' => 'Bills', 'kind' => 'number'],
            ['key' => 'billed_kobo', 'label' => 'Billed', 'kind' => 'money'],
            ['key' => 'collected_kobo', 'label' => 'Collected', 'kind' => 'money'],
        ], $rows);
    }

    private function payments(int $businessId, Period $period): Report
    {
        $rows = [];

        foreach ($this->money->byMethod($businessId, $period) as $method => $row) {
            $rows[] = ['method' => PaymentMethod::from($method)->label()] + $row;
        }

        return Report::make('payments', 'Payments by method', $period, [
            ['key' => 'method', 'label' => 'Method', 'kind' => 'text'],
            ['key' => 'payments', 'label' => 'Payments', 'kind' => 'number'],
            ['key' => 'received_kobo', 'label' => 'Received', 'kind' => 'money'],
            ['key' => 'reversed_kobo', 'label' => 'Reversed', 'kind' => 'money'],
            ['key' => 'refunded_kobo', 'label' => 'Refunded', 'kind' => 'money'],
            ['key' => 'collected_kobo', 'label' => 'Collected', 'kind' => 'money'],
        ], $rows);
    }

    private function outstandingBalances(int $businessId, Period $period, string $today): Report
    {
        $rows = array_map(fn (array $invoice) => [
            'number' => $invoice['number'],
            'reference' => $invoice['reference'],
            'customer_name' => $invoice['customer_name'],
            'billed_day' => $invoice['billed_day'],
            'age_days' => $invoice['age_days'],
            'total_kobo' => $invoice['total_kobo'],
            'paid_kobo' => $invoice['paid_kobo'],
            'balance_kobo' => $invoice['balance_kobo'],
            'order_id' => $invoice['order_id'],
        ], $this->outstanding->invoices($businessId, $today));

        return Report::make('outstanding', 'Outstanding balances today', $period, [
            ['key' => 'number', 'label' => 'Invoice', 'kind' => 'text'],
            ['key' => 'reference', 'label' => 'Visit', 'kind' => 'text'],
            ['key' => 'customer_name', 'label' => 'Customer', 'kind' => 'text'],
            ['key' => 'billed_day', 'label' => 'Billed on', 'kind' => 'date'],
            ['key' => 'age_days', 'label' => 'Days owed', 'kind' => 'text'],
            ['key' => 'total_kobo', 'label' => 'Total', 'kind' => 'money'],
            ['key' => 'paid_kobo', 'label' => 'Paid', 'kind' => 'money'],
            ['key' => 'balance_kobo', 'label' => 'Balance', 'kind' => 'money'],
        ], $rows);
    }

    private function transferExceptions(int $businessId, Period $period, string $today): Report
    {
        $report = $this->transfers->for($businessId, $period, $today, (int) $this->settings->get('windows.transfer_alert_days'));
        $rows = [];

        foreach ($report['unverified'] as $row) {
            $rows[] = ['kind' => 'Not confirmed after '.$row['days_waiting'].' days', 'reason' => null] + $this->transferRow($row);
        }

        foreach ($report['rejected'] as $row) {
            $rows[] = ['kind' => 'Not received (rejected by '.$row['rejected_by'].')', 'reason' => $row['reason']] + $this->transferRow($row);
        }

        return Report::make('transfers', 'Transfer exceptions', $period, [
            ['key' => 'kind', 'label' => 'Problem', 'kind' => 'text'],
            ['key' => 'business_day', 'label' => 'Recorded on', 'kind' => 'date'],
            ['key' => 'reference', 'label' => 'Visit', 'kind' => 'text'],
            ['key' => 'customer_name', 'label' => 'Customer', 'kind' => 'text'],
            ['key' => 'external_reference', 'label' => 'Sender or bank reference', 'kind' => 'text'],
            ['key' => 'recorded_by', 'label' => 'Recorded by', 'kind' => 'text'],
            ['key' => 'reason', 'label' => 'Reason', 'kind' => 'text'],
            ['key' => 'amount_kobo', 'label' => 'Amount', 'kind' => 'money'],
        ], $rows);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, int|string|null>
     */
    private function transferRow(array $row): array
    {
        return [
            'business_day' => (string) $row['business_day'],
            'reference' => (string) $row['reference'],
            'customer_name' => (string) $row['customer_name'],
            'external_reference' => $row['external_reference'] === null ? null : (string) $row['external_reference'],
            'recorded_by' => (string) $row['recorded_by'],
            'amount_kobo' => (int) $row['amount_kobo'],
            'order_id' => (int) $row['order_id'],
        ];
    }

    private function discountsAndTax(int $businessId, Period $period): Report
    {
        $rows = $this->money->billedInvoices($businessId, $period)
            ->join('service_orders', 'service_orders.id', '=', 'invoices.service_order_id')
            ->leftJoin('customers', 'customers.id', '=', 'service_orders.customer_id')
            ->whereRaw('current_revision.line_discount_kobo + current_revision.invoice_discount_kobo + current_revision.tax_kobo > 0')
            ->orderBy('first_revision.business_day')->orderBy('invoices.id')
            ->selectRaw('invoices.number, invoices.current_revision_no, invoices.service_order_id, service_orders.reference, customers.name AS customer_name, service_orders.guest_name,
                first_revision.business_day, current_revision.subtotal_kobo, current_revision.line_discount_kobo + current_revision.invoice_discount_kobo AS discount_kobo,
                current_revision.tax_kobo, current_revision.total_kobo')
            ->get()
            ->map(fn ($row) => [
                'billed_day' => (string) $row->business_day,
                'number' => $row->current_revision_no > 1 ? "{$row->number}-R{$row->current_revision_no}" : (string) $row->number,
                'customer_name' => (string) ($row->customer_name ?? $row->guest_name ?? 'Guest'),
                'subtotal_kobo' => (int) $row->subtotal_kobo,
                'discount_kobo' => (int) $row->discount_kobo,
                'tax_kobo' => (int) $row->tax_kobo,
                'total_kobo' => (int) $row->total_kobo,
                'order_id' => (int) $row->service_order_id,
            ])->values()->all();

        return Report::make('discounts-tax', 'Discounts and tax', $period, [
            ['key' => 'billed_day', 'label' => 'Billed on', 'kind' => 'date'],
            ['key' => 'number', 'label' => 'Invoice', 'kind' => 'text'],
            ['key' => 'customer_name', 'label' => 'Customer', 'kind' => 'text'],
            ['key' => 'subtotal_kobo', 'label' => 'Before discounts', 'kind' => 'money'],
            ['key' => 'discount_kobo', 'label' => 'Discounts', 'kind' => 'money'],
            ['key' => 'tax_kobo', 'label' => 'Tax', 'kind' => 'money'],
            ['key' => 'total_kobo', 'label' => 'Total', 'kind' => 'money'],
        ], $rows);
    }
}
