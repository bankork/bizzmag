<?php

namespace App\Domain\Payments\Models;

/**
 * Worked out from the figures, never stored (SRS §7.6.5).
 */
enum PaymentStatus: string
{
    case Unpaid = 'unpaid';
    case PartiallyPaid = 'partially_paid';
    case Paid = 'paid';

    public static function of(int $totalKobo, int $netPaidKobo): self
    {
        if ($netPaidKobo <= 0) {
            return self::Unpaid;
        }

        return $netPaidKobo >= $totalKobo ? self::Paid : self::PartiallyPaid;
    }
}
