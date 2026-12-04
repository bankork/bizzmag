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

    /** Kinds about a bill; the rest are about money and closings. */
    public const BILL_CODES = ['R7', 'R8', 'R9', 'DSC', 'CAN'];

    /**
     * filter[reviewed]=yes|no, and filter[group]=high|bills|money for the
     * tabs. meta.counts has each tab's size so the tabs show them all at
     * once; meta.summary the figures above the list.
     */
    public function index(Request $request, Attention $query): JsonResponse
    {
        $filters = $request->validate([
            'filter.reviewed' => ['nullable', Rule::in(['yes', 'no'])],
            'filter.group' => ['nullable', Rule::in(['high', 'bills', 'money'])],
        ]);
        $reviewed = match ($filters['filter']['reviewed'] ?? null) {
            'yes' => true,
            'no' => false,
            default => null,
        };
        $group = $filters['filter']['group'] ?? null;
        $all = $query->list();
        $open = array_values(array_filter($all, fn (array $row) => $row['review'] === null));
        $done = array_values(array_filter($all, fn (array $row) => $row['review'] !== null));
        $inGroup = fn (array $row) => match ($group) {
            'high' => (bool) $row['high_priority'],
            'bills' => in_array($row['code'], self::BILL_CODES, true),
            'money' => ! in_array($row['code'], self::BILL_CODES, true),
            default => true,
        };
        $rows = array_values(array_filter(match ($reviewed) {
            true => $done,
            false => $open,
            null => $all,
        }, $inGroup));
        $oldest = $open === [] ? null : array_reduce($open, fn (?array $carry, array $row) => $carry === null || $row['at'] < $carry['at'] ? $row : $carry);
        $weekAgo = now()->subDays(7)->toIso8601String();

        $page = $this->pageOfArray($rows, $request);

        return ApiResponse::success($page->items(), $this->pageMeta($page) + [
            'counts' => [
                'to_review' => count($open),
                'high' => count(array_filter($open, fn (array $row) => (bool) $row['high_priority'])),
                'bills' => count(array_filter($open, fn (array $row) => in_array($row['code'], self::BILL_CODES, true))),
                'money' => count(array_filter($open, fn (array $row) => ! in_array($row['code'], self::BILL_CODES, true))),
                'reviewed' => count($done),
            ],
            'summary' => [
                'money_kobo' => array_sum(array_map(fn (array $row) => in_array($row['code'], self::BILL_CODES, true) ? 0 : abs((int) ($row['amount_kobo'] ?? 0)), $open)),
                'oldest' => $oldest === null ? null : ['at' => $oldest['at'], 'label' => $oldest['label']],
                'reviewed_this_week' => count(array_filter($done, fn (array $row) => $row['review']['at'] >= $weekAgo)),
                'reviewers' => array_values(array_unique(array_map(fn (array $row) => $row['review']['by'], array_filter($done, fn (array $row) => $row['review']['at'] >= $weekAgo)))),
            ],
        ]);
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
