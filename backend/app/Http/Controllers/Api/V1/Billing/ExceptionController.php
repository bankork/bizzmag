<?php

namespace App\Http\Controllers\Api\V1\Billing;

use App\Domain\Billing\Actions\ReviewException;
use App\Domain\Billing\Queries\ExceptionsQuery;
use App\Domain\Shared\Exceptions\RecordNotFound;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Billing\ReviewExceptionRequest;
use App\Http\Responses\ApiResponse;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The exceptions list (R7, R8, R9) and its review flag (DR-011).
 */
class ExceptionController extends Controller
{
    public function index(Request $request, ExceptionsQuery $query): JsonResponse
    {
        $filters = $request->validate(['filter.reviewed' => ['nullable', Rule::in(['yes', 'no'])]]);
        $reviewed = match ($filters['filter']['reviewed'] ?? null) {
            'yes' => true,
            'no' => false,
            default => null,
        };

        return ApiResponse::success($query->list($reviewed));
    }

    public function review(ReviewExceptionRequest $request, ExceptionsQuery $query, ReviewException $review): JsonResponse
    {
        $type = (string) $request->validated('subject_type');
        $id = (int) $request->validated('subject_id');

        if (! $query->exists($type, $id)) {
            throw new RecordNotFound;
        }

        /** @var User $actor */
        $actor = $request->user();
        $review($actor, $type, $id, $request->note());

        return ApiResponse::success($query->list(), status: 201);
    }
}
