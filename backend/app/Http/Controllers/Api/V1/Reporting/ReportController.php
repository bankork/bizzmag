<?php

namespace App\Http\Controllers\Api\V1\Reporting;

use App\Domain\Reporting\Queries\Reports;
use App\Domain\Reporting\Support\CsvExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Reporting\PeriodRequest;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * Financial reports (report.financial): JSON for the screen, or CSV with
 * format=csv. Same figures as the dashboard (FR-DASH-010).
 */
class ReportController extends Controller
{
    public function show(PeriodRequest $request, string $report, Reports $reports): JsonResponse|Response
    {
        $built = $reports->build($report, $request->businessId(), $request->period(), $request->today());

        if (! $request->wantsCsv()) {
            return ApiResponse::success($built->toArray());
        }

        $name = "{$built->name}-{$built->period->from}-to-{$built->period->to}.csv";

        return response(CsvExport::of($built), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$name}\"",
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
