<?php

namespace App\Domain\Performance\Queries;

use App\Domain\Performance\Calculators\CollectedContribution;
use App\Domain\Shared\Payments\VisitMoney;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The staff credit that counts for a period (FR-PERF-011, FR-PERF-012,
 * SRS §7.6.7): current ledger rows on live bills, dated by the day the bill
 * was first finalised, the same date the revenue report uses (BR-050). A
 * correction to a bill changes the amounts, never the day they count on,
 * so staff figures always add up to that day's service revenue.
 *
 * Every staff figure (My performance, team performance, the dashboard and
 * the bonus engine) reads these rows.
 */
final class ContributionRows
{
    public function __construct(private readonly VisitMoney $money) {}

    /**
     * @param  list<int>|null  $employeeIds  Only these people; null for everyone.
     * @param  list<int>  $categoryIds  Only services in these categories; empty for all.
     * @return Collection<int, ContributionRow>
     */
    public function for(int $businessId, string $from, string $to, ?array $employeeIds = null, array $categoryIds = []): Collection
    {
        $rows = DB::table('contribution_ledger as ledger')
            ->join('invoice_revisions as revision', 'revision.id', '=', 'ledger.invoice_revision_id')
            ->join('invoices', 'invoices.id', '=', 'revision.invoice_id')
            ->join('invoice_revisions as first_revision', function ($join): void {
                $join->on('first_revision.invoice_id', '=', 'invoices.id')->where('first_revision.revision_no', 1);
            })
            ->join('invoice_lines as line', 'line.id', '=', 'ledger.invoice_line_id')
            ->join('order_items as item', 'item.id', '=', 'line.order_item_id')
            ->join('catalogue_items as catalogue_item', 'catalogue_item.id', '=', 'item.catalogue_item_id')
            ->join('catalogue_categories as category', 'category.id', '=', 'catalogue_item.category_id')
            ->where('ledger.business_id', $businessId)
            ->whereNull('ledger.superseded_at')
            ->where('invoices.status', '!=', 'voided')
            ->whereBetween('first_revision.business_day', [$from, $to])
            ->when($employeeIds !== null, fn ($query) => $query->whereIn('ledger.employee_id', $employeeIds))
            ->when($categoryIds !== [], fn ($query) => $query->whereIn('category.id', $categoryIds))
            ->selectRaw('ledger.id, ledger.employee_id, ledger.execution_id, ledger.invoice_line_id, ledger.allocated_kobo, ledger.participated_kobo,
                invoices.id AS invoice_id, invoices.service_order_id AS order_id, revision.total_kobo AS invoice_total_kobo,
                first_revision.business_day AS billed_day, item.catalogue_item_id, line.description AS service_name,
                category.id AS category_id, category.name AS category_name,
                (SELECT COUNT(*) FROM contribution_ledger AS others WHERE others.invoice_line_id = ledger.invoice_line_id AND others.superseded_at IS NULL) AS contributors')
            ->orderBy('ledger.id')
            ->get();

        $paid = $this->money->netPaidFor($rows->pluck('order_id')->map(fn ($id) => (int) $id)->unique()->values()->all());

        return $rows->map(function (object $row) use ($paid): ContributionRow {
            $total = (int) $row->invoice_total_kobo;
            $netPaid = max(0, min($paid[(int) $row->order_id] ?? 0, $total));

            return new ContributionRow(
                ledgerId: (int) $row->id,
                employeeId: (int) $row->employee_id,
                executionId: (int) $row->execution_id,
                invoiceLineId: (int) $row->invoice_line_id,
                invoiceId: (int) $row->invoice_id,
                orderId: (int) $row->order_id,
                billedDay: (string) $row->billed_day,
                serviceName: (string) $row->service_name,
                catalogueItemId: (int) $row->catalogue_item_id,
                categoryId: (int) $row->category_id,
                categoryName: (string) $row->category_name,
                allocatedKobo: (int) $row->allocated_kobo,
                participatedKobo: (int) $row->participated_kobo,
                contributors: (int) $row->contributors,
                invoiceTotalKobo: $total,
                netPaidKobo: $netPaid,
                collectedKobo: CollectedContribution::compute((int) $row->allocated_kobo, $netPaid, $total),
            );
        });
    }

    /**
     * Net service revenue billed in the period: the after-discount, before-tax
     * value of service lines on live bills at their current revision, dated
     * by the first finalisation day (FR-PERF-010). Also returns the part of it
     * on lines without recorded work, which no one is credited for (BR-013).
     *
     * @return array{net_service_kobo: int, without_work_kobo: int}
     */
    public function serviceRevenue(int $businessId, string $from, string $to): array
    {
        $lines = DB::table('invoices')
            ->join('invoice_revisions as first_revision', function ($join): void {
                $join->on('first_revision.invoice_id', '=', 'invoices.id')->where('first_revision.revision_no', 1);
            })
            ->join('invoice_revisions as current_revision', function ($join): void {
                $join->on('current_revision.invoice_id', '=', 'invoices.id')->whereColumn('current_revision.revision_no', 'invoices.current_revision_no');
            })
            ->join('invoice_lines as line', 'line.invoice_revision_id', '=', 'current_revision.id')
            ->where('invoices.business_id', $businessId)
            ->where('invoices.status', '!=', 'voided')
            ->where('line.type', 'service')
            ->whereBetween('first_revision.business_day', [$from, $to]);

        $total = (int) (clone $lines)->sum('line.net_kobo');
        $withoutWork = (int) (clone $lines)
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('contribution_ledger')
                ->whereColumn('contribution_ledger.invoice_line_id', 'line.id')->whereNull('contribution_ledger.superseded_at'))
            ->sum('line.net_kobo');

        return ['net_service_kobo' => $total, 'without_work_kobo' => $withoutWork];
    }
}
