<?php

namespace App\Domain\Billing\Exceptions;

use App\Domain\Shared\Exceptions\DomainError;

/**
 * Ordinary finalisation is refused while R1 to R4 exist (BR-030, FR-REC-007). The context lists them.
 */
final class FinalisationBlocked extends DomainError
{
    public function errorCode(): string
    {
        return 'FINALISATION_BLOCKED';
    }

    public function httpStatus(): int
    {
        return 409;
    }

    protected function defaultMessage(): string
    {
        return 'Something on this visit stops the bill. Sort it out first, or ask a supervisor to finalise with an exception.';
    }
}
