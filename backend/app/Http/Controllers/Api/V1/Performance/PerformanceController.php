<?php

namespace App\Http\Controllers\Api\V1\Performance;

use App\Domain\Identity\Models\EmployeeProfile;
use App\Domain\Performance\Queries\StaffPerformance;
use App\Domain\Reporting\Support\CsvExport;
use App\Domain\Reporting\Support\Report;
use App\Domain\Shared\Exceptions\RecordNotFound;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Reporting\PeriodRequest;
use App\Http\Responses\ApiResponse;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * Staff performance (SRS §4.17). Everyone with report.own sees their own
 * figures; report.team sees everyone's, as JSON or CSV (FR-PERF-008, 009).
 */
class PerformanceController extends Controller
{
    public function mine(PeriodRequest $request, StaffPerformance $performance): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $profile = EmployeeProfile::query()->where('user_id', $user->id)->first();
        $period = $request->period();

        return ApiResponse::success([
            'period' => $period->toArray(),
            'person' => $profile === null ? null : $performance->person($request->businessId(), $profile->id, $period->from, $period->to, $period->timezone) + [
                'weeks' => $performance->weeks($request->businessId(), $profile->id, $period->to),
                'previous' => $performance->previous($request->businessId(), $profile->id, $period->from, $period->to),
            ],
        ]);
    }

    public function team(PeriodRequest $request, StaffPerformance $performance): JsonResponse|Response
    {
        $period = $request->period();
        $team = $performance->team($request->businessId(), $period->from, $period->to, $period->timezone);

        if (! $request->wantsCsv()) {
            return ApiResponse::success(['period' => $period->toArray()] + $team);
        }

        $report = Report::make('staff-performance', 'Staff performance', $period, [
            ['key' => 'name', 'label' => 'Staff member', 'kind' => 'text'],
            ['key' => 'services', 'label' => 'Services', 'kind' => 'number'],
            ['key' => 'solo', 'label' => 'Solo', 'kind' => 'number'],
            ['key' => 'collaborative', 'label' => 'With colleagues', 'kind' => 'number'],
            ['key' => 'customers', 'label' => 'Customers served', 'kind' => 'number'],
            ['key' => 'allocated_kobo', 'label' => 'Allocated contribution (NGN)', 'kind' => 'money'],
            ['key' => 'collected_kobo', 'label' => 'Collected contribution (NGN)', 'kind' => 'money'],
            ['key' => 'participated', 'label' => 'Participated value, not revenue (NGN)', 'kind' => 'text'],
        ], array_map(fn (array $person) => [
            ...array_intersect_key($person, array_flip(['name', 'services', 'solo', 'collaborative', 'customers', 'allocated_kobo', 'collected_kobo'])),
            // Text, so the CSV never adds it up as if it were revenue (FR-PERF-010).
            'participated' => number_format($person['participated_kobo'] / 100, 2, '.', ''),
        ], $team['people']));

        return response(CsvExport::of($report), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"staff-performance-{$period->from}-to-{$period->to}.csv\"",
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function person(PeriodRequest $request, int $employee, StaffPerformance $performance): JsonResponse
    {
        $profile = EmployeeProfile::query()->whereKey($employee)->first() ?? throw new RecordNotFound;
        $period = $request->period();

        return ApiResponse::success([
            'period' => $period->toArray(),
            'person' => $performance->person($request->businessId(), $profile->id, $period->from, $period->to, $period->timezone) + [
                'weeks' => $performance->weeks($request->businessId(), $profile->id, $period->to, 8),
            ],
        ]);
    }
}
