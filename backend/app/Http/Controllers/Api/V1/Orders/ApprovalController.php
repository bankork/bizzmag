<?php

namespace App\Http\Controllers\Api\V1\Orders;

use App\Domain\Billing\Models\ApprovalRequest;
use App\Domain\Billing\Models\ApprovalStatus;
use App\Domain\Billing\Models\Discount;
use App\Domain\Billing\Support\DraftInvoice;
use App\Domain\Business\Models\Business;
use App\Domain\Orders\Models\ItemStatus;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Orders\Models\OrderStatus;
use App\Domain\Payments\Support\BusinessClock;
use App\Domain\Reporting\Support\Period;
use App\Domain\Shared\Tenancy\CurrentBusiness;
use App\Http\Controllers\Api\V1\Concerns\FindsVisits;
use App\Http\Controllers\Api\V1\Concerns\Paginates;
use App\Http\Controllers\Controller;
use App\Http\Presenters\BillPresenter;
use App\Http\Presenters\OrderPresenter;
use App\Http\Responses\ApiResponse;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The approvals queue (FR-ADD-009): extra services and over-limit
 * discounts waiting for a decision on open visits, oldest first. Each
 * person sees only the kinds they may decide.
 */
class ApprovalController extends Controller
{
    use FindsVisits, Paginates;

    public const ADDITIONAL_SERVICE = 'additional_service';

    public function index(Request $request, BillPresenter $bills, DraftInvoice $drafts): JsonResponse
    {
        $filters = $request->validate(['filter.type' => ['nullable', Rule::in([self::ADDITIONAL_SERVICE, ApprovalRequest::DISCOUNT])]]);
        $type = $filters['filter']['type'] ?? null;
        $viewer = $this->viewer($request);
        $entries = [];

        if ($type !== ApprovalRequest::DISCOUNT && $viewer->checkPermissionTo('additional.decide')) {
            $entries = $this->additionalServices($viewer);
        }

        if ($type !== self::ADDITIONAL_SERVICE && $viewer->checkPermissionTo('discount.approve')) {
            $entries = [...$entries, ...$this->discounts($bills, $drafts)];
        }

        usort($entries, fn (array $a, array $b) => [$a['requested_at'], $a['type']] <=> [$b['requested_at'], $b['type']]);

        return ApiResponse::success($entries);
    }

