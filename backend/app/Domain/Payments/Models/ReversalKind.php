<?php

namespace App\Domain\Payments\Models;

/**
 * Why a payment was reversed. Reversals made by rejecting a transfer are
 * left out of the cashier's closing and listed separately (FR-CASH-002).
 */
enum ReversalKind: string
{
    case Manual = 'manual';
    case TransferRejected = 'transfer_rejected';
}
