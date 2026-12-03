<?php

namespace App\Domain\Bonus\Models;

/**
 * How a bonus was paid out (P7 Q3).
 */
enum PayoutMethod: string
{
    case Cash = 'cash';
    case Transfer = 'transfer';

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Cash',
            self::Transfer => 'Transfer',
        };
    }
}
