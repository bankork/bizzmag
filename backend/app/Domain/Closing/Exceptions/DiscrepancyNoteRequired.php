<?php

namespace App\Domain\Closing\Exceptions;

use App\Domain\Shared\Exceptions\DomainError;

/**
 * A discrepancy must have a note before submission (FR-CASH-007).
 */
final class DiscrepancyNoteRequired extends DomainError
{
    public function errorCode(): string
    {
        return 'DISCREPANCY_NOTE_REQUIRED';
    }

    public function httpStatus(): int
    {
        return 422;
    }

    protected function defaultMessage(): string
    {
        return 'Your figures differ from what the system expected. Add a note that explains the difference.';
    }
}
