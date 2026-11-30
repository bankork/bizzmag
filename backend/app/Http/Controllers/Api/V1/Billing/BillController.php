<?php

namespace App\Http\Controllers\Api\V1\Billing;

use App\Domain\Billing\Actions\ApplyDiscount;
use App\Domain\Billing\Actions\DecideCancelledWork;
use App\Domain\Billing\Actions\FinaliseOrder;
use App\Domain\Billing\Actions\RemoveDiscount;
use App\Domain\Billing\Models\Discount;
use App\Domain\Billing\Queries\Finding;
use App\Domain\Billing\Queries\ReconciliationQuery;
use App\Domain\Shared\Exceptions\RecordNotFound;
use App\Domain\Shared\Idempotency\IdempotencyGuard;
use App\Domain\Shared\Idempotency\IdempotentResult;
use App\Http\Controllers\Api\V1\Concerns\FindsVisits;
use App\Http\Controllers\Api\V1\Concerns\GuardsRefunds;
use App\Http\Controllers\Controller;
use App\Http\Middleware\RequireIdempotencyKey;
use App\Http\Presenters\BillPresenter;
use App\Http\Requests\V1\Billing\DiscountRequest;
use App\Http\Requests\V1\Billing\FinaliseRequest;
use App\Http\Requests\V1\Billing\ReconciliationDecisionRequest;
use App\Http\Requests\V1\ReasonRequest;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The bill of one visit (SRS §4.9 to §4.11): what stops it, the draft,
 * discounts, the R4 decision and finalisation. Finalising needs an
 * Idempotency-Key (§7.7.4).
 */
class BillController extends Controller
{
    use FindsVisits;
    use GuardsRefunds;

    public function reconciliation(int $order, ReconciliationQuery $query): JsonResponse
    {
        return ApiResponse::success(array_map(fn (Finding $finding) => $finding->toArray(), $query->forOrder($this->findOrder($order))));
    }

    public function preview(Request $request, int $order, BillPresenter $bills): JsonResponse
    {
        return ApiResponse::success($bills->preview($this->findOrder($order), $this->viewer($request)));
    }

    public function discount(DiscountRequest $request, int $order, ApplyDiscount $apply, BillPresenter $bills): JsonResponse
    {
        $visit = $this->findOrder($order);
        $payload = ['action' => 'discount', 'order_id' => $visit->id, 'order_item_id' => $request->orderItemId(), 'kind' => $request->kind()->value, 'value' => $request->value(), 'reason' => $request->reason()];

        return $this->withRefund($request, $request->refundIntent(), $payload, function () use ($request, $visit, $apply, $bills): IdempotentResult {
            $apply($this->viewer($request), $visit, $request->orderItemId(), $request->kind(), $request->value(), $request->reason(), $request->refundIntent());

            return IdempotentResult::fresh(201, $bills->preview($visit->refresh(), $this->viewer($request)));
        });
    }

    public function removeDiscount(ReasonRequest $request, int $discount, RemoveDiscount $remove, BillPresenter $bills): JsonResponse
    {
        $found = Discount::query()->whereKey($discount)->first() ?? throw new RecordNotFound;
        $remove($this->viewer($request), $found, $request->reason());

        return ApiResponse::success($bills->preview($this->findOrder($found->service_order_id), $this->viewer($request)));
    }

    public function decideCancelledWork(ReconciliationDecisionRequest $request, int $orderItem, DecideCancelledWork $decide): JsonResponse
    {
        $item = $this->findItem($orderItem);
        $decide($this->viewer($request), $item, $request->decision(), $request->reason());

        return $this->orderResponse($request, $item->service_order_id);
    }

    public function finalise(FinaliseRequest $request, int $order, FinaliseOrder $finalise, BillPresenter $bills, IdempotencyGuard $guard): JsonResponse
    {
        $actor = $this->viewer($request);
        $visit = $this->findOrder($order);
        $payload = ['order_id' => $visit->id, 'displayed_total_kobo' => $request->displayedTotal(), 'exception_reason' => $request->exceptionReason()];

        $result = $guard->run('user:'.$actor->id, (string) $request->attributes->get(RequireIdempotencyKey::ATTRIBUTE), $payload, function () use ($actor, $visit, $request, $finalise, $bills): IdempotentResult {
            $invoice = $finalise($actor, $visit, $request->displayedTotal(), $request->exceptionReason());

            return IdempotentResult::fresh(201, $bills->invoice($invoice));
        });

        return ApiResponse::fromIdempotent($result);
    }
}
