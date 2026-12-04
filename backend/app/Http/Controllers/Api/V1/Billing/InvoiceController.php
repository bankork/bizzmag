<?php

namespace App\Http\Controllers\Api\V1\Billing;

use App\Domain\Billing\Models\Invoice;
use App\Domain\Billing\Support\OwedInvoices;
use App\Domain\Business\Models\Business;
use App\Domain\Documents\Actions\RenderInvoicePdf;
use App\Domain\Orders\Models\ServiceOrder;
use App\Domain\Payments\Support\BusinessClock;
use App\Domain\Reporting\Support\Period;
use App\Domain\Shared\Exceptions\RecordNotFound;
use App\Domain\Shared\Payments\VisitMoney;
use App\Domain\Shared\Tenancy\CurrentBusiness;
use App\Http\Controllers\Api\V1\Concerns\Paginates;
use App\Http\Controllers\Controller;
use App\Http\Presenters\BillPresenter;
use App\Http\Presenters\CustomerPresenter;
use App\Http\Responses\ApiResponse;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Issued invoices (FR-INV-006 to 010): the list with search, one invoice
 * with its revisions, and the A4 PDF of any revision. Read-only: there is
 * no route that changes an invoice or its lines (FR-INV-012).
 */
class InvoiceController extends Controller
{
    use Paginates;

    public const PER_PAGE = 50;

