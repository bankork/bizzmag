<?php

namespace App\Domain\Billing\Models;

/**
 * A voided invoice keeps its number and stays on record; its visit can be
 * billed again under a new number (FR-INV-015).
 */
enum InvoiceStatus: string
{
    case Finalised = 'finalised';
    case Voided = 'voided';
}
