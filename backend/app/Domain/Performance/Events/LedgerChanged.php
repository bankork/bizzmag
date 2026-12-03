<?php

namespace App\Domain\Performance\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Staff credit on one bill was written or replaced, inside the transaction
 * that caused it (a bill, a correction, changed work, a void). The Bonus
 * module turns changes to periods already approved or paid into
 * adjustments (FR-BON-020).
 */
final class LedgerChanged
{
    use Dispatchable;

    /**
     * @param  list<int>  $employeeIds  People whose credit on the bill was replaced or written.
     */
    public function __construct(
        public readonly int $businessId,
        public readonly int $invoiceId,
        public readonly array $employeeIds,
    ) {}
}
