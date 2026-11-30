<?php

namespace App\Domain\Billing\Support;

/**
 * Net amount paid on a visit (SRS §7.6.5). Payments arrive in P5, which
 * binds its own implementation; Billing cannot depend on Payments.
 */
interface PaidSoFar
{
    public function forOrder(int $orderId): int;
}
