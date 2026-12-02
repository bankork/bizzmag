<?php

namespace App\Domain\Closing\Models;

enum ClosingEventKind: string
{
    case Submitted = 'submitted';
    case Returned = 'returned';
    case Approved = 'approved';
    case Reopened = 'reopened';

    public function label(): string
    {
        return match ($this) {
            self::Submitted => 'Submitted',
            self::Returned => 'Returned',
            self::Approved => 'Approved',
            self::Reopened => 'Reopened',
        };
    }
}
