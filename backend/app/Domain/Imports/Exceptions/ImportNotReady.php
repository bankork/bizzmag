<?php

namespace App\Domain\Imports\Exceptions;

use App\Domain\Shared\Exceptions\DomainError;

/**
 * Only a checked file with no rows in error can be imported (FR-IMP-003).
 */
final class ImportNotReady extends DomainError
{
    public function errorCode(): string
    {
        return 'IMPORT_NOT_CHECKED';
    }

    public function httpStatus(): int
    {
        return 409;
    }

    protected function defaultMessage(): string
    {
        return 'This file cannot be imported. Fix the rows with errors and upload it again.';
    }
}
