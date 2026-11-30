<?php

namespace App\Domain\Billing\Exceptions;

use App\Domain\Shared\Exceptions\DomainError;

/**
 * The approver's own cap must cover the discount (SRS §6.4).
 */
final class ApproverCapExceeded extends DomainError
{
    public function errorCode(): string
    {
        return 'APPROVER_CAP_EXCEEDED';
    }

    public function httpStatus(): int
    {
        return 403;
    }

    protected function defaultMessage(): string
    {
        return 'This discount is above your own limit, so someone with a higher limit has to approve it.';
    }
}
