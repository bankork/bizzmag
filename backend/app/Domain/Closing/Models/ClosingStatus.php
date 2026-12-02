<?php

namespace App\Domain\Closing\Models;

/**
 * SRS §6 (closing): Draft → Submitted → Approved. An approver returns a
 * Submitted closing to Draft; the owner reopens an Approved one to Draft.
 */
enum ClosingStatus: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case Approved = 'approved';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Submitted => 'Submitted',
            self::Approved => 'Approved',
        };
    }

    /**
     * Money cannot be recorded by the person for that day (FR-CASH-010).
     */
    public function isClosed(): bool
    {
        return $this !== self::Draft;
    }
}
