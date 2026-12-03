<?php

namespace App\Http\Controllers\Api\V1\Billing;

use App\Domain\Billing\Models\Invoice;
use App\Domain\Billing\Support\OwedInvoices;
use App\Domain\Documents\Actions\RenderInvoicePdf;
use App\Domain\Shared\Exceptions\RecordNotFound;
use App\Domain\Shared\Payments\VisitMoney;
use App\Http\Controllers\Api\V1\Concerns\Paginates;
use App\Http\Controllers\Controller;
use App\Http\Presenters\BillPresenter;
use App\Http\Responses\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Issued invoices (FR-INV-006 to 010): the list with search, one invoice
 * with its revisions, and the A4 PDF of any revision. Read-only: there is
 * no route that changes an invoice or its lines (FR-INV-012).
 */
class InvoiceController extends Controller
{
    use Paginates;

    public const PER_PAGE = 50;

    public function index(Request $request, BillPresenter $bills, VisitMoney $money): JsonResponse
    {
        $filters = $request->validate([
            'filter.q' => ['nullable', 'string', 'max:100'],
            'filter.from' => ['nullable', 'date_format:Y-m-d'],
            'filter.to' => ['nullable', 'date_format:Y-m-d'],
            'filter.payment' => ['nullable', 'in:owed'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $owed = ($filters['filter']['payment'] ?? null) === 'owed';
        $search = trim((string) ($filters['filter']['q'] ?? ''));
        $from = $filters['filter']['from'] ?? null;
        $to = $filters['filter']['to'] ?? null;

        $invoices = Invoice::query()
            ->with(['order.customer', 'currentRevision'])
            ->when($search !== '', function (Builder $query) use ($search): void {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $query->where(fn (Builder $match) => $match->where('number', 'like', $like)
                    ->orWhereHas('order', fn (Builder $order) => $order->where('reference', 'like', $like)
                        ->orWhere('guest_name', 'like', $like)
                        ->orWhereHas('customer', fn (Builder $customer) => $customer->where('name', 'like', $like))));
            })
            ->when($from !== null || $to !== null, fn (Builder $query) => $query->whereHas('revisions', fn (Builder $revision) => $revision
                ->where('revision_no', 1)
                ->when($from !== null, fn (Builder $day) => $day->where('business_day', '>=', $from))
                ->when($to !== null, fn (Builder $day) => $day->where('business_day', '<=', $to))))
            ->when($owed, fn (Builder $query) => OwedInvoices::only($query->getQuery()))
            ->orderByDesc('id')
            ->paginate($this->pageRequest($request, self::PER_PAGE)['per_page'], page: (int) ($filters['page'] ?? 1));
        $paid = $money->netPaidFor($invoices->getCollection()->pluck('service_order_id')->map(fn ($id) => (int) $id)->all());

        return ApiResponse::success(
            $invoices->getCollection()->map(fn (Invoice $invoice) => $bills->summary($invoice, $invoice->currentRevision) + self::payment($invoice, $paid))->values()->all(),
            ['pagination' => ['page' => $invoices->currentPage(), 'per_page' => $invoices->perPage(), 'total' => $invoices->total(), 'last_page' => $invoices->lastPage()]],
        );
    }

    /**
     * What has been paid on the bill and what is still owed (FR-PAY-012).
     *
     * @param  array<int, int>  $paid  Order ID => net paid.
     * @return array{paid_kobo: int, balance_kobo: int, payment_status: string}
     */
    private static function payment(Invoice $invoice, array $paid): array
    {
        $total = $invoice->currentRevision->total_kobo ?? 0;
        $netPaid = $paid[$invoice->service_order_id] ?? 0;
        $balance = $invoice->status->value === 'voided' ? 0 : max(0, $total - $netPaid);

        return [
            'paid_kobo' => $netPaid,
            'balance_kobo' => $balance,
            'payment_status' => $invoice->status->value === 'voided' ? 'voided' : ($balance === 0 ? 'paid' : ($netPaid > 0 ? 'partially_paid' : 'unpaid')),
        ];
    }

    public function show(int $invoice, BillPresenter $bills): JsonResponse
    {
        return ApiResponse::success($bills->invoice($this->find($invoice)));
    }

    public function pdf(Request $request, int $invoice, RenderInvoicePdf $render): Response
    {
        $found = $this->find($invoice);
        $revision = $request->validate(['revision' => ['nullable', 'integer', 'min:1']])['revision'] ?? null;
        $revisionNo = $revision === null ? $found->current_revision_no : (int) $revision;

        if ($revisionNo > $found->current_revision_no) {
            throw new RecordNotFound;
        }

        return response($render($found, $revisionNo), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.preg_replace('/[^A-Za-z0-9\-_.]/', '-', $found->numberFor($revisionNo)).'.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function find(int $id): Invoice
    {
        return Invoice::query()->whereKey($id)->first() ?? throw new RecordNotFound;
    }
}
