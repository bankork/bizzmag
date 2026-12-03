<?php

namespace App\Domain\Bonus\Models;

/**
 * SRS §6.9: Calculated → Approved → Paid; Calculated or Approved → Voided.
 */
enum BonusStatus: string
{
    case Calculated = 'calculated';
    case Approved = 'approved';
    case Paid = 'paid';
    case Voided = 'voided';

    public function label(): string
    {
        return match ($this) {
            self::Calculated => 'Calculated',
            self::Approved => 'Approved',
            self::Paid => 'Paid',
            self::Voided => 'Voided',
        };
    }

    /**
     * Approved or paid: settled, so later changes become adjustments (BR-024).
     */
    public function isSettled(): bool
    {
        return $this === self::Approved || $this === self::Paid;
    }
}
