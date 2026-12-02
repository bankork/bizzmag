<?php

namespace App\Domain\Reporting\Queries;

use App\Domain\Reporting\Support\Period;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The money figures every report and the dashboard share (FR-DASH-010),
 * so a dashboard number and its report can never disagree.
 *
 * - Billed (BR-050): each live (not voided) invoice at its current
 *   revision's total, dated at the business day of its first revision
 *   (the bill). A correction changes the amount, not the date.
 * - Collected: payments − reversals − refunds, each dated at the business
 *   day it happened.
 */
final class Money
{
    /**
     * Live invoices billed in the period, one row each: invoice and order IDs, billed day and current figures.
     */
    public function billedInvoices(int $businessId, Period $period): Builder
    {
        return DB::table('invoices')
            ->join('invoice_revisions as first_revision', function ($join): void {
                $join->on('first_revision.invoice_id', '=', 'invoices.id')->where('first_revision.revision_no', 1);
            })
            ->join('invoice_revisions as current_revision', function ($join): void {
                $join->on('current_revision.invoice_id', '=', 'invoices.id')->whereColumn('current_revision.revision_no', 'invoices.current_revision_no');
            })
            ->where('invoices.business_id', $businessId)
            ->where('invoices.status', '!=', 'voided')
            ->whereBetween('first_revision.business_day', [$period->from, $period->to]);
    }

    /**
     * @return array{billed_kobo: int, invoices: int}
     */
    public function billed(int $businessId, Period $period): array
    {
        $row = $this->billedInvoices($businessId, $period)->selectRaw('COALESCE(SUM(current_revision.total_kobo), 0) AS total, COUNT(*) AS invoices')->first();

        return ['billed_kobo' => (int) ($row->total ?? 0), 'invoices' => (int) ($row->invoices ?? 0)];
    }

    /**
     * Per business day: billed and invoice count.
     *
     * @return array<string, array{billed_kobo: int, invoices: int}>
     */
    public function billedByDay(int $businessId, Period $period): array
    {
        return $this->billedInvoices($businessId, $period)
            ->selectRaw('first_revision.business_day AS day, SUM(current_revision.total_kobo) AS total, COUNT(*) AS invoices')
            ->groupBy('first_revision.business_day')->get()
            ->mapWithKeys(fn ($row) => [(string) $row->day => ['billed_kobo' => (int) $row->total, 'invoices' => (int) $row->invoices]])->all();
    }

    /**
     * Money in and out per method in the period.
     *
     * @return array<string, array{received_kobo: int, reversed_kobo: int, refunded_kobo: int, collected_kobo: int, payments: int}>
     */
    public function byMethod(int $businessId, Period $period): array
    {
        $methods = ['cash', 'pos', 'transfer'];
        $result = array_fill_keys($methods, ['received_kobo' => 0, 'reversed_kobo' => 0, 'refunded_kobo' => 0, 'collected_kobo' => 0, 'payments' => 0]);

        foreach ($this->sumByMethod($businessId, $period, 'payments') as $method => $row) {
            $result[$method]['received_kobo'] = $row['total'];
            $result[$method]['payments'] = $row['count'];
        }

        foreach ($this->sumByMethod($businessId, $period, 'reversals') as $method => $row) {
            $result[$method]['reversed_kobo'] = $row['total'];
        }

        foreach ($this->sumByMethod($businessId, $period, 'refunds') as $method => $row) {
            $result[$method]['refunded_kobo'] = $row['total'];
        }

        foreach ($result as $method => $row) {
            $result[$method]['collected_kobo'] = $row['received_kobo'] - $row['reversed_kobo'] - $row['refunded_kobo'];
        }

        return $result;
    }

    /**
     * Collected per business day.
     *
     * @return array<string, int>
     */
    public function collectedByDay(int $businessId, Period $period): array
    {
        $days = [];

        foreach (['payments' => 1, 'reversals' => -1, 'refunds' => -1] as $source => $sign) {
            foreach ($this->source($businessId, $period, $source)->selectRaw('business_day_value AS day, SUM(amount_value) AS total')->groupBy('business_day_value')->get() as $row) {
                $days[(string) $row->day] = ($days[(string) $row->day] ?? 0) + $sign * (int) $row->total;
            }
        }

        return $days;
    }

    public function collected(int $businessId, Period $period): int
    {
        return array_sum(array_column($this->byMethod($businessId, $period), 'collected_kobo'));
    }

    /**
     * @param  'payments'|'reversals'|'refunds'  $source
     * @return array<string, array{total: int, count: int}>
     */
    private function sumByMethod(int $businessId, Period $period, string $source): array
    {
        return $this->source($businessId, $period, $source)
            ->selectRaw('method_value AS method, SUM(amount_value) AS total, COUNT(*) AS events')->groupBy('method_value')->get()
            ->mapWithKeys(fn ($row) => [(string) $row->method => ['total' => (int) $row->total, 'count' => (int) $row->events]])->all();
    }

    /**
     * One money source as rows of (business_day_value, method_value, amount_value).
     *
     * @param  'payments'|'reversals'|'refunds'  $source
     */
    private function source(int $businessId, Period $period, string $source): Builder
    {
        $query = match ($source) {
            'payments' => DB::table('payments')->where('payments.business_id', $businessId)
                ->whereBetween('payments.business_day', [$period->from, $period->to])
                ->selectRaw('payments.business_day AS business_day_value, payments.method AS method_value, payments.amount_kobo AS amount_value'),
            'reversals' => DB::table('payment_reversals')->join('payments', 'payments.id', '=', 'payment_reversals.payment_id')
                ->where('payment_reversals.business_id', $businessId)
                ->whereBetween('payment_reversals.business_day', [$period->from, $period->to])
                ->selectRaw('payment_reversals.business_day AS business_day_value, payments.method AS method_value, payments.amount_kobo AS amount_value'),
            'refunds' => DB::table('refunds')->where('refunds.business_id', $businessId)
                ->whereBetween('refunds.business_day', [$period->from, $period->to])
                ->selectRaw('refunds.business_day AS business_day_value, refunds.method AS method_value, refunds.amount_kobo AS amount_value'),
        };

        return DB::query()->fromSub($query, 'money');
    }
}
