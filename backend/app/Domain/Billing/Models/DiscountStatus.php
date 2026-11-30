<?php

namespace App\Domain\Billing\Models;

/**
 * A discount is active (counted on the bill), pending (waiting for an
 * over-limit approval), removed or replaced, rejected, or withdrawn.
 */
enum DiscountStatus: string
{
    case Active = 'active';
    case Pending = 'pending';
    case Removed = 'removed';
    case Rejected = 'rejected';
    case Withdrawn = 'withdrawn';
}
