<?php

namespace App\Domain\Billing\Models;

/**
 * Voided arrives with P5.
 */
enum InvoiceStatus: string
{
    case Finalised = 'finalised';
    case Voided = 'voided';
}