    /**
     * Requests decided today in the salon's day, newest first, for the
     * "Decided today" panel; and the average wait from asking to an answer
     * over the last seven days. Only the kinds the person may decide.
     */
    public function decided(Request $request, BusinessClock $clock, CurrentBusiness $business): JsonResponse
    {
        $viewer = $this->viewer($request);
        $businessId = $business->require();
        $timezone = (string) Business::query()->whereKey($businessId)->value('timezone');
        $today = Period::preset('today', $clock->today($businessId), $timezone);
        $week = Period::custom(CarbonImmutable::parse($today->from)->subDays(6)->toDateString(), $today->to, $timezone);
        $rows = [];
        $waits = [];

        if ($viewer->checkPermissionTo('additional.decide')) {
            $items = OrderItem::query()->with(['order.customer'])
                ->where('origin', 'additional_request')->whereNotNull('decided_by')
                ->where('decided_at', '>=', $week->startsAt())->where('decided_at', '<', $week->endsBefore())
                ->get();
            $deciders = User::query()->whereKey($items->pluck('decided_by')->unique()->all())->pluck('name', 'id');

            foreach ($items as $item) {
                $waits[] = $item->created_at?->diffInMinutes($item->decided_at) ?? 0;

                if ($item->decided_at?->gte($today->startsAt())) {
                    $rows[] = [
                        'type' => self::ADDITIONAL_SERVICE,
                        'title' => $item->name_snapshot,
                        'customer_name' => $item->order->displayName(),
                        'order' => ['id' => $item->service_order_id, 'reference' => $item->order->reference],
                        'approved' => $item->status !== ItemStatus::Rejected,
                        'reason' => $item->decision_reason,
                        'decided_by' => $deciders[$item->decided_by] ?? null,
                        'decided_at' => $item->decided_at->toIso8601String(),
                    ];
                }
            }
        }

        if ($viewer->checkPermissionTo('discount.approve')) {
            $approvals = ApprovalRequest::query()->with(['order.customer'])
                ->where('subject_type', ApprovalRequest::DISCOUNT)
                ->whereIn('status', [ApprovalStatus::Approved, ApprovalStatus::Rejected])
                ->where('decided_at', '>=', $week->startsAt())->where('decided_at', '<', $week->endsBefore())
                ->get();
            $deciders = User::query()->whereKey($approvals->pluck('decided_by')->unique()->all())->pluck('name', 'id');

            foreach ($approvals as $approval) {
                $waits[] = $approval->created_at?->diffInMinutes($approval->decided_at) ?? 0;

                if ($approval->decided_at?->gte($today->startsAt())) {
                    $rows[] = [
                        'type' => ApprovalRequest::DISCOUNT,
                        'title' => 'Discount',
                        'customer_name' => $approval->order->displayName(),
                        'order' => ['id' => $approval->service_order_id, 'reference' => $approval->order->reference],
                        'approved' => $approval->status === ApprovalStatus::Approved,
                        'reason' => $approval->decision_reason,
                        'decided_by' => $deciders[$approval->decided_by] ?? null,
                        'decided_at' => $approval->decided_at->toIso8601String(),
                    ];
                }
            }
        }

        usort($rows, fn (array $a, array $b) => $b['decided_at'] <=> $a['decided_at']);
        $page = $this->pageOfArray($rows, $request);

        return ApiResponse::success($page->items(), $this->pageMeta($page) + [
            'average_wait_minutes' => $waits === [] ? null : (int) round(array_sum($waits) / count($waits)),
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function additionalServices(User $viewer): array
    {
        $prices = OrderPresenter::canSeeAll($viewer);
        $items = OrderItem::query()
            ->with(['order.customer'])
            ->where('status', ItemStatus::PendingApproval)
            ->whereHas('order', fn (Builder $order) => $order->where('status', OrderStatus::Open))
            ->orderBy('created_at')->orderBy('id')
            ->limit(200)
            ->get();
        $requesters = User::query()->whereKey($items->pluck('requested_by')->unique()->all())->pluck('name', 'id');

        return $items->map(fn (OrderItem $item) => [
            'type' => self::ADDITIONAL_SERVICE,
            'order_item_id' => $item->id,
            'name' => $item->name_snapshot,
            'quantity' => $item->quantity,
            'note' => $item->request_note,
            'requested_by' => ['id' => $item->requested_by, 'name' => $requesters[$item->requested_by] ?? null],
            'requested_at' => $item->created_at?->toIso8601String(),
            'order' => ['id' => $item->service_order_id, 'reference' => $item->order->reference, 'customer_name' => $item->order->displayName()],
        ] + ($prices ? ['unit_price_kobo' => $item->unit_price_kobo, 'line_value_kobo' => $item->lineValueKobo()] : []))->values()->all();
    }

    /**
     * Over-limit discounts waiting on open visits (FR-ADD-008, FR-ADD-009).
     *
     * @return list<array<string, mixed>>
     */
    private function discounts(BillPresenter $bills, DraftInvoice $drafts): array
    {
        $requests = ApprovalRequest::query()->with(['order.customer', 'requester'])
            ->where('subject_type', ApprovalRequest::DISCOUNT)
            ->where('status', ApprovalStatus::Pending)
            ->whereHas('order', fn (Builder $order) => $order->where('status', OrderStatus::Open))
            ->orderBy('created_at')->orderBy('id')
            ->limit(200)
            ->get();
        $discounts = Discount::query()->with('item')->whereKey($requests->pluck('subject_id')->all())->get()->keyBy('id');
        $entries = [];

        foreach ($requests as $approval) {
            $discount = $discounts->get($approval->subject_id);

            if ($discount instanceof Discount) {
                $entries[] = $bills->approval($approval, $discount, $drafts->for($approval->order));
            }
        }

        return $entries;
    }
}
