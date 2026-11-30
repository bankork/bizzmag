<?php

namespace App\Domain\Execution\Support;

use App\Domain\Execution\Exceptions\LateWindowClosed;
use App\Domain\Orders\Exceptions\OrderNotOpen;
use App\Domain\Orders\Models\OrderStatus;
use App\Domain\Orders\Models\ServiceOrder;
use App\Domain\Shared\Exceptions\AccessDenied;
use App\Models\User;

/**
 * When work can still be recorded on a visit (FR-EXE-013): while it is
 * open, and after finalisation until the late window ends. After that only
 * execution.submit_late may record.
 *
 * Changing who is on a record after the bill is a supervisor's job
 * (FR-ATTR-013, P4 Q3): it needs execution.submit_late or
 * execution.correct, so credit never moves after billing without a
 * second pair of eyes.
 */
final class SubmissionWindow
{
    /**
     * @return bool Whether the work is recorded after finalisation (late).
     */
    public function check(ServiceOrder $order, User $actor): bool
    {
        if ($order->status === OrderStatus::Open) {
            return false;
        }

        if ($order->status === OrderStatus::Cancelled) {
            throw new OrderNotOpen;
        }

        $withinWindow = $order->late_window_ends_at !== null && now()->lessThanOrEqualTo($order->late_window_ends_at);

        if (! $withinWindow && ! $actor->checkPermissionTo('execution.submit_late')) {
            throw new LateWindowClosed;
        }

        return true;
    }

    /**
     * Joining, or the person who recorded the work changing who is on it.
     */
    public function checkPeopleChange(ServiceOrder $order, User $actor): void
    {
        if ($order->status === OrderStatus::Cancelled) {
            throw new OrderNotOpen;
        }

        if ($order->status === OrderStatus::Open) {
            return;
        }

        if (! $actor->checkPermissionTo('execution.submit_late') && ! $actor->checkPermissionTo('execution.correct')) {
            $denied = new AccessDenied('This visit is billed. Ask a supervisor to change who worked on this service.');
            $denied->permission = 'execution.submit_late';

            throw $denied;
        }
    }
}
