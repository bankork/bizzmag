<?php

namespace App\Domain\Billing\Queries;

/**
 * The reconciliation codes (SRS §4.9, FR-REC-002). R1 to R4 stop ordinary
 * finalisation; the others are for information.
 */
enum Discrepancy: string
{
    case R1 = 'R1';
    case R2 = 'R2';
    case R3 = 'R3';
    case R4 = 'R4';
    case R5 = 'R5';
    case R6 = 'R6';
    case R7 = 'R7';
    case R8 = 'R8';
    case R9 = 'R9';

    public function isBlocking(): bool
    {
        return in_array($this, [self::R1, self::R2, self::R3, self::R4], true);
    }

    public function isHighPriority(): bool
    {
        return $this === self::R7;
    }

    /**
     * Plain words for the desk.
     */
    public function label(): string
    {
        return match ($this) {
            self::R1 => 'Not recorded by anyone yet',
            self::R2 => 'Recorded work is disputed',
            self::R3 => 'Extra service waiting for approval',
            self::R4 => 'Work recorded on a removed service',
            self::R5 => 'Work recorded on a rejected extra service',
            self::R6 => 'Done by someone who was not assigned',
            self::R7 => 'Work recorded after the bill on a service that is not on it',
            self::R8 => 'Price changed',
            self::R9 => 'Billed with an exception',
        };
    }
}
