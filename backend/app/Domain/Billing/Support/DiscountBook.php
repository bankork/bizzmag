<?php

namespace App\Domain\Billing\Support;

use App\Domain\Billing\Models\ApprovalRequest;
use App\Domain\Billing\Models\ApprovalStatus;
use App\Domain\Billing\Models\Discount;
use App\Domain\Billing\Models\DiscountStatus;
use Illuminate\Database\Eloquent\Builder;

/**
 * Bookkeeping shared by the discount commands: one active discount per
 * line and one for the bill (P4 Q2). Replaced discounts and withdrawn
 * requests stay on record with a reason.
 */
final class DiscountBook
{
    public const REPLACED = 'Replaced by a new discount';

    /**
     * Mark the active discount in a scope as removed, if there is one.
     */
    public function retireActive(int $orderId, ?int $orderItemId, int $actorId, string $reason = self::REPLACED): ?Discount
    {
        $active = $this->scope($orderId, $orderItemId)->where('status', DiscountStatus::Active)->first();

        $active?->forceFill([
            'status' => DiscountStatus::Removed,
            'removed_by' => $actorId,
            'removed_at' => now(),
            'removed_reason' => $reason,
        ])->save();

        return $active;
    }

    /**
     * Withdraw pending requests: in one scope, or on the whole visit when
     * $allScopes is true (SRS §6.4, the visit is billed or cancelled).
     *
     * @return list<int> The withdrawn approval request IDs.
     */
    public function withdrawPending(int $orderId, ?int $orderItemId, string $reason, bool $allScopes = false): array
    {
        $query = $allScopes
            ? Discount::query()->where('service_order_id', $orderId)
            : $this->scope($orderId, $orderItemId);
        $pending = $query->where('status', DiscountStatus::Pending)->get();
        $withdrawn = [];

        foreach ($pending as $discount) {
            $discount->forceFill(['status' => DiscountStatus::Withdrawn, 'removed_at' => now(), 'removed_reason' => $reason])->save();

            if ($discount->approval_request_id !== null) {
                ApprovalRequest::query()->whereKey($discount->approval_request_id)->where('status', ApprovalStatus::Pending)
                    ->update(['status' => ApprovalStatus::Withdrawn, 'decision_reason' => $reason, 'decided_at' => now(), 'updated_at' => now()]);
                $withdrawn[] = $discount->approval_request_id;
            }
        }

        return $withdrawn;
    }

    /**
     * @return Builder<Discount>
     */
    private function scope(int $orderId, ?int $orderItemId): Builder
    {
        return Discount::query()->where('service_order_id', $orderId)
            ->when($orderItemId === null, fn (Builder $query) => $query->whereNull('order_item_id'),
                fn (Builder $query) => $query->where('order_item_id', $orderItemId));
    }
}
