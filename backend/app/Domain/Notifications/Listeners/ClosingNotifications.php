<?php

namespace App\Domain\Notifications\Listeners;

use App\Domain\Closing\Events\ClosingOverdue;
use App\Domain\Closing\Events\ClosingReturned;
use App\Domain\Closing\Events\ClosingSubmittedForReview;
use App\Domain\Closing\Models\CashierClosing;
use App\Domain\Closing\Models\ClosingEvent;
use App\Domain\Notifications\Support\NotificationWriter;
use App\Domain\Notifications\Support\Recipients;
use Carbon\CarbonImmutable;
use Illuminate\Events\Dispatcher;

/**
 * End-of-day notifications (FR-NOT-002): a submitted closing to the
 * approvers, a returned or reopened one to its owner, and the morning
 * reminder for Drafts left from earlier days. No amounts (FR-NOT-004).
 */
final class ClosingNotifications
{
    public function __construct(
        private readonly Recipients $recipients,
        private readonly NotificationWriter $writer,
    ) {}

    public function subscribe(Dispatcher $events): void
    {
        $events->listen(ClosingSubmittedForReview::class, [self::class, 'submitted']);
        $events->listen(ClosingReturned::class, [self::class, 'returned']);
        $events->listen(ClosingOverdue::class, [self::class, 'overdue']);
    }

    public function submitted(ClosingSubmittedForReview $event): void
    {
        $closing = CashierClosing::query()->with('user')->findOrFail($event->closingId);

        $this->writer->send($this->recipients->withPermission('closing.approve'), 'closing.submitted',
            "End of day submitted: {$closing->user->name}", $this->day($closing).'. Waiting for approval.',
            $this->data($closing, 'approver'), $event->actorId);
    }

    public function returned(ClosingReturned $event): void
    {
        $closing = CashierClosing::query()->findOrFail($event->closingId);
        $reason = ClosingEvent::query()->where('cashier_closing_id', $closing->id)->latest('id')->value('reason');

        $this->writer->send($this->recipients->users([$closing->user_id]), 'closing.returned',
            'Your end of day was returned: '.$this->day($closing), $reason === null ? null : 'Reason: '.$reason,
            $this->data($closing, 'self'), $event->actorId);
    }

    public function overdue(ClosingOverdue $event): void
    {
        $closing = CashierClosing::query()->with('user')->findOrFail($event->closingId);

        $this->writer->send($this->recipients->users([$closing->user_id]), 'closing.overdue',
            'Your end of day is not submitted: '.$this->day($closing), 'Count your cash and submit it on the End of day screen.',
            $this->data($closing, 'self'));
        $this->writer->send(array_values(array_diff($this->recipients->withPermission('closing.approve'), [$closing->user_id])), 'closing.overdue',
            "End of day not submitted: {$closing->user->name}", $this->day($closing).' is still a Draft.',
            $this->data($closing, 'approver'));
    }

    private function day(CashierClosing $closing): string
    {
        return CarbonImmutable::parse($closing->business_day)->format('D j M Y');
    }

    /**
     * The audience lets the app open End of day for the person and
     * Closings for approvers (navigation review N7).
     *
     * @return array<string, int|string>
     */
    private function data(CashierClosing $closing, string $audience): array
    {
        return ['closing_id' => $closing->id, 'business_day' => $closing->business_day, 'audience' => $audience];
    }
}
