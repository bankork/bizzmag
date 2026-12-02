<?php

namespace App\Domain\Closing\Actions;

use App\Domain\Closing\Events\ClosingReturned;
use App\Domain\Closing\Models\CashierClosing;
use App\Domain\Closing\Models\ClosingEvent;
use App\Domain\Closing\Models\ClosingEventKind;
use App\Domain\Closing\Models\ClosingStatus;
use App\Domain\Closing\Support\ClosingLock;
use App\Domain\Identity\Support\SegregationOfDuties;
use App\Domain\Shared\Audit\AuditEntry;
use App\Domain\Shared\Audit\AuditRecorder;
use App\Domain\Shared\Exceptions\InvalidTransition;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * An approver's decisions on a closing (FR-CASH-008, FR-CASH-010, §14.8):
 *
 * - approve: Submitted → Approved;
 * - return (reason): Submitted → Draft, so the person can correct and
 *   resubmit; their earlier frozen lines stay;
 * - reopen (reason, owner only by permission): Approved → Draft.
 *
 * Nobody approves or returns their own closing (BR-040); the owner is
 * exempt and the exemption is flagged. Reopening is the owner's own check.
 */
final class DecideClosing
{
    public function __construct(
        private readonly ClosingLock $closings,
        private readonly SegregationOfDuties $duties,
        private readonly AuditRecorder $audit,
    ) {}

    public function approve(User $actor, int $closingId): CashierClosing
    {
        return DB::transaction(function () use ($actor, $closingId): CashierClosing {
            $closing = $this->expect($this->closings->lock($closingId), ClosingStatus::Submitted, 'Only a submitted end of day can be approved.');
            $exempt = $this->duties->check($actor, [$closing->user_id]);

            $closing->fill(['status' => ClosingStatus::Approved, 'approved_by' => $actor->id, 'approved_at' => CarbonImmutable::now(), 'version' => $closing->version + 1])->save();

            return $this->record($closing, ClosingEventKind::Approved, $actor, null, $exempt, ClosingStatus::Submitted);
        }, 3);
    }

    public function return(User $actor, int $closingId, string $reason): CashierClosing
    {
        return DB::transaction(function () use ($actor, $closingId, $reason): CashierClosing {
            $closing = $this->expect($this->closings->lock($closingId), ClosingStatus::Submitted, 'Only a submitted end of day can be returned.');
            $exempt = $this->duties->check($actor, [$closing->user_id]);

            $closing->fill(['status' => ClosingStatus::Draft, 'version' => $closing->version + 1])->save();
            ClosingReturned::dispatch($closing->id, $actor->id);

            return $this->record($closing, ClosingEventKind::Returned, $actor, $reason, $exempt, ClosingStatus::Submitted);
        }, 3);
    }

    public function reopen(User $actor, int $closingId, string $reason): CashierClosing
    {
        return DB::transaction(function () use ($actor, $closingId, $reason): CashierClosing {
            $closing = $this->expect($this->closings->lock($closingId), ClosingStatus::Approved, 'Only an approved end of day can be reopened.');

            $closing->fill(['status' => ClosingStatus::Draft, 'approved_by' => null, 'approved_at' => null, 'version' => $closing->version + 1])->save();
            ClosingReturned::dispatch($closing->id, $actor->id);

            return $this->record($closing, ClosingEventKind::Reopened, $actor, $reason, false, ClosingStatus::Approved);
        }, 3);
    }

    private function expect(CashierClosing $closing, ClosingStatus $status, string $message): CashierClosing
    {
        if ($closing->status !== $status) {
            throw new InvalidTransition($message);
        }

        return $closing;
    }

    private function record(CashierClosing $closing, ClosingEventKind $kind, User $actor, ?string $reason, bool $exempt, ClosingStatus $before): CashierClosing
    {
        ClosingEvent::query()->create([
            'business_id' => $closing->business_id,
            'cashier_closing_id' => $closing->id,
            'kind' => $kind,
            'reason' => $reason,
            'sod_exempt' => $exempt,
            'created_by' => $actor->id,
        ]);

        $this->audit->record(new AuditEntry('closing.'.$kind->value, 'cashier_closing', $closing->id,
            before: ['status' => $before->value], after: ['status' => $closing->status->value, 'business_day' => $closing->business_day, 'user_id' => $closing->user_id, 'person' => $closing->user()->value('name')],
            reason: $reason, actorId: $actor->id, businessId: $closing->business_id, sodExempt: $exempt));

        return $closing;
    }
}
