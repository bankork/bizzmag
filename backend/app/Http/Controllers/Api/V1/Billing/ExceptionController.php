<?php

namespace App\Http\Controllers\Api\V1\Billing;

use App\Domain\Billing\Actions\ReviewException;
use App\Domain\Reporting\Queries\Attention;
use App\Domain\Shared\Exceptions\RecordNotFound;
use App\Http\Controllers\Api\V1\Concerns\Paginates;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Billing\ReviewExceptionRequest;
use App\Http\Responses\ApiResponse;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Review queue (FR-DASH-011 to 013, FR-DASH-016): the P4 exceptions (R7,
 * R8, R9) and the P6 kinds (approved over-limit discounts, removed items,
 * reversals, refunds, closing shortfalls, rejected transfers), with the
 * review flag (DR-011).
 */
class ExceptionController extends Controller
{
    use Paginates;

    public function index(Request $request, Attention $query): JsonResponse
    {
        $filters = $request->validate(['filter.reviewed' => ['nullable', Rule::in(['yes', 'no'])]]);
        $reviewed = match ($filters['filter']['reviewed'] ?? null) {
            'yes' => true,
            'no' => false,
            default => null,
        };

        $page = $this->pageOfArray($query->list($reviewed), $request);

        return ApiResponse::success($page->items(), $this->pageMeta($page));
    }

    public function review(ReviewExceptionRequest $request, Attention $query, ReviewException $review): JsonResponse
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
