<?php

namespace App\Http\Controllers\Api\V1\System;

use App\Domain\Billing\Models\ApprovalRequest;
use App\Domain\Billing\Models\ApprovalStatus;
use App\Domain\Billing\Models\Invoice;
use App\Domain\Billing\Support\OwedInvoices;
use App\Domain\Bonus\Models\BonusCalculation;
use App\Domain\Bonus\Models\BonusStatus;
use App\Domain\Closing\Models\CashierClosing;
use App\Domain\Closing\Models\ClosingStatus;
use App\Domain\Orders\Models\ItemStatus;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Orders\Models\OrderStatus;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\Models\PaymentMethod;
use App\Domain\Payments\Models\TransferVerification;
use App\Domain\Reporting\Queries\Attention;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * What is waiting for the signed-in person, as counts for the admin
 * shortcuts and the menu badges. Each count is included only when the
 * person holds the permission that opens its page, so nothing here shows
 * more than the pages themselves.
 */
class WorkQueueController extends Controller
{
    public function __invoke(Request $request, Attention $attention): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $can = fn (string ...$permissions): bool => collect($permissions)->contains(fn (string $permission) => $user->checkPermissionTo($permission));
        $counts = [];

        if ($can('additional.decide', 'discount.approve')) {
            $counts['approvals'] = ($can('additional.decide') ? OrderItem::query()->where('status', ItemStatus::PendingApproval)
                ->whereHas('order', fn (Builder $order) => $order->where('status', OrderStatus::Open))->count() : 0)
                + ($can('discount.approve') ? ApprovalRequest::query()->where('subject_type', ApprovalRequest::DISCOUNT)->where('status', ApprovalStatus::Pending)
                    ->whereHas('order', fn (Builder $order) => $order->where('status', OrderStatus::Open))->count() : 0);
        }

        if ($can('invoice.view')) {
            $counts['unpaid_bills'] = Invoice::query()->tap(fn (Builder $query) => OwedInvoices::only($query->getQuery()))->count();
        }

        if ($can('closing.approve')) {
            $counts['closings_to_approve'] = CashierClosing::query()->where('status', ClosingStatus::Submitted)->count();
        }

        if ($can('transfer.verify')) {
            $counts['transfers_to_confirm'] = Payment::query()->where('method', PaymentMethod::Transfer)->whereDoesntHave('reversal')
                ->whereNotIn('id', TransferVerification::query()->select('payment_id'))->count();
        }

        if ($can('dashboard.view')) {
            $counts['review_queue'] = $attention->unreviewedCount();
        }

        if ($can('bonus.approve')) {
            $counts['bonuses_to_approve'] = BonusCalculation::query()->where('status', BonusStatus::Calculated)->count();
        }

        if ($can('bonus.pay')) {
            $counts['bonuses_to_pay'] = BonusCalculation::query()->where('status', BonusStatus::Approved)->count();
        }

        return ApiResponse::success($counts);
    }
}
