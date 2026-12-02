<?php

namespace App\Domain\Closing\Exceptions;

use App\Domain\Shared\Exceptions\DomainError;

/**
 * Something the person must declare before submitting is missing (FR-CASH-003).
 */
final class DeclarationIncomplete extends DomainError
{
    public function errorCode(): string
    {
        return 'DECLARATION_INCOMPLETE';
    }

    public function httpStatus(): int
    {
        return 422;
    }

    protected function defaultMessage(): string
    {
        return 'Enter the cash you counted and the POS total, and confirm the transfer list, before submitting.';
    }
}
