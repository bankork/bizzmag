<?php

namespace App\Domain\Reporting\Queries;

use App\Domain\Reporting\Support\Period;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Service activity (FR-DASH-004): visits still open by age, services
 * performed in the period (recorded work, by service), and services on open
 * visits nobody has recorded yet.
 */
final class Activity
{
    /**
     * @return array{open_visits: array{total: int, today: int, yesterday: int, older: int}, performed: int, top_services: list<array{name: string, count: int}>, waiting: int}
     */
    public function for(int $businessId, Period $period, string $today, string $timezone): array
    {
        $startOfToday = CarbonImmutable::parse($today, $timezone)->startOfDay()->utc();
        $startOfYesterday = $startOfToday->subDay();
        $open = DB::table('service_orders')->where('business_id', $businessId)->where('status', 'open')
            ->selectRaw('COUNT(*) AS total,
                SUM(CASE WHEN created_at >= ? THEN 1 ELSE 0 END) AS today,
                SUM(CASE WHEN created_at >= ? AND created_at < ? THEN 1 ELSE 0 END) AS yesterday', [$startOfToday, $startOfYesterday, $startOfToday])->first();

        $performed = DB::table('executions')->join('order_items', 'order_items.id', '=', 'executions.order_item_id')
            ->where('executions.business_id', $businessId)->whereNotNull('executions.active_item_key')
            ->where('executions.submitted_at', '>=', $period->startsAt())->where('executions.submitted_at', '<', $period->endsBefore());

        $top = (clone $performed)->groupBy('order_items.name_snapshot')->selectRaw('order_items.name_snapshot AS name, COUNT(*) AS performed')
            ->orderByDesc('performed')->orderBy('name')->limit(5)->get();

        $waiting = DB::table('order_items')->join('service_orders', 'service_orders.id', '=', 'order_items.service_order_id')
            ->where('order_items.business_id', $businessId)->where('service_orders.status', 'open')
            ->where('order_items.type', 'service')->where('order_items.status', 'approved')
            ->whereNotExists(fn ($query) => $query->from('executions')->whereColumn('executions.order_item_id', 'order_items.id')->whereNotNull('executions.active_item_key'))
            ->count();

        $total = (int) ($open->total ?? 0);
        $todayCount = (int) ($open->today ?? 0);
        $yesterdayCount = (int) ($open->yesterday ?? 0);

        return [
            'open_visits' => ['total' => $total, 'today' => $todayCount, 'yesterday' => $yesterdayCount, 'older' => $total - $todayCount - $yesterdayCount],
            'performed' => (clone $performed)->count(),
            'top_services' => $top->map(fn ($row) => ['name' => (string) $row->name, 'count' => (int) $row->performed])->values()->all(),
            'waiting' => $waiting,
        ];
    }
}
