<?php

namespace App\Domain\Payments\Exceptions;

use App\Domain\Shared\Exceptions\DomainError;

/**
 * A payment cannot be more than the balance (FR-PAY-008). The context carries the balance.
 */
final class AmountExceedsBalance extends DomainError
{
    public function errorCode(): string
    {
        return 'AMOUNT_EXCEEDS_BALANCE';
    }

    public function httpStatus(): int
    {
        return 422;
    }

    protected function defaultMessage(): string
    {
        return 'The amount is more than the balance still owed.';
    }
}
