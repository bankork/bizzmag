<?php

namespace App\Domain\Audit\Queries;

use App\Domain\Audit\AuditEvent;
use App\Domain\Audit\Support\AuditDescriber;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Audit search (FR-AUD-007, FR-AUD-008): by date range (business days in the
 * salon's timezone), person, action, record type and ID, and visit, newest
 * first, a page at a time. Read-only; only the current business's events.
 */
final class AuditSearch
{
    public const PAGE_SIZE = 50;

    public function __construct(private readonly AuditDescriber $describer) {}

    /**
     * @param  array{from?: ?string, to?: ?string, actor_id?: ?int, action?: ?string, subject_type?: ?string, subject_id?: ?int, order_id?: ?int}  $filters
     * @return array{items: list<array<string, mixed>>, page: int, has_more: bool, pagination: array{page: int, per_page: int, total: int, last_page: int}}
     */
    public function search(int $businessId, string $timezone, array $filters, int $page = 1, int $perPage = self::PAGE_SIZE): array
    {
        $events = AuditEvent::query()->with('actor')->where('business_id', $businessId)
            ->when($filters['from'] ?? null, fn (Builder $query, string $from) => $query->where('created_at', '>=', CarbonImmutable::parse($from, $timezone)->startOfDay()->utc()))
            ->when($filters['to'] ?? null, fn (Builder $query, string $to) => $query->where('created_at', '<', CarbonImmutable::parse($to, $timezone)->addDay()->startOfDay()->utc()))
            ->when(($filters['actor_id'] ?? null) !== null, fn (Builder $query) => $query->where('actor_id', $filters['actor_id']))
            ->when($filters['action'] ?? null, fn (Builder $query, string $action) => str_ends_with($action, '.')
                ? $query->where('action', 'like', $action.'%')
                : $query->where('action', $action))
            ->when($filters['subject_type'] ?? null, fn (Builder $query, string $type) => $query->where('subject_type', $type))
            ->when(($filters['subject_id'] ?? null) !== null, fn (Builder $query) => $query->where('subject_id', $filters['subject_id']))
            ->when(($filters['order_id'] ?? null) !== null, fn (Builder $query) => $query->where('order_id', $filters['order_id']))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate($perPage, page: $page);

        return [
            'items' => collect($events->items())->map(fn (AuditEvent $event) => $this->describer->describe($event) + [
                'subject_type' => $event->subject_type,
                'subject_id' => $event->subject_id,
                'order_id' => $event->order_id,
            ])->values()->all(),
            'page' => $events->currentPage(),
            'has_more' => $events->hasMorePages(),
            'pagination' => ['page' => $events->currentPage(), 'per_page' => $events->perPage(), 'total' => $events->total(), 'last_page' => $events->lastPage()],
        ];
    }
}
