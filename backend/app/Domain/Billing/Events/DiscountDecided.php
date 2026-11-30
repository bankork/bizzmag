<?php

namespace App\Domain\Billing\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * An over-limit discount was approved or rejected (FR-ADD-009). Dispatched only after the change commits.
 */
final class DiscountDecided implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly int $approvalRequestId,
        public readonly bool $approved,
        public readonly int $actorId,
    ) {}
}
