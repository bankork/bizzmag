<?php

namespace App\Domain\Shared\Closing;

use App\Domain\Shared\Exceptions\DomainError;

/**
 * The person has submitted their end of day for this business day, so they
 * cannot record more money for it (FR-CASH-010).
 */
final class ClosingSubmitted extends DomainError
{
    public function errorCode(): string
    {
        return 'CLOSING_SUBMITTED';
    }

    public function httpStatus(): int
    {
        return 409;
    }

    protected function defaultMessage(): string
    {
        return 'You have already submitted your end of day for today, so you cannot record more money for it. Ask a supervisor to return your closing if this payment belongs to today.';
    }
}
