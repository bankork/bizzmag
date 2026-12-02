<?php

namespace App\Http\Controllers\Api\V1\Reporting;

use App\Domain\Reporting\Queries\Dashboard;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Reporting\PeriodRequest;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * The owner dashboard (FR-DASH-001), for users with dashboard.view.
 */
class DashboardController extends Controller
{
    public function show(PeriodRequest $request, Dashboard $dashboard): JsonResponse
    {
        return ApiResponse::success($dashboard->for($request->businessId(), $request->period(), $request->today()));
    }
}
