<?php

namespace App\Domain\Closing\Actions;

use App\Domain\Closing\Events\ClosingOverdue;
use App\Domain\Closing\Models\CashierClosing;
use App\Domain\Closing\Models\ClosingStatus;
use App\Domain\Payments\Support\BusinessClock;

/**
 * The morning reminder (plan Q3: remind, do not block): every Draft closing
 * from an earlier business day in the current business, oldest first. The
 * person and the approvers are notified; nothing is blocked.
 */
final class RemindOverdueClosings
{
    public function __construct(private readonly BusinessClock $clock) {}

    /**
     * @return int How many closings were overdue.
     */
    public function __invoke(int $businessId): int
    {
        $today = $this->clock->today($businessId);
        $overdue = CashierClosing::query()->where('status', ClosingStatus::Draft)->where('business_day', '<', $today)
            ->orderBy('business_day')->orderBy('id')->pluck('id');

        foreach ($overdue as $closingId) {
            ClosingOverdue::dispatch((int) $closingId);
        }

        return $overdue->count();
    }
}
