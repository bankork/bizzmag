<?php

namespace App\Domain\Billing\Exceptions;

use App\Domain\Shared\Exceptions\DomainError;

/**
 * More has been paid than the bill would come to (FR-INV-016). Has something to check from P5.
 */
final class PaidExceedsTotal extends DomainError
{
    public function errorCode(): string
    {
        return 'NET_PAID_EXCEEDS_TOTAL';
    }

    public function httpStatus(): int
    {
        return 409;
    }

    protected function defaultMessage(): string
    {
        return 'More has been paid than this bill would come to. Refund the difference first.';
    }
}
