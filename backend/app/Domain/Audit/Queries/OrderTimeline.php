<?php

namespace App\Domain\Audit\Queries;

use App\Domain\Audit\AuditEvent;
use App\Domain\Shared\Money\Money;

/**
 * Everything that happened on one visit, oldest first (FR-AUD-010): the
 * audit events written with the visit's ID by every module, each with the
 * person, the time, a plain description and the reason given.
 *
 * Read-only. Only users with order.view_all reach it.
 */
final class OrderTimeline
{
    private const LABELS = [
        'order.created' => 'Visit opened',
        'order.customer_associated' => 'Linked to a customer',
        'order.assigned' => 'Staff assigned',
        'order.item_added' => 'Item added',
        'order.item_cancelled' => 'Item removed',
        'order.item_cancelled_executed' => 'Recorded service removed',
        'order.item_price_overridden' => 'Price changed',
        'order.cancelled' => 'Visit cancelled',
        'additional.requested' => 'Extra service requested',
        'additional.approved' => 'Extra service approved',
        'additional.rejected' => 'Extra service rejected',
        'additional.withdrawn' => 'Extra service request withdrawn',
        'execution.submitted' => 'Work recorded',
        'execution.joined' => 'Joined recorded work',
        'execution.contributors_changed' => 'People on recorded work changed',
        'execution.disputed' => 'Recorded work disputed',
        'execution.dispute_dismissed' => 'Dispute dismissed',
        'execution.corrected' => 'Recorded work corrected',
        'execution.cancelled' => 'Recorded work cancelled',
        'allocation.overridden' => 'Credit split changed',
        'discount.applied' => 'Discount given',
        'discount.approval_requested' => 'Discount approval requested',
        'discount.approval_withdrawn' => 'Discount request withdrawn',
        'discount.approved' => 'Discount approved',
        'discount.rejected' => 'Discount rejected',
        'discount.removed' => 'Discount removed',
        'reconciliation.reinstated' => 'Removed service reinstated',
        'reconciliation.cancellation_confirmed' => 'Removal confirmed',
        'invoice.finalised' => 'Bill finalised',
        'invoice.finalised_with_exception' => 'Bill finalised with an exception',
        'invoice.amended' => 'Bill corrected',
        'invoice.voided' => 'Bill voided',
        'payment.recorded' => 'Payment received',
        'payment.reversed' => 'Payment reversed',
        'transfer.verified' => 'Transfer confirmed',
        'transfer.rejected' => 'Transfer not received',
        'refund.issued' => 'Refund given',
        'document.link_created' => 'Share link made',
        'document.link_revoked' => 'Share link withdrawn',
        'document.emailed' => 'Document emailed',
        'exception.reviewed' => 'Exception reviewed',
    ];

    private const METHODS = ['cash' => 'cash', 'pos' => 'POS', 'transfer' => 'bank transfer'];

    /**
     * @return list<array{id: int, at: ?string, action: string, label: string, actor: ?string, detail: ?string, reason: ?string, sod_exempt: bool}>
     */
    public function forOrder(int $orderId): array
    {
        return AuditEvent::query()->with('actor')->where('order_id', $orderId)->orderBy('created_at')->orderBy('id')->get()
            ->map(fn (AuditEvent $event) => [
                'id' => $event->id,
                'at' => $event->created_at?->toIso8601String(),
                'action' => $event->action,
                'label' => self::LABELS[$event->action] ?? ucfirst(str_replace(['.', '_'], ' ', $event->action)),
                'actor' => $event->actor?->name,
                'detail' => $this->detail($event->action, $event->after ?? [], $event->before ?? []),
                'reason' => $event->reason,
                'sod_exempt' => (bool) $event->getAttribute('sod_exempt'),
            ])->values()->all();
    }

    /**
     * @param  array<string, mixed>  $after
     * @param  array<string, mixed>  $before
     */
    private function detail(string $action, array $after, array $before): ?string
    {
        return match ($action) {
            'order.item_added' => trim(($after['name'] ?? '').' × '.($after['quantity'] ?? 1)),
            'order.item_price_overridden' => isset($after['override_price_kobo']) ? 'New price '.self::naira((int) $after['override_price_kobo']) : null,
            'invoice.finalised', 'invoice.finalised_with_exception' => ($after['number'] ?? '').' for '.self::naira((int) ($after['total_kobo'] ?? 0)),
            'invoice.amended' => 'Revision '.($after['revision_no'] ?? '?').': '.self::naira((int) ($before['total_kobo'] ?? 0)).' to '.self::naira((int) ($after['total_kobo'] ?? 0)),
            'invoice.voided' => isset($after['number']) ? (string) $after['number'] : null,
            'payment.recorded' => self::naira((int) ($after['amount_kobo'] ?? 0)).' by '.(self::METHODS[$after['method'] ?? ''] ?? 'unknown method')
                .(isset($after['receipt_number']) ? ', receipt '.$after['receipt_number'] : '')
                .(($after['part_payment'] ?? false) ? ' (part payment)' : ''),
            'payment.reversed', 'transfer.verified', 'transfer.rejected' => isset($after['amount_kobo']) ? self::naira((int) $after['amount_kobo']) : null,
            'refund.issued' => self::naira((int) ($after['amount_kobo'] ?? 0)).' by '.(self::METHODS[$after['method'] ?? ''] ?? 'unknown method'),
            'discount.applied', 'discount.approval_requested' => isset($after['amount_kobo']) ? self::naira((int) $after['amount_kobo']) : null,
            'document.emailed' => isset($after['document']) ? (string) $after['document'] : null,
            default => null,
        };
    }

    private static function naira(int $kobo): string
    {
        return Money::fromKobo($kobo)->format();
    }
}
