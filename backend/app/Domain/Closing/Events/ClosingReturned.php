<?php

namespace App\Domain\Closing\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A closing was returned to its owner with a reason. Dispatched only after the change commits.
 */
final class ClosingReturned implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly int $closingId,
        public readonly int $actorId,
    ) {}
}
