<?php

namespace App\Domain\Shared\Payments;

use App\Models\User;

/**
 * What the modules that change a visit need to know about its money,
 * without depending on the Payments module, which implements it.
 *
 * Callers hold the visit lock (SRS §7.7.2), so the answer cannot change
 * before their transaction commits.
 */
interface VisitMoney
{
    /**
     * Payments minus reversed payments minus refunds (SRS §7.6.5).
     */
    public function netPaid(int $orderId): int;

    /**
     * Net paid for many visits at once (staff figures and bonuses).
     *
     * @param  list<int>  $orderIds
     * @return array<int, int> Order ID => net paid.
     */
    public function netPaidFor(array $orderIds): array;

    /**
     * Call after a change that may lower the visit's total, inside the same
     * transaction. When the total is now below what was paid, a refund of
     * at least the difference must come with the change and is recorded
     * here; without one the change is refused with REFUND_REQUIRED and the
     * amount (FR-PAY-015, FR-INV-013). A refund that is not needed is refused.
     *
     * @param  int|null  $totalKobo  The total after the change, when the caller already knows it.
     * @return int|null The ID of the refund recorded, if any.
     */
    public function settle(User $actor, int $orderId, ?RefundIntent $refund, string $reason, ?int $totalKobo = null): ?int;
}
