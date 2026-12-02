<?php

namespace App\Domain\Payments\Support;

use App\Domain\Shared\Closing\ClosingGate;
use App\Models\User;

/**
 * FR-CASH-010: once a person's closing for a business day is submitted or
 * approved, they cannot record payments, refunds or reversals for that day
 * (409 CLOSING_SUBMITTED). Called by every money action inside its
 * transaction, after the visit is locked; the first money event of the day
 * also opens the person's Draft closing (FR-CASH-001).
 */
final class ClosingGuard
{
    public function __construct(private readonly ClosingGate $gate) {}

    public function ensureOpen(User $actor, int $businessId, string $businessDay): void
    {
        $this->gate->ensureOpen($actor, $businessId, $businessDay);
    }
}
