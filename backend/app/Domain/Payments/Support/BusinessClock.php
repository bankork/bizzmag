<?php

namespace App\Domain\Payments\Support;

use App\Domain\Business\Models\Business;
use App\Domain\Shared\Time\BusinessDay;
use Carbon\CarbonImmutable;

/**
 * Time in the salon's timezone. A money event belongs to the business day
 * it happened on; the P6 closing groups payments, refunds and reversals by
 * it (FR-REF-008).
 */
final class BusinessClock
{
    public function today(int $businessId): string
    {
        return (string) BusinessDay::fromInstant(CarbonImmutable::now(), $this->timezone($businessId));
    }

    public function now(int $businessId): CarbonImmutable
    {
        return CarbonImmutable::now()->setTimezone($this->timezone($businessId));
    }

    private function timezone(int $businessId): string
    {
        return Business::query()->findOrFail($businessId)->timezone;
    }
}
