<?php

namespace App\Domain\Orders\Exceptions;

use App\Domain\Shared\Exceptions\DomainError;

/**
 * The visit is billed, so the change has to go through a bill correction (FR-ADD-011, FR-INV-007).
 */
final class AmendmentRequired extends DomainError
{
    public function errorCode(): string
    {
        return 'AMENDMENT_REQUIRED';
    }

    public function httpStatus(): int
    {
        return 409;
    }

    protected function defaultMessage(): string
    {
        return 'This visit is already billed. Approve the extra service in a bill correction.';
    }
}
