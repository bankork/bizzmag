<?php

namespace App\Domain\Performance\Queries;

use App\Domain\Shared\Money\Rounding;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Staff performance for a period (SRS §4.17), from the same rows the bonus
 * engine reads (ContributionRows):
 *
 * - services: distinct pieces of work the person is credited on, split
 *   into solo (one contributor) and collaborative (FR-PERF-002, 005);
 * - customers served: distinct visits (FR-PERF-004);
 * - participated value (not revenue, never summed as such), allocated
 *   contribution and collected contribution (FR-PERF-003);
 * - by service and by category (FR-PERF-001);
 * - provisional: work recorded on visits whose bill is not finalised yet,
 *   shown apart, valued at the price before discounts (FR-PERF-011).
 *
 * The team total of allocated contribution equals net service revenue for
 * the period, less service lines with no recorded work (FR-PERF-010).
 */
final class StaffPerformance
{
    public function __construct(private readonly ContributionRows $rows) {}

    /**
     * @param  list<int>|null  $employeeIds  null for everyone.
     * @return array<string, mixed>
     */
    public function team(int $businessId, string $from, string $to, string $timezone, ?array $employeeIds = null): array
    {
        $rows = $this->rows->for($businessId, $from, $to, $employeeIds);
        $names = $this->names($businessId, $employeeIds);
        $provisional = $this->provisional($businessId, $from, $to, $timezone, $employeeIds);
        $people = [];

        foreach ($rows->groupBy('employeeId') as $employeeId => $own) {
            $people[(int) $employeeId] = ['employee_id' => (int) $employeeId, 'name' => $names[(int) $employeeId] ?? 'Former staff'] + $this->summary($own);
        }

        foreach ($provisional as $employeeId => $figures) {
            $people[$employeeId] ??= ['employee_id' => $employeeId, 'name' => $names[$employeeId] ?? 'Former staff'] + $this->summary(collect());
            $people[$employeeId]['provisional'] = $figures;
        }

        foreach ($people as $employeeId => $person) {
            $people[$employeeId]['provisional'] ??= ['services' => 0, 'value_kobo' => 0, 'estimated_share_kobo' => 0];
        }

        usort($people, fn (array $a, array $b) => [$b['allocated_kobo'], $a['name']] <=> [$a['allocated_kobo'], $b['name']]);
        $revenue = $this->rows->serviceRevenue($businessId, $from, $to);
        $allocated = (int) $rows->sum('allocatedKobo');

        $work = $rows->unique('executionId');
        $byWeekday = [];

        foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $index => $day) {
            $byWeekday[] = ['day' => $day, 'services' => $work->filter(fn (ContributionRow $row) => CarbonImmutable::parse($row->billedDay)->dayOfWeekIso === $index + 1)->count()];
        }

