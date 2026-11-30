<?php

namespace App\Domain\Execution\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A whole visit was cancelled. Handled inside the same transaction, so
 * pending discount requests are withdrawn with it (SRS §6.4).
 */
final class VisitCancelled
{
    use Dispatchable;

    public function __construct(public readonly int $orderId) {}
}
