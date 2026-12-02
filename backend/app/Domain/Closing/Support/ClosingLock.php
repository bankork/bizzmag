<?php

namespace App\Domain\Closing\Support;

use App\Domain\Closing\Models\CashierClosing;
use App\Domain\Shared\Exceptions\NotInTransaction;
use App\Domain\Shared\Exceptions\RecordNotFound;
use Illuminate\Support\Facades\DB;

/**
 * Locks one closing row FOR UPDATE. The money actions lock the same row
 * through the closing gate, so changes to a closing and money for that
 * person and day never interleave.
 */
final class ClosingLock
{
    public function lock(int $closingId): CashierClosing
    {
        if (DB::transactionLevel() === 0) {
            throw new NotInTransaction;
        }

        return CashierClosing::query()->whereKey($closingId)->lockForUpdate()->first() ?? throw new RecordNotFound;
    }
}
