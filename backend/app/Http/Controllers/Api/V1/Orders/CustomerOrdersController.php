<?php

namespace App\Http\Controllers\Api\V1\Orders;

use App\Domain\Customers\Models\Customer;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Orders\Models\ServiceOrder;
use App\Domain\Shared\Exceptions\RecordNotFound;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * A customer's visits, newest first (FR-CUS-010, visits part), with who
 * did the work.
 */
class CustomerOrdersController extends Controller
{
    public function __invoke(Request $request, int $customer): JsonResponse
    {
        $page = (int) ($request->validate(['page' => ['nullable', 'integer', 'min:1']])['page'] ?? 1);
        $record = Customer::query()->whereKey($customer)->first() ?? throw new RecordNotFound;

        $orders = ServiceOrder::query()->with('items')->where('customer_id', $record->id)
            ->orderByDesc('opened_at')->orderByDesc('id')
            ->paginate(20, page: $page);

        $doneBy = DB::table('execution_contributors')
            ->join('executions', 'executions.id', '=', 'execution_contributors.execution_id')
            ->join('order_items', 'order_items.id', '=', 'executions.order_item_id')
            ->join('employee_profiles', 'employee_profiles.id', '=', 'execution_contributors.employee_id')
            ->join('users', 'users.id', '=', 'employee_profiles.user_id')
            ->whereIn('order_items.service_order_id', $orders->getCollection()->pluck('id')->all())
            ->whereNotNull('executions.active_item_key')
            ->orderBy('users.name')
            ->get(['order_items.service_order_id', 'users.name'])
            ->groupBy('service_order_id')
            ->map(fn ($rows) => $rows->pluck('name')->unique()->map(fn ($name) => (string) $name)->values()->all());

        return ApiResponse::success(
            $orders->getCollection()->map(fn (ServiceOrder $order) => [
                'id' => $order->id,
                'reference' => $order->reference,
                'status' => $order->status->value,
                'opened_at' => $order->opened_at->toIso8601String(),
                'items' => $order->items->filter(fn (OrderItem $item) => $item->status->isBillable())->map(fn (OrderItem $item) => $item->name_snapshot)->values()->all(),
                'done_by' => $doneBy[$order->id] ?? [],
                'subtotal_kobo' => $order->items->filter(fn (OrderItem $item) => $item->status->isBillable())->sum(fn (OrderItem $item) => $item->lineValueKobo()),
            ])->values()->all(),
            ['pagination' => ['page' => $orders->currentPage(), 'per_page' => $orders->perPage(), 'total' => $orders->total(), 'last_page' => $orders->lastPage()]],
        );
    }
}
