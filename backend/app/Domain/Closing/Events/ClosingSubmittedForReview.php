<?php

namespace App\Domain\Closing\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A closing was submitted and waits for an approver. Dispatched only after the change commits.
 */
final class ClosingSubmittedForReview implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly int $closingId,
        public readonly int $actorId,
    ) {}
}
