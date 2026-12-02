<?php

namespace App\Domain\Audit\Queries;

use App\Domain\Audit\AuditEvent;
use App\Domain\Audit\Support\AuditDescriber;

/**
 * Everything that happened on one visit, oldest first (FR-AUD-010): the
 * audit events written with the visit's ID by every module, each with the
 * person, the time, a plain description and the reason given.
 *
 * Read-only. Only users with order.view_all reach it.
 */
final class OrderTimeline
{
    public function __construct(private readonly AuditDescriber $describer) {}

    /**
     * @return list<array{id: int, at: ?string, action: string, label: string, actor: ?string, detail: ?string, reason: ?string, sod_exempt: bool}>
     */
    public function forOrder(int $orderId): array
    {
        return AuditEvent::query()->with('actor')->where('order_id', $orderId)->orderBy('created_at')->orderBy('id')->get()
            ->map(fn (AuditEvent $event) => $this->describer->describe($event))->values()->all();
    }
}
