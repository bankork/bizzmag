<?php

namespace App\Domain\Billing\Exceptions;

use App\Domain\Shared\Exceptions\DomainError;

/**
 * An R4 decision on a service that has no undecided work on it.
 */
final class DecisionNotNeeded extends DomainError
{
    public function errorCode(): string
    {
        return 'NOT_NEEDED';
    }

    public function httpStatus(): int
    {
        return 422;
    }

    protected function defaultMessage(): string
    {
        return 'There is nothing to decide for this service.';
    }
}
