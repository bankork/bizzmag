<?php

namespace App\Domain\Payments\Exceptions;

use App\Domain\Shared\Exceptions\DomainError;

/**
 * Refunds never exceed the net amount paid (FR-REF-007, SRS §7.6.5).
 */
final class RefundExceedsNetPaid extends DomainError
{
    public function errorCode(): string
    {
        return 'REFUND_EXCEEDS_NET_PAID';
    }

    public function httpStatus(): int
    {
        return 422;
    }

    protected function defaultMessage(): string
    {
        return 'A refund cannot be more than what has been paid.';
    }
}
