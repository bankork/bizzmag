<?php

namespace App\Domain\Payments\Support;

use App\Models\User;

/**
 * FR-CASH-010: once a person's closing for a business day is submitted or
 * approved, they cannot record payments, refunds or reversals for that day
 * (409 CLOSING_SUBMITTED). Closings arrive in P6; until then nobody has a
 * submitted closing, so this always lets the action through. Every money
 * action already calls it, so P6 only fills in the check.
 */
final class ClosingGuard
{
    public function ensureOpen(User $actor, string $businessDay): void
    {
        // Filled in by P6 (cashier closing).
    }
}
