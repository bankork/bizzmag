<?php

namespace App\Domain\Execution\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Work was recorded after the bill (FR-EXE-013). If the service is not on
 * the bill this is R7, which the owner is told about. Dispatched only after
 * the change commits.
 */
final class LateWorkRecorded implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly int $executionId,
        public readonly int $actorId,
    ) {}
}
