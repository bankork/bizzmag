<?php

namespace App\Domain\Payments\Exceptions;

use App\Domain\Shared\Exceptions\DomainError;

/**
 * A payment keeps the first proof given for it, so evidence cannot be swapped later.
 */
final class ProofAlreadyAttached extends DomainError
{
    public function errorCode(): string
    {
        return 'PROOF_ALREADY_ATTACHED';
    }

    public function httpStatus(): int
    {
        return 409;
    }

    protected function defaultMessage(): string
    {
        return 'This payment already has its proof. It cannot be replaced.';
    }
}
