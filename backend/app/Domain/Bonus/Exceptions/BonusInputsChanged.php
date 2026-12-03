<?php

namespace App\Domain\Bonus\Exceptions;

use App\Domain\Shared\Exceptions\DomainError;

/**
 * Work in the period changed after the calculation, so it must be recalculated before approval.
 */
final class BonusInputsChanged extends DomainError
{
    public function errorCode(): string
    {
        return 'BONUS_INPUTS_CHANGED';
    }

    public function httpStatus(): int
    {
        return 409;
    }

    protected function defaultMessage(): string
    {
        return 'The work in this period changed after it was calculated. Calculate it again before approving.';
    }
}
