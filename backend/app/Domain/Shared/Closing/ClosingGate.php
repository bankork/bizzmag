<?php

namespace App\Domain\Shared\Closing;

use App\Models\User;

/**
 * FR-CASH-001 and FR-CASH-010, seen from the modules that move money.
 *
 * Every payment, refund and reversal calls ensureOpen() inside its own
 * transaction, after locking the visit. The Closing module makes sure the
 * person has a closing for that business day (a Draft, created on the
 * first money event) and refuses with 409 CLOSING_SUBMITTED while it is
 * Submitted or Approved. Payments depends on this interface, not on the
 * Closing module.
 */
interface ClosingGate
{
    /**
     * @throws ClosingSubmitted
     */
    public function ensureOpen(User $actor, int $businessId, string $businessDay): void;
}
