<?php

namespace App\Domain\Execution\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * The recorded work on an item changed: recorded, joined, people edited,
 * split overridden, corrected or cancelled. Handled inside the same
 * transaction, so the staff credit of a billed line is rewritten
 * atomically with the change (ADR-03, DR-007).
 */
final class WorkChanged
{
    use Dispatchable;

    public function __construct(public readonly int $orderItemId) {}
}
