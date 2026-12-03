<?php

namespace App\Domain\Payments\Support;

use App\Domain\Billing\Support\PaidSoFar;
use App\Domain\Orders\Models\ServiceOrder;
use App\Domain\Payments\Actions\IssueRefund;
use App\Domain\Payments\Exceptions\RefundNotNeeded;
use App\Domain\Payments\Exceptions\RefundRequired;
use App\Domain\Payments\Models\PaymentMethod;
use App\Domain\Shared\Payments\RefundIntent;
use App\Domain\Shared\Payments\VisitMoney;
use App\Models\User;

/**
 * The Payments module's answer to "what was paid on this visit" and "does
 * this change need a refund", for the modules that may not depend on it
 * (Billing, Orders, Execution).
 */
final class PaymentsVisitMoney implements PaidSoFar, VisitMoney
{
    public function __construct(
        private readonly Balances $balances,
        private readonly IssueRefund $refunds,
    ) {}

    public function forOrder(int $orderId): int
    {
        return $this->balances->netPaid($orderId);
    }

    public function netPaid(int $orderId): int
    {
        return $this->balances->netPaid($orderId);
    }

    public function netPaidFor(array $orderIds): array
    {
        return $this->balances->netPaidFor($orderIds);
    }

    public function settle(User $actor, int $orderId, ?RefundIntent $refund, string $reason, ?int $totalKobo = null): ?int
    {
        $order = ServiceOrder::query()->findOrFail($orderId);
        $total = $totalKobo ?? $this->balances->currentTotal($order);
        $netPaid = $this->balances->netPaid($orderId);
        $shortfall = $netPaid - $total;

        if ($shortfall <= 0) {
            if ($refund !== null) {
                throw new RefundNotNeeded;
            }

            return null;
        }

        if ($refund === null || $refund->amountKobo < $shortfall) {
            throw new RefundRequired(context: ['refund_kobo' => $shortfall, 'total_kobo' => $total, 'paid_kobo' => $netPaid]);
        }

        return $this->refunds->record($actor, $order, $refund->amountKobo, PaymentMethod::from($refund->method), $reason, 'change')->id;
    }
}
