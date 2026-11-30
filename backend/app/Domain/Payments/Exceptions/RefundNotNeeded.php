<?php

namespace App\Domain\Payments\Exceptions;

use App\Domain\Shared\Exceptions\DomainError;

/**
 * A refund was sent with a change that does not need one. A refund on its own is a separate action, so money is never given back by accident.
 */
final class RefundNotNeeded extends DomainError
{
    public function errorCode(): string
    {
        return 'REFUND_NOT_NEEDED';
    }

    public function httpStatus(): int
    {
        return 422;
    }

    protected function defaultMessage(): string
    {
        return 'No refund is needed for this change. Record a refund on its own if the customer is owed money.';
    }
}
