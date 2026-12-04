<?php

namespace App\Domain\Audit\Queries;

use App\Domain\Audit\AuditEvent;
use App\Domain\Audit\Support\AuditDescriber;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Audit search (FR-AUD-007, FR-AUD-008): by date range (business days in the
 * salon's timezone), person, action, record type and ID, and visit, newest
 * first, a page at a time. Read-only; only the current business's events.
 */
final class AuditSearch
{
    public const PAGE_SIZE = 50;

    /** Actions grouped the way the audit page filters them, by their prefix. */
    public const KINDS = [
        'money' => ['payment.', 'refund.', 'invoice.', 'discount.', 'closing.', 'transfer.', 'bonus.'],
        'price' => ['catalogue.'],
        'access' => ['auth.', 'user.'],
        'settings' => ['settings.', 'role.', 'tax.'],
        'visit' => ['order.', 'execution.', 'additional.', 'customer.'],
    ];

    public static function kindOf(string $action): string
    {
        foreach (self::KINDS as $kind => $prefixes) {
            foreach ($prefixes as $prefix) {
                if (str_starts_with($action, $prefix)) {
                    return $kind;
                }
            }
        }

        return 'other';
    }

    public function __construct(private readonly AuditDescriber $describer) {}

    /**
     * @param  array{from?: ?string, to?: ?string, actor_id?: ?int, action?: ?string, subject_type?: ?string, subject_id?: ?int, order_id?: ?int, kind?: ?string, q?: ?string}  $filters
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
            ->when(isset(self::KINDS[$filters['kind'] ?? '']), fn (Builder $query) => $query->where(function (Builder $kind) use ($filters): void {
                foreach (self::KINDS[(string) $filters['kind']] as $prefix) {
                    $kind->orWhere('action', 'like', $prefix.'%');
                }
            }))
            ->when(filled($filters['q'] ?? null), function (Builder $query) use ($filters, $businessId): void {
                $like = '%'.addcslashes(trim((string) $filters['q']), '%_\\').'%';
                $query->where(fn (Builder $match) => $match->where('reason', 'like', $like)
                    ->orWhereHas('actor', fn (Builder $actor) => $actor->where('name', 'like', $like))
                    ->orWhereIn('order_id', DB::table('service_orders')->where('business_id', $businessId)->where('reference', 'like', $like)->select('id')));
            })
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate($perPage, page: $page);

        $references = DB::table('service_orders')->where('business_id', $businessId)
            ->whereIn('id', collect($events->items())->pluck('order_id')->filter()->unique()->values()->all())
            ->pluck('reference', 'id');

        return [
            'items' => collect($events->items())->map(fn (AuditEvent $event) => $this->describer->describe($event) + [
                'subject_type' => $event->subject_type,
                'subject_id' => $event->subject_id,
                'order_id' => $event->order_id,
                'order_reference' => $event->order_id === null ? null : ($references[$event->order_id] ?? null),
                'kind' => self::kindOf($event->action),
                'ip_address' => $event->ip_address,
                'before' => $event->before,
                'after' => $event->after,
            ])->values()->all(),
            'page' => $events->currentPage(),
            'has_more' => $events->hasMorePages(),
            'pagination' => ['page' => $events->currentPage(), 'per_page' => $events->perPage(), 'total' => $events->total(), 'last_page' => $events->lastPage()],
        ];
    }
}
