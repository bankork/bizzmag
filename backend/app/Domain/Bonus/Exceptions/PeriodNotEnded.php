<?php

namespace App\Domain\Bonus\Exceptions;

use App\Domain\Shared\Exceptions\DomainError;

/**
 * A bonus can only be calculated for a period that has ended (FR-BON-019).
 */
final class PeriodNotEnded extends DomainError
{
    public function errorCode(): string
    {
        return 'PERIOD_NOT_ENDED';
    }

    public function httpStatus(): int
    {
        return 409;
    }

    protected function defaultMessage(): string
    {
        return 'This period has not finished yet. Bonuses are calculated once the period is over.';
    }
}
