<?php

namespace App\Domain\Orders\Exceptions;

use App\Domain\Shared\Exceptions\DomainError;

/**
 * The visit is billed, so the change has to go through an amendment (FR-ADD-011), which arrives in P5.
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
        return 'This visit is already billed. Approving it needs an invoice amendment, which comes with the next update.';
    }
}
