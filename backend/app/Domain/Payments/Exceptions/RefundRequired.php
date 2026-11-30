<?php

namespace App\Domain\Payments\Exceptions;

use App\Domain\Shared\Exceptions\DomainError;

/**
 * The change would leave the total below what was paid; a refund of at least the difference must come with it (FR-PAY-015, FR-INV-013). The context carries the amount.
 */
final class RefundRequired extends DomainError
{
    public function errorCode(): string
    {
        return 'REFUND_REQUIRED';
    }

    public function httpStatus(): int
    {
        return 409;
    }

    protected function defaultMessage(): string
    {
        return 'This change brings the bill below what the customer has paid. Give a refund of the difference with it.';
    }
}
