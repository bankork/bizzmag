<?php

namespace App\Domain\Reporting\Queries;

use App\Domain\Audit\AuditEvent;
use App\Domain\Audit\Support\AuditDescriber;

/**
 * The feed of recent sensitive activity on the dashboard (FR-DASH-015),
 * drawn from the audit log.
 */
final class RecentActivity
{
    public const LIMIT = 15;

    public function __construct(private readonly AuditDescriber $describer) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function for(int $businessId): array
    {
        return AuditEvent::query()->with('actor')->where('business_id', $businessId)->whereIn('action', AuditDescriber::SENSITIVE)
            ->orderByDesc('created_at')->orderByDesc('id')->limit(self::LIMIT)->get()
            ->map(fn (AuditEvent $event) => $this->describer->describe($event) + ['order_id' => $event->order_id])->values()->all();
    }
}
