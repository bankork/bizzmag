<?php

namespace App\Domain\Billing\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A discount above the requester's cap waits for approval (FR-ADD-008). Dispatched only after the change commits.
 */
final class DiscountApprovalRequested implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly int $approvalRequestId,
        public readonly int $actorId,
    ) {}
}
