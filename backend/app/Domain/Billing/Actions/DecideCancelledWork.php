<?php

namespace App\Domain\Billing\Actions;

use App\Domain\Billing\Exceptions\DecisionNotNeeded;
use App\Domain\Billing\Models\R4Decision;
use App\Domain\Billing\Models\ReconciliationDecision;
use App\Domain\Execution\Models\Execution;
use App\Domain\Identity\Support\SegregationOfDuties;
use App\Domain\Orders\Exceptions\OrderNotOpen;
use App\Domain\Orders\Models\ItemStatus;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Orders\Support\EloquentOrderLock;
use App\Domain\Shared\Audit\AuditEntry;
use App\Domain\Shared\Audit\AuditRecorder;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Decides about work recorded on a removed service (R4, FR-REC-003, SRS
 * §6.2 and §6.7): reinstate the service, so it is billed again, or confirm
 * the cancellation, so the work stays on record without a charge or
 * credit. Segregation of duties against the person who recorded the work.
 *
 * Open visits only in P4; on a billed visit reinstating needs an
 * amendment, which arrives in P5.
 */
final class DecideCancelledWork
{
    public function __construct(
        private readonly EloquentOrderLock $orders,
        private readonly SegregationOfDuties $duties,
        private readonly AuditRecorder $audit,
    ) {}

    public function __invoke(User $actor, OrderItem $item, R4Decision $decision, string $reason): ReconciliationDecision
    {
        return DB::transaction(function () use ($actor, $item, $decision, $reason): ReconciliationDecision {
            $order = $this->orders->lock($item->service_order_id);
            $item = OrderItem::query()->findOrFail($item->id);

            if (! $order->isOpen()) {
                throw new OrderNotOpen;
            }

            $work = Execution::query()->where('order_item_id', $item->id)->active()->lockForUpdate()->first();
            $alreadyDecided = $work !== null && ReconciliationDecision::query()
                ->where('order_item_id', $item->id)->where('execution_id', $work->id)->exists();

            if ($item->status !== ItemStatus::Cancelled || $work === null || $alreadyDecided) {
                throw new DecisionNotNeeded;
            }

            $exempt = $this->duties->check($actor, [$work->submitted_by]);

            $record = ReconciliationDecision::query()->create([
                'order_item_id' => $item->id,
                'execution_id' => $work->id,
                'decision' => $decision,
                'reason' => $reason,
                'decided_by' => $actor->id,
            ]);

            if ($decision === R4Decision::Reinstate) {
                $item->forceFill(['status' => ItemStatus::Requested])->save();
            }

            $this->audit->record(new AuditEntry(
                $decision === R4Decision::Reinstate ? 'reconciliation.reinstated' : 'reconciliation.cancellation_confirmed',
                'order_item', $item->id,
                before: ['status' => ItemStatus::Cancelled->value],
                after: ['status' => $item->status->value, 'execution_id' => $work->id],
                reason: $reason, actorId: $actor->id, orderId: $order->id, sodExempt: $exempt));

            return $record;
        });
    }
}
