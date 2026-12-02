<?php

namespace App\Domain\Imports\Exceptions;

use App\Domain\Shared\Exceptions\DomainError;

/**
 * Saving the import went wrong part way, so nothing from it was kept
 * (FR-IMP-008). The message says which row stopped it.
 */
final class ImportFailed extends DomainError
{
    public function errorCode(): string
    {
        return 'IMPORT_FAILED';
    }

    public function httpStatus(): int
    {
        return 422;
    }

    protected function defaultMessage(): string
    {
        return 'Nothing was imported. Check the file again and try once more.';
    }
}
