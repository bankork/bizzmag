<?php

namespace App\Domain\Billing\Actions;

use App\Domain\Billing\Models\ApprovalRequest;
use App\Domain\Billing\Models\ApprovalStatus;
use App\Domain\Billing\Models\Discount;
use App\Domain\Billing\Models\DiscountStatus;
use App\Domain\Orders\Exceptions\AlreadyDecided;
use App\Domain\Orders\Support\EloquentOrderLock;
use App\Domain\Shared\Audit\AuditEntry;
use App\Domain\Shared\Audit\AuditRecorder;
use App\Domain\Shared\Exceptions\AccessDenied;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The person who asked for an over-limit discount takes the request back
 * before it is decided (SRS §6.4).
 */
final class WithdrawDiscountRequest
{
    public function __construct(
        private readonly EloquentOrderLock $orders,
        private readonly AuditRecorder $audit,
    ) {}

    public function __invoke(User $actor, ApprovalRequest $request): ApprovalRequest
    {
        return DB::transaction(function () use ($actor, $request): ApprovalRequest {
            $this->orders->lock($request->service_order_id);
            $request = ApprovalRequest::query()->findOrFail($request->id);

            if ($request->requested_by !== $actor->id) {
                throw AccessDenied::missing('requester');
            }

            if ($request->status !== ApprovalStatus::Pending) {
                throw new AlreadyDecided;
            }

            Discount::query()->whereKey($request->subject_id)->firstOrFail()
                ->forceFill(['status' => DiscountStatus::Withdrawn, 'removed_at' => now(), 'removed_reason' => 'Withdrawn by the person who asked'])->save();
            $request->forceFill(['status' => ApprovalStatus::Withdrawn, 'decided_at' => now()])->save();

            $this->audit->record(new AuditEntry('discount.approval_withdrawn', 'discount', $request->subject_id,
                before: ['status' => DiscountStatus::Pending->value], after: ['status' => DiscountStatus::Withdrawn->value],
                actorId: $actor->id, orderId: $request->service_order_id));

            return $request;
        });
    }
}
