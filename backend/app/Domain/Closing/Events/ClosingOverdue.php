<?php

namespace App\Domain\Closing\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A closing from an earlier business day is still a Draft (morning reminder).
 */
final class ClosingOverdue
{
    use Dispatchable;

    public function __construct(public readonly int $closingId) {}
}
