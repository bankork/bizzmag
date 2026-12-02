<?php

namespace App\Console\Commands;

use App\Domain\Business\Models\Business;
use App\Domain\Closing\Actions\RemindOverdueClosings;
use App\Domain\Shared\Tenancy\CurrentBusiness;
use Illuminate\Console\Command;

/**
 * Each morning, reminds people whose end of day from an earlier day is still
 * a Draft, and their approvers (FR-CASH-001, plan Q3). Run by the
 * scheduler; safe to run by hand.
 */
class RemindClosingsCommand extends Command
{
    protected $signature = 'app:remind-closings';

    protected $description = 'Remind people about end-of-day closings still in Draft from earlier days';

    public function handle(RemindOverdueClosings $remind, CurrentBusiness $current): int
    {
        Business::query()->orderBy('id')->each(function (Business $business) use ($remind, $current): void {
            $count = $current->within($business->id, fn (): int => $remind($business->id));
            $this->line("{$business->name}: {$count} closing(s) still in Draft from earlier days.");
        });

        return self::SUCCESS;
    }
}
