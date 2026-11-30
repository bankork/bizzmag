<?php

namespace App\Domain\Billing\Models;

/**
 * An over-limit discount request (SRS §6.4).
 */
enum ApprovalStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Withdrawn = 'withdrawn';
}
