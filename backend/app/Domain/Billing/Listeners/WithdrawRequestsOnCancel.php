<?php

namespace App\Domain\Billing\Listeners;

use App\Domain\Billing\Support\DiscountBook;
use App\Domain\Execution\Events\VisitCancelled;

/**
 * Pending discount requests lapse when their visit is cancelled (SRS
 * §6.4). Runs inside the cancellation's transaction.
 */
final class WithdrawRequestsOnCancel
{
    public function __construct(private readonly DiscountBook $book) {}

    public function handle(VisitCancelled $event): void
    {
        $this->book->withdrawPending($event->orderId, null, 'The visit was cancelled', allScopes: true);
    }
}
