<?php

namespace App\Domain\Closing\Exceptions;

use App\Domain\Shared\Exceptions\DomainError;

/**
 * The closing is Submitted or Approved, or belongs to someone else, so it cannot be changed.
 */
final class ClosingNotEditable extends DomainError
{
    public function errorCode(): string
    {
        return 'CLOSING_NOT_EDITABLE';
    }

    public function httpStatus(): int
    {
        return 409;
    }

    protected function defaultMessage(): string
    {
        return 'This end of day is not open for changes. Only a Draft can be changed.';
    }
}
