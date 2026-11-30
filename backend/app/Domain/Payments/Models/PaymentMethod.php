<?php

namespace App\Domain\Payments\Models;

/**
 * How money was paid or given back (FR-PAY-002 to 004, P5 Q3). No online
 * gateway in the MVP (INT-001).
 */
enum PaymentMethod: string
{
    case Cash = 'cash';
    case Pos = 'pos';
    case Transfer = 'transfer';

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Cash',
            self::Pos => 'POS',
            self::Transfer => 'Bank transfer',
        };
    }
}
