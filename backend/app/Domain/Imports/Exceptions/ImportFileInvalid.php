<?php

namespace App\Domain\Imports\Exceptions;

use App\Domain\Shared\Exceptions\DomainError;

/**
 * The file cannot be read as the template: wrong type, unreadable, missing
 * or unknown columns, no rows or too many.
 */
final class ImportFileInvalid extends DomainError
{
    public function errorCode(): string
    {
        return 'IMPORT_FILE_INVALID';
    }

    public function httpStatus(): int
    {
        return 422;
    }

    protected function defaultMessage(): string
    {
        return 'This file does not match the template. Download the template and copy your rows into it.';
    }
}
