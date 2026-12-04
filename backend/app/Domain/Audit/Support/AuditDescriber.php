<?php

namespace App\Domain\Audit\Support;

use App\Domain\Audit\AuditEvent;
use App\Domain\Shared\Money\Money;
use Carbon\CarbonImmutable;

/**
 * Plain words for audit events, shared by a visit's history (FR-AUD-010)
 * and the audit search (FR-AUD-007): a label for each action and, where it
 * helps, a short detail such as the amount and method.
 */
final class AuditDescriber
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
        'payment.proof_added' => 'Proof of payment added',
        'transfer.verified' => 'Transfer confirmed',
        'transfer.rejected' => 'Transfer not received',
        'refund.issued' => 'Refund given',
        'document.link_created' => 'Share link made',
        'document.link_revoked' => 'Share link withdrawn',
        'document.emailed' => 'Document emailed',
        'exception.reviewed' => 'Exception reviewed',
        'closing.submitted' => 'End of day submitted',
        'closing.approved' => 'End of day approved',
        'closing.returned' => 'End of day returned',
        'closing.reopened' => 'End of day reopened',
        'bonus_rule.created' => 'Bonus rule created',
        'bonus_rule.updated' => 'Bonus rule changed',
        'bonus_rule.activated' => 'Bonus rule switched on',
        'bonus_rule.deactivated' => 'Bonus rule switched off',
        'bonus.calculated' => 'Bonuses calculated',
        'bonus.approved' => 'Bonus approved',
        'bonus.voided' => 'Bonus voided',
        'bonus.paid' => 'Bonus paid',
        'bonus.closed' => 'Bonus closed with nothing to pay',
        'bonus.adjustment_created' => 'Bonus adjustment',
        'import.checked' => 'Import file checked',
        'import.committed' => 'Import saved',
        'import.discarded' => 'Import discarded',
        'auth.login' => 'Signed in',
        'auth.login_refused' => 'Sign-in refused',
        'auth.logout' => 'Signed out',
        'auth.password_changed' => 'Password changed',
        'auth.password_reset' => 'Password reset',
        'auth.session_expired' => 'Session expired',
        'access.denied' => 'Access refused',
        'user.created' => 'Staff account created',
        'user.updated' => 'Staff account changed',
        'user.disabled' => 'Staff account disabled',
        'user.enabled' => 'Staff account enabled',
        'user.roles_changed' => 'Roles changed',
        'role.created' => 'Role created',
        'role.updated' => 'Role changed',
        'role.deleted' => 'Role deleted',
        'settings.updated' => 'Settings changed',
        'settings.logo_updated' => 'Logo changed',
        'tax.updated' => 'Tax setting changed',
        'catalogue.item_created' => 'Price list item added',
        'catalogue.item_updated' => 'Price list item changed',
        'catalogue.image_changed' => 'Menu image changed',
        'catalogue.category_created' => 'Category added',
        'catalogue.category_updated' => 'Category changed',
        'catalogue.categories_reordered' => 'Categories reordered',
        'customer.created' => 'Customer added',
        'customer.updated' => 'Customer changed',
        'customer.anonymised' => 'Customer anonymised',
        'customer.photo_changed' => 'Customer photo changed',
    ];

    private const METHODS = ['cash' => 'cash', 'pos' => 'POS', 'transfer' => 'bank transfer'];

    /**
     * Actions worth the owner's eye in the dashboard feed (FR-DASH-015).
     */
    public const SENSITIVE = [
        'order.item_cancelled_executed', 'order.item_price_overridden', 'order.cancelled', 'execution.corrected', 'execution.cancelled',
        'allocation.overridden', 'discount.approved', 'invoice.finalised_with_exception', 'invoice.amended', 'invoice.voided',
        'payment.reversed', 'refund.issued', 'transfer.rejected', 'closing.returned', 'closing.reopened',
        'user.created', 'user.disabled', 'user.roles_changed', 'role.updated', 'role.deleted', 'tax.updated', 'settings.updated', 'import.committed',
        'bonus_rule.updated', 'bonus.voided', 'bonus.paid', 'bonus.adjustment_created',
    ];

    /**
     * @return array{id: int, at: ?string, action: string, label: string, actor: ?string, detail: ?string, reason: ?string, sod_exempt: bool}
     */
    public function describe(AuditEvent $event): array
    {
        return [
            'id' => $event->id,
            'at' => $event->created_at?->toIso8601String(),
            'action' => $event->action,
            'label' => $this->label($event->action),
            'actor' => $event->actor?->name,
            'detail' => $this->detail($event->action, $event->after ?? [], $event->before ?? []),
            'reason' => $event->reason,
            'sod_exempt' => (bool) $event->getAttribute('sod_exempt'),
        ];
    }

    public function label(string $action): string
    {
        return self::LABELS[$action] ?? ucfirst(str_replace(['.', '_'], ' ', $action));
    }

    /**
     * Every action with a label, for the search filter.
     *
     * @return array<string, string>
     */
    public function labels(): array
    {
        return self::LABELS;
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
            'closing.submitted' => isset($after['discrepancy_kobo']) ? self::closing($after).', difference '.self::naira((int) $after['discrepancy_kobo']) : null,
            'closing.approved', 'closing.returned', 'closing.reopened' => isset($after['business_day']) ? self::closing($after) : null,
            'bonus_rule.created', 'bonus_rule.updated' => isset($after['name']) ? $after['name'].', version '.($after['version_no'] ?? 1) : null,
            'bonus_rule.activated', 'bonus_rule.deactivated' => isset($after['name']) ? (string) $after['name'] : null,
            'bonus.calculated' => isset($after['rule']) ? $after['rule'].', '.$after['period'].': '.$after['lines'].' to approve, '.self::naira((int) $after['payable_kobo']) : null,
            'bonus.approved', 'bonus.voided', 'bonus.closed' => isset($after['person']) ? $after['person'].', '.$after['rule'].', '.$after['period'].', '.self::naira((int) $after['payable_kobo']) : null,
            'bonus.paid' => isset($after['person']) ? $after['person'].', '.$after['period'].', '.self::naira((int) $after['amount_kobo']).' by '.(self::METHODS[$after['method'] ?? ''] ?? 'unknown method') : null,
            'bonus.adjustment_created' => isset($after['person']) ? $after['person'].', '.$after['rule'].', '.$after['period'].': '.self::naira((int) $after['amount_kobo']) : null,
            'import.committed' => isset($after['created']) ? $after['created'].' created from '.($after['file'] ?? 'a file') : null,
            'customer.photo_changed' => isset($after['photo']) ? 'Photo '.$after['photo'] : null,
            'catalogue.image_changed' => isset($after['name']) ? $after['name'].', image '.($after['image'] ?? 'changed') : null,
            'access.denied' => trim(($after['method'] ?? '').' '.($after['path'] ?? '')).(isset($after['permission']) ? ' (needs '.$after['permission'].')' : ''),
            default => null,
        };
    }

    /**
     * "Emeka Nwosu, Mon 23 Nov 2026" (events before the name was recorded
     * show the day only).
     *
     * @param  array<string, mixed>  $after
     */
    private static function closing(array $after): string
    {
        $day = CarbonImmutable::parse((string) ($after['business_day'] ?? ''))->format('D j M Y');

        return isset($after['person']) ? $after['person'].', '.$day : $day;
    }

    private static function naira(int $kobo): string
    {
        return Money::fromKobo($kobo)->format();
    }
}
