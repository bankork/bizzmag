<?php

namespace App\Domain\Billing\Support;

/**
 * Until payments exist (P5), nothing has been paid on any visit.
 */
final class NothingPaidYet implements PaidSoFar
{
    public function forOrder(int $orderId): int
    {
        return 0;
    }
}
