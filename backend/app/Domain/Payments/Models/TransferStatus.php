<?php

namespace App\Domain\Payments\Models;

/**
 * Whether the money of a bank transfer arrived (FR-PAY-013). A transfer is
 * Unverified until someone with transfer.verify decides; the latest
 * verification row wins (SRS §6.6).
 */
enum TransferStatus: string
{
    case Unverified = 'unverified';
    case Verified = 'verified';
    case Rejected = 'rejected';
}
