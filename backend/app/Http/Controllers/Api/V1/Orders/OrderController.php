<?php

namespace App\Http\Controllers\Api\V1\Orders;

use App\Domain\Billing\Support\OwedInvoices;
use App\Domain\Business\Models\Business;
use App\Domain\Execution\Actions\CancelOrder;
use App\Domain\Orders\Actions\AddItem;
use App\Domain\Orders\Actions\AssociateCustomer;
use App\Domain\Orders\Actions\CreateOrder;
use App\Domain\Orders\Actions\RequestAdditional;
use App\Domain\Orders\Models\OrderStatus;
use App\Domain\Orders\Models\ServiceOrder;
use App\Domain\Shared\Tenancy\CurrentBusiness;
use App\Domain\Shared\Time\BusinessDay;
use App\Http\Controllers\Api\V1\Concerns\FindsVisits;
use App\Http\Controllers\Api\V1\Concerns\Paginates;
use App\Http\Controllers\Controller;
use App\Http\Presenters\OrderPresenter;
use App\Http\Requests\V1\Orders\AddItemRequest;
use App\Http\Requests\V1\Orders\AssociateCustomerRequest;
use App\Http\Requests\V1\Orders\StoreOrderRequest;
use App\Http\Requests\V1\ReasonRequest;
use App\Http\Responses\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Visits (SRS §4.5): the board, one visit, opening a visit, adding items,
 * extra-service requests, linking a guest to a customer and cancelling.
 */
class OrderController extends Controller
{
    use FindsVisits;
    use Paginates;

    public const PER_PAGE = 50;

    /** Visits billed on the current business day (the desk's Billed today tab). */
    public const BILLED_TODAY = 'billed_today';

    /** Visits billed within the late window, which staff may still record work on. */
    public const RECENTLY_BILLED = 'recently_billed';

    /** Billed visits that still owe money. */
    public const OWED = 'owed';

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'filter.status' => ['nullable', Rule::in([...array_column(OrderStatus::cases(), 'value'), 'all', self::BILLED_TODAY, self::RECENTLY_BILLED, self::OWED])],
            'filter.q' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $viewer = $this->viewer($request);
        $requested = $filters['filter']['status'] ?? OrderStatus::Open->value;
        $status = OrderPresenter::canSeeAll($viewer) || $requested === self::RECENTLY_BILLED ? $requested : OrderStatus::Open->value;
        $search = trim((string) ($filters['filter']['q'] ?? ''));

        $orders = ServiceOrder::query()
            ->when(in_array($status, array_column(OrderStatus::cases(), 'value'), true), fn (Builder $query) => $query->where('status', $status))
            ->when($status === self::BILLED_TODAY, fn (Builder $query) => $query->where('status', OrderStatus::Finalised)
                ->where('finalised_business_day', $this->today()))
            ->when($status === self::RECENTLY_BILLED, fn (Builder $query) => $query->where('status', OrderStatus::Finalised)
                ->where('late_window_ends_at', '>=', now()))
            ->when($status === self::OWED, fn (Builder $query) => $query->where('status', OrderStatus::Finalised)
                ->whereIn('id', DB::table('invoices')->select('invoices.service_order_id')->tap(fn ($invoices) => OwedInvoices::only($invoices))))
            ->when($search !== '', function (Builder $query) use ($search): void {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $query->where(fn (Builder $match) => $match->where('reference', 'like', $like)
                    ->orWhere('guest_name', 'like', $like)
                    ->orWhereHas('customer', fn (Builder $customer) => $customer->where('name', 'like', $like)));
            })
            ->when($status === OrderStatus::Open->value, fn (Builder $query) => $query->orderBy('opened_at')->orderBy('id'),
                fn (Builder $query) => $query->orderByDesc('finalised_at')->orderByDesc('opened_at')->orderByDesc('id'))
            ->paginate($this->pageRequest($request, self::PER_PAGE)['per_page'], page: (int) ($filters['page'] ?? 1));

        $collection = $orders->getCollection();
        $executions = OrderPresenter::load($collection);
        $presenter = OrderPresenter::for($viewer)->withInvoices($collection);

        return ApiResponse::success(
            $collection->map(fn (ServiceOrder $order) => $presenter->order($order, $executions))->values()->all(),
            ['pagination' => ['page' => $orders->currentPage(), 'per_page' => $orders->perPage(), 'total' => $orders->total(), 'last_page' => $orders->lastPage()]],
        );
    }

    public function show(Request $request, int $order): JsonResponse
    {
        return $this->orderResponse($request, $this->findOrder($order, $this->viewer($request))->id);
    }

    public function store(StoreOrderRequest $request, CreateOrder $create): JsonResponse
    {
        /** @var array{customer_id?: ?int, guest_name?: ?string, guest_phone?: ?string, staff_note?: ?string} $who */
        $who = $request->safe()->only(['customer_id', 'guest_name', 'guest_phone', 'staff_note']);
        /** @var list<array{catalogue_item_id: int, quantity?: int, employee_ids?: list<int>}> $items */
        $items = array_values((array) $request->validated('items'));

        return $this->orderResponse($request, $create($this->viewer($request), $who, $items)->id, 201);
    }

    public function addItem(AddItemRequest $request, int $order, AddItem $add): JsonResponse
    {
        /** @var array{catalogue_item_id: int, quantity?: int, employee_ids?: list<int>} $spec */
        $spec = $request->safe()->only(['catalogue_item_id', 'quantity', 'employee_ids']);
        $item = $add($this->viewer($request), $this->findOrder($order), $spec);

        return $this->orderResponse($request, $item->service_order_id, 201);
    }

    public function requestAdditional(AddItemRequest $request, int $order, RequestAdditional $requestAdditional): JsonResponse
    {
        $note = $request->validated('note');
        $item = $requestAdditional(
            $this->viewer($request),
            $this->findOrder($order, $this->viewer($request)),
            (int) $request->validated('catalogue_item_id'),
            (int) ($request->validated('quantity') ?? 1),
            is_string($note) && trim($note) !== '' ? trim($note) : null,
        );

        return $this->orderResponse($request, $item->service_order_id, 201);
    }

    public function associateCustomer(AssociateCustomerRequest $request, int $order, AssociateCustomer $associate): JsonResponse
    {
        $associate($this->viewer($request), $this->findOrder($order), (int) $request->validated('customer_id'));

        return $this->orderResponse($request, $order);
    }

    public function cancel(ReasonRequest $request, int $order, CancelOrder $cancel): JsonResponse
    {
        $cancel($this->viewer($request), $this->findOrder($order), $request->reason());

        return $this->orderResponse($request, $order);
    }

    private function today(): string
    {
        $business = Business::query()->findOrFail(app(CurrentBusiness::class)->require());

        return (string) BusinessDay::fromInstant(now(), $business->timezone);
    }
}
