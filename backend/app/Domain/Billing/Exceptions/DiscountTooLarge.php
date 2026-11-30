<?php

namespace App\Domain\Billing\Exceptions;

use App\Domain\Shared\Exceptions\DomainError;

/**
 * A fixed discount became larger than its line or the bill, for example after an item was removed (FR-DIS-006).
 */
final class DiscountTooLarge extends DomainError
{
    public function errorCode(): string
    {
        return 'DISCOUNT_TOO_LARGE';
    }

    public function httpStatus(): int
    {
        return 422;
    }

    protected function defaultMessage(): string
    {
        return 'A discount is now larger than what it applies to. Change or remove it first.';
    }
}