        return [
            'people' => $people,
            'by_weekday' => $byWeekday,
            'totals' => [
                'services' => $rows->pluck('executionId')->unique()->count(),
                'allocated_kobo' => $allocated,
                'collected_kobo' => (int) $rows->sum('collectedKobo'),
                'net_service_kobo' => $revenue['net_service_kobo'],
                'without_work_kobo' => $revenue['without_work_kobo'],
                'reconciles' => $employeeIds !== null || $allocated === $revenue['net_service_kobo'] - $revenue['without_work_kobo'],
            ],
        ];
    }

    /**
     * One person's figures with their services and categories.
     *
     * @return array<string, mixed>
     */
    public function person(int $businessId, int $employeeId, string $from, string $to, string $timezone): array
    {
        $rows = $this->rows->for($businessId, $from, $to, [$employeeId]);

        return [
            'employee_id' => $employeeId,
            'name' => $this->names($businessId, [$employeeId])[$employeeId] ?? 'Former staff',
            ...$this->summary($rows),
            'by_service' => $this->breakdown($rows, 'catalogueItemId', 'serviceName'),
            'by_category' => $this->breakdown($rows, 'categoryId', 'categoryName'),
            'provisional' => $this->provisional($businessId, $from, $to, $timezone, [$employeeId])[$employeeId]
                ?? ['services' => 0, 'value_kobo' => 0, 'estimated_share_kobo' => 0],
        ];
    }

    /**
     * Services credited in each of the last few weeks (Monday to Sunday)
     * up to the week holding $to, oldest first, for the bars on My
     * performance. Counted by bill day, like every other staff figure.
     *
     * @return list<array{start: string, end: string, services: int}>
     */
    public function weeks(int $businessId, int $employeeId, string $to, int $count = 5): array
    {
        $last = CarbonImmutable::parse($to)->startOfWeek(CarbonImmutable::MONDAY);
        $first = $last->subWeeks($count - 1);
        $rows = $this->rows->for($businessId, $first->toDateString(), $last->addDays(6)->toDateString(), [$employeeId])->unique('executionId');
        $weeks = [];

        for ($week = $first; $week->lte($last); $week = $week->addWeek()) {
            $start = $week->toDateString();
            $end = $week->addDays(6)->toDateString();
            $weeks[] = ['start' => $start, 'end' => $end, 'services' => $rows->filter(fn (ContributionRow $row) => $row->billedDay >= $start && $row->billedDay <= $end)->count()];
        }

        return $weeks;
    }

    /**
     * Services credited in the period just before this one, for "+6 on
     * November". A period that starts on the 1st is compared with the same
     * days of the month before (the whole month when it runs to the end);
     * any other period with the same number of days just before it.
     *
     * @return array{from: string, to: string, services: int}
     */
    public function previous(int $businessId, int $employeeId, string $from, string $to): array
    {
        $start = CarbonImmutable::parse($from);
        $end = CarbonImmutable::parse($to);

        if ($start->day === 1) {
            $previousStart = $start->subMonthNoOverflow();
            $previousEnd = $end->isLastOfMonth() ? $previousStart->endOfMonth() : $end->subMonthNoOverflow();
        } else {
            $days = (int) $start->diffInDays($end) + 1;
            $previousEnd = $start->subDay();
            $previousStart = $previousEnd->subDays($days - 1);
        }

        $services = $this->rows->for($businessId, $previousStart->toDateString(), $previousEnd->toDateString(), [$employeeId])->unique('executionId')->count();

        return ['from' => $previousStart->toDateString(), 'to' => $previousEnd->toDateString(), 'services' => $services];
    }

    /**
     * @param  Collection<int, ContributionRow>  $rows
     * @return array{services: int, solo: int, collaborative: int, customers: int, participated_kobo: int, allocated_kobo: int, collected_kobo: int}
     */
    private function summary(Collection $rows): array
    {
        $work = $rows->unique('executionId');

        return [
            'services' => $work->count(),
            'solo' => $work->where('contributors', 1)->count(),
            'collaborative' => $work->where('contributors', '>', 1)->count(),
            'customers' => $rows->pluck('orderId')->unique()->count(),
            'participated_kobo' => (int) $rows->sum('participatedKobo'),
            'allocated_kobo' => (int) $rows->sum('allocatedKobo'),
            'collected_kobo' => (int) $rows->sum('collectedKobo'),
        ];
    }

    /**
     * @param  Collection<int, ContributionRow>  $rows
     * @return list<array{id: int, name: string, services: int, allocated_kobo: int}>
     */
    private function breakdown(Collection $rows, string $key, string $label): array
    {
        return $rows->groupBy($key)->map(fn (Collection $group, int|string $id) => [
            'id' => (int) $id,
            'name' => (string) $group->last()->{$label},
            'services' => $group->unique('executionId')->count(),
            'allocated_kobo' => (int) $group->sum('allocatedKobo'),
        ])->sortBy([['allocated_kobo', 'desc'], ['name', 'asc']])->values()->all();
    }

    /**
     * Active work on open visits recorded in the period, by person.
     *
     * @param  list<int>|null  $employeeIds
     * @return array<int, array{services: int, value_kobo: int, estimated_share_kobo: int}>
     */
    private function provisional(int $businessId, string $from, string $to, string $timezone, ?array $employeeIds): array
    {
        $start = CarbonImmutable::parse($from, $timezone)->startOfDay()->utc();
        $end = CarbonImmutable::parse($to, $timezone)->addDay()->startOfDay()->utc();

        $rows = DB::table('executions')
            ->join('execution_contributors as contributor', 'contributor.execution_id', '=', 'executions.id')
            ->join('order_items as item', 'item.id', '=', 'executions.order_item_id')
            ->join('service_orders as visit', 'visit.id', '=', 'item.service_order_id')
            ->where('executions.business_id', $businessId)
            ->whereIn('executions.status', ['confirmed', 'disputed'])
            ->where('visit.status', 'open')
            ->whereNotIn('item.status', ['cancelled', 'rejected'])
            ->where('executions.submitted_at', '>=', $start)
            ->where('executions.submitted_at', '<', $end)
            ->when($employeeIds !== null, fn ($query) => $query->whereIn('contributor.employee_id', $employeeIds))
            ->selectRaw('contributor.employee_id, contributor.share_bp, COALESCE(item.override_price_kobo, item.unit_price_kobo) * item.quantity AS value_kobo')
            ->get();

        $people = [];

        foreach ($rows as $row) {
            $employeeId = (int) $row->employee_id;
            $value = (int) $row->value_kobo;
            $people[$employeeId] ??= ['services' => 0, 'value_kobo' => 0, 'estimated_share_kobo' => 0];
            $people[$employeeId]['services']++;
            $people[$employeeId]['value_kobo'] += $value;
            $people[$employeeId]['estimated_share_kobo'] += Rounding::roundDiv(Rounding::multiply($value, (int) $row->share_bp), 10000);
        }

        return $people;
    }

    /**
     * @param  list<int>|null  $employeeIds
     * @return array<int, string>
     */
    private function names(int $businessId, ?array $employeeIds): array
    {
        return DB::table('employee_profiles')->where('business_id', $businessId)
            ->when($employeeIds !== null, fn ($query) => $query->whereIn('id', $employeeIds))
            ->pluck('display_name', 'id')->mapWithKeys(fn ($name, $id) => [(int) $id => (string) $name])->all();
    }
}
