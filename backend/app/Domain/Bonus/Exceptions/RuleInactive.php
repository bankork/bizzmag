<?php

namespace App\Domain\Bonus\Exceptions;

use App\Domain\Shared\Exceptions\DomainError;

/**
 * An inactive rule cannot be calculated (SRS §6.9).
 */
final class RuleInactive extends DomainError
{
    public function errorCode(): string
    {
        return 'RULE_INACTIVE';
    }

    public function httpStatus(): int
    {
        return 409;
    }

    protected function defaultMessage(): string
    {
        return 'This bonus rule is switched off. Switch it on to calculate it.';
    }
}
