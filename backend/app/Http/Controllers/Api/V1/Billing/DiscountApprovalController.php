<?php

namespace App\Http\Controllers\Api\V1\Billing;

use App\Domain\Billing\Actions\DecideDiscount;
use App\Domain\Billing\Actions\WithdrawDiscountRequest;
use App\Domain\Billing\Models\ApprovalRequest;
use App\Domain\Shared\Exceptions\RecordNotFound;
use App\Http\Controllers\Api\V1\Concerns\FindsVisits;
use App\Http\Controllers\Controller;
use App\Http\Presenters\BillPresenter;
use App\Http\Requests\V1\Orders\OptionalReasonRequest;
use App\Http\Requests\V1\ReasonRequest;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Decisions on over-limit discounts (SRS §6.4). Each answers with the
 * visit's bill as it now stands.
 */
class DiscountApprovalController extends Controller
{
    use FindsVisits;

    public function approve(OptionalReasonRequest $request, int $approvalRequest, DecideDiscount $decide, BillPresenter $bills): JsonResponse
    {
        $found = $this->findRequest($approvalRequest);
        $decide->approve($this->viewer($request), $found, $request->reason());

        return ApiResponse::success($bills->preview($this->findOrder($found->service_order_id), $this->viewer($request)));
    }

    public function reject(ReasonRequest $request, int $approvalRequest, DecideDiscount $decide, BillPresenter $bills): JsonResponse
    {
        $found = $this->findRequest($approvalRequest);
        $decide->reject($this->viewer($request), $found, $request->reason());

        return ApiResponse::success($bills->preview($this->findOrder($found->service_order_id), $this->viewer($request)));
    }

    public function withdraw(Request $request, int $approvalRequest, WithdrawDiscountRequest $withdraw, BillPresenter $bills): JsonResponse
    {
        $found = $this->findRequest($approvalRequest);
        $withdraw($this->viewer($request), $found);

        return ApiResponse::success($bills->preview($this->findOrder($found->service_order_id), $this->viewer($request)));
    }

    private function findRequest(int $id): ApprovalRequest
    {
        return ApprovalRequest::query()->whereKey($id)->where('subject_type', ApprovalRequest::DISCOUNT)->first() ?? throw new RecordNotFound;
    }
}
