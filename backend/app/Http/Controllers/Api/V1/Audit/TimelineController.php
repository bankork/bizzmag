<?php

namespace App\Http\Controllers\Api\V1\Audit;

use App\Domain\Audit\Queries\OrderTimeline;
use App\Http\Controllers\Api\V1\Concerns\FindsVisits;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * A visit's history, oldest first (FR-AUD-010). Needs order.view_all.
 */
class TimelineController extends Controller
{
    use FindsVisits;

    public function __invoke(int $order, OrderTimeline $timeline): JsonResponse
    {
        return ApiResponse::success($timeline->forOrder($this->findOrder($order)->id));
    }
}
