<?php

namespace App\Domain\Orders\Exceptions;

use App\Domain\Shared\Exceptions\DomainError;

/**
 * Money paid on a visit has to be refunded or reversed before the visit is
 * cancelled or its bill voided (SRS §6.1, FR-INV-015, §14.25).
 */
final class OrderHasPayments extends DomainError
{
    public function errorCode(): string
    {
        return 'ORDER_HAS_PAYMENTS';
    }

    public function httpStatus(): int
    {
        return 409;
    }

    protected function defaultMessage(): string
    {
        return 'Money has been paid on this visit. Refund or reverse it first.';
    }
}
