<?php

namespace App\Domain\Documents\Exceptions;

use App\Domain\Shared\Exceptions\DomainError;

/**
 * A share link that has expired, was revoked or never existed (SEC-022).
 * The three cases answer the same, so a guess learns nothing.
 */
final class LinkExpired extends DomainError
{
    public function errorCode(): string
    {
        return 'LINK_EXPIRED';
    }

    public function httpStatus(): int
    {
        return 410;
    }

    protected function defaultMessage(): string
    {
        return 'This link has expired or was withdrawn. Ask the salon to send the document again.';
    }
}
