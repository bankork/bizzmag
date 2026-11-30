<?php

namespace App\Domain\Billing\Exceptions;

use App\Domain\Shared\Exceptions\DomainError;

/**
 * A visit with no billable line cannot be finalised (P4 plan, section 9).
 */
final class NothingToBill extends DomainError
{
    public function errorCode(): string
    {
        return 'NOTHING_TO_BILL';
    }

    public function httpStatus(): int
    {
        return 422;
    }

    protected function defaultMessage(): string
    {
        return 'Nothing on this visit can be billed. Cancel the visit instead.';
    }
}
