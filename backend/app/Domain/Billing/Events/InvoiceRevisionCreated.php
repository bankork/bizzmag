<?php

namespace App\Domain\Billing\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A new invoice revision exists. Handled inside the same transaction, so
 * the staff credit is written atomically with the bill (ADR-03, DR-007).
 */
final class InvoiceRevisionCreated
{
    use Dispatchable;

    public function __construct(public readonly int $invoiceRevisionId) {}
}
