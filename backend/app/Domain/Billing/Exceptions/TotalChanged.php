<?php

namespace App\Domain\Billing\Exceptions;

use App\Domain\Shared\Exceptions\DomainError;

/**
 * The total the screen showed is not the total now (FR-INV-005). The context carries the current breakdown.
 */
final class TotalChanged extends DomainError
{
    public function errorCode(): string
    {
        return 'TOTAL_CHANGED';
    }

    public function httpStatus(): int
    {
        return 409;
    }

    protected function defaultMessage(): string
    {
        return 'The total changed since you opened the bill. Check the new total and finalise again.';
    }
}
