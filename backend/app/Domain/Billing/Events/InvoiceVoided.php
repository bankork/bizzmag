<?php

namespace App\Domain\Billing\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * An invoice was voided (FR-INV-015). Handled inside the same transaction:
 * the staff credit of its revisions is superseded.
 */
final class InvoiceVoided
{
    use Dispatchable;

    public function __construct(public readonly int $invoiceId) {}
}