    /** The current revision's total, for a query on `invoices`. */
    private const TOTAL_SQL = '(SELECT list_revision.total_kobo FROM invoice_revisions AS list_revision
        WHERE list_revision.invoice_id = invoices.id AND list_revision.revision_no = invoices.current_revision_no)';

    /** Whether any money was refunded on the visit. */
    private const REFUNDED_SQL = 'EXISTS (SELECT 1 FROM refunds AS list_refund WHERE list_refund.service_order_id = invoices.service_order_id)';

    public const STATUSES = ['unpaid', 'part_paid', 'paid', 'refunded'];

    /** A bill still owed after this many days is overdue. */
    public const OVERDUE_DAYS = 14;

    public function index(Request $request, BillPresenter $bills, VisitMoney $money, CurrentBusiness $business, BusinessClock $clock): JsonResponse
    {
        $filters = $request->validate([
            'filter.q' => ['nullable', 'string', 'max:100'],
            'filter.from' => ['nullable', 'date_format:Y-m-d'],
            'filter.to' => ['nullable', 'date_format:Y-m-d'],
            'filter.period' => ['nullable', 'in:today,week,month'],
            'filter.payment' => ['nullable', Rule::in(['owed', ...self::STATUSES])],
            'filter.method' => ['nullable', 'in:cash,pos,transfer'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $businessId = $business->require();
        $today = $clock->today($businessId);
        $search = trim((string) ($filters['filter']['q'] ?? ''));
        $from = $filters['filter']['from'] ?? null;
        $to = $filters['filter']['to'] ?? null;

        if (isset($filters['filter']['period'])) {
            $period = Period::preset($filters['filter']['period'], $today, (string) Business::query()->whereKey($businessId)->value('timezone'));
            [$from, $to] = [$period->from, $period->to];
        }

        $method = $filters['filter']['method'] ?? null;
        $payment = $filters['filter']['payment'] ?? null;

        // Everything but the payment status: the tabs count within this.
        $base = fn (): Builder => Invoice::query()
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
            ->when($method !== null, fn (Builder $query) => $query->whereExists(fn ($paid) => $paid->selectRaw('1')->from('payments')
                ->whereColumn('payments.service_order_id', 'invoices.service_order_id')
                ->where('payments.method', $method)
                ->whereNotExists(fn ($reversed) => $reversed->selectRaw('1')->from('payment_reversals')->whereColumn('payment_reversals.payment_id', 'payments.id'))));

        $invoices = self::withPayment($base(), $payment)
            ->with(['order.customer', 'order.items', 'currentRevision'])
            ->orderByDesc('id')
            ->paginate($this->pageRequest($request, self::PER_PAGE)['per_page'], page: (int) ($filters['page'] ?? 1));
        $paid = $money->netPaidFor($invoices->getCollection()->pluck('service_order_id')->map(fn ($id) => (int) $id)->all());

        $counts = ['all' => $base()->count()];

        foreach (self::STATUSES as $status) {
            $counts[$status] = self::withPayment($base(), $status)->count();
        }

        $period = self::sums($base());
        $view = self::sums(self::withPayment($base(), $payment));
        $owed = self::sums(Invoice::query()->where('invoices.status', '!=', 'voided')->whereRaw(OwedInvoices::BALANCE_SQL.' > 0'));
        $overdueDay = CarbonImmutable::parse($today)->subDays(self::OVERDUE_DAYS)->toDateString();
        $overdue = self::sums(Invoice::query()->where('invoices.status', '!=', 'voided')->whereRaw(OwedInvoices::BALANCE_SQL.' > 0')
            ->whereHas('revisions', fn (Builder $revision) => $revision->where('revision_no', 1)->where('business_day', '<', $overdueDay)));

        return ApiResponse::success(
            $invoices->getCollection()->map(fn (Invoice $invoice) => $bills->summary($invoice, $invoice->currentRevision) + self::payment($invoice, $paid) + [
                'items' => $invoice->order->items->filter(fn ($item) => $item->status->isBillable())->map(fn ($item) => $item->name_snapshot)->values()->all(),
            ])->values()->all(),
            $this->pageMeta($invoices) + [
                'counts' => $counts,
                'summary' => [
                    'period' => ['from' => $from, 'to' => $to],
                    'billed_kobo' => $period['total_kobo'],
                    'paid_kobo' => $period['paid_kobo'],
                    'invoices' => $period['invoices'],
                    'owed_kobo' => $owed['balance_kobo'],
                    'overdue' => ['invoices' => $overdue['invoices'], 'balance_kobo' => $overdue['balance_kobo']],
                    'view' => $view,
                ],
            ],
        );
    }

    /**
     * Keeps bills in one payment state. Unpaid and part paid are live bills
     * with money owed; paid have none owed and no refund; refunded had money
     * given back.
     *
     * @param  Builder<Invoice>  $query
     * @return Builder<Invoice>
     */
    private static function withPayment(Builder $query, ?string $payment): Builder
    {
        $live = fn (Builder $live) => $live->where('invoices.status', '!=', 'voided');

        return match ($payment) {
            'owed' => tap($query, fn (Builder $owed) => OwedInvoices::only($owed->getQuery())),
            'unpaid' => $live($query)->whereRaw(OwedInvoices::BALANCE_SQL.' > 0')->whereRaw(OwedInvoices::BALANCE_SQL.' >= '.self::TOTAL_SQL),
            'part_paid' => $live($query)->whereRaw(OwedInvoices::BALANCE_SQL.' > 0')->whereRaw(OwedInvoices::BALANCE_SQL.' < '.self::TOTAL_SQL),
            'paid' => $live($query)->whereRaw(OwedInvoices::BALANCE_SQL.' <= 0')->whereRaw('NOT '.self::REFUNDED_SQL),
            'refunded' => $query->whereRaw(self::REFUNDED_SQL),
            default => $query,
        };
    }

    /**
     * Billed, paid and owed on the live bills of a query.
     *
     * @param  Builder<Invoice>  $query
     * @return array{invoices: int, total_kobo: int, paid_kobo: int, balance_kobo: int}
     */
    private static function sums(Builder $query): array
    {
        $row = $query->where('invoices.status', '!=', 'voided')->toBase()->selectRaw('COUNT(*) AS invoices, COALESCE(SUM('.self::TOTAL_SQL.'), 0) AS total_kobo,
            COALESCE(SUM('.self::TOTAL_SQL.' - ('.OwedInvoices::BALANCE_SQL.')), 0) AS paid_kobo,
            COALESCE(SUM(GREATEST('.OwedInvoices::BALANCE_SQL.', 0)), 0) AS balance_kobo')->first();

        return ['invoices' => (int) ($row->invoices ?? 0), 'total_kobo' => (int) ($row->total_kobo ?? 0), 'paid_kobo' => (int) ($row->paid_kobo ?? 0), 'balance_kobo' => (int) ($row->balance_kobo ?? 0)];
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

    /**
     * One invoice with what the printed page shows around it: the salon's
     * contact details, the customer (phone only for people who may see it,
     * SEC-021) and who did the work.
     */
    public function show(Request $request, int $invoice, BillPresenter $bills, CurrentBusiness $business): JsonResponse
    {
        $found = $this->find($invoice);
        $salon = Business::query()->whereKey($business->require())->first(['name', 'address', 'phone']);
        $customer = $found->order->customer;
        $contact = CustomerPresenter::canSeeContact($request->user());

        $servedBy = DB::table('execution_contributors')
            ->join('executions', 'executions.id', '=', 'execution_contributors.execution_id')
            ->join('order_items', 'order_items.id', '=', 'executions.order_item_id')
            ->join('employee_profiles', 'employee_profiles.id', '=', 'execution_contributors.employee_id')
            ->join('users', 'users.id', '=', 'employee_profiles.user_id')
            ->where('order_items.service_order_id', $found->service_order_id)
            ->whereNotNull('executions.active_item_key')
            ->orderBy('users.name')
            ->distinct()
            ->pluck('users.name')
            ->map(fn ($name) => (string) $name)->values()->all();

        return ApiResponse::success($bills->invoice($found) + [
            'salon' => ['name' => $salon?->name, 'address' => $salon?->address, 'phone' => $salon?->phone],
            'customer' => $customer === null || $customer->isRemoved() ? null : [
                'id' => $customer->id,
                'phone_display' => $contact ? CustomerPresenter::localPhone($customer->phone_e164) : null,
                'visits' => ServiceOrder::query()->where('customer_id', $customer->id)->where('status', '!=', 'cancelled')->count(),
            ],
            'served_by' => $servedBy,
        ]);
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
