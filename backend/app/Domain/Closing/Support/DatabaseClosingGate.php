<?php

namespace App\Domain\Closing\Support;

use App\Domain\Closing\Models\CashierClosing;
use App\Domain\Closing\Models\ClosingStatus;
use App\Domain\Shared\Closing\ClosingGate;
use App\Domain\Shared\Closing\ClosingSubmitted;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Opens the person's Draft closing on their first money event of the day
 * (FR-CASH-001) and refuses money while it is Submitted or Approved
 * (FR-CASH-010).
 *
 * The closing row is locked FOR UPDATE inside the money action's
 * transaction. Submitting locks the same row, so a payment and a submit at
 * the same moment are serialised: either the payment commits first and is
 * counted in the frozen figures, or the submit commits first and the
 * payment is refused.
 */
final class DatabaseClosingGate implements ClosingGate
{
    public function ensureOpen(User $actor, int $businessId, string $businessDay): void
    {
        $status = $this->lockedStatus($actor->id, $businessId, $businessDay);

        if ($status === null) {
            $now = CarbonImmutable::now();
            DB::table('cashier_closings')->insertOrIgnore([
                'business_id' => $businessId,
                'user_id' => $actor->id,
                'business_day' => $businessDay,
                'status' => ClosingStatus::Draft->value,
                'version' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $status = $this->lockedStatus($actor->id, $businessId, $businessDay);
        }

        if ($status?->isClosed() === true) {
            throw new ClosingSubmitted;
        }
    }

    private function lockedStatus(int $userId, int $businessId, string $businessDay): ?ClosingStatus
    {
        $status = CashierClosing::query()->withoutGlobalScopes()
            ->where('business_id', $businessId)->where('user_id', $userId)->where('business_day', $businessDay)
            ->lockForUpdate()->value('status');

        return $status === null ? null : ($status instanceof ClosingStatus ? $status : ClosingStatus::from((string) $status));
    }
}
