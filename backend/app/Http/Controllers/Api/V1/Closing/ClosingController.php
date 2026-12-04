<?php

namespace App\Http\Controllers\Api\V1\Closing;

use App\Domain\Closing\Actions\DecideClosing;
use App\Domain\Closing\Actions\SaveDeclaration;
use App\Domain\Closing\Actions\SubmitClosing;
use App\Domain\Closing\Models\CashierClosing;
use App\Domain\Closing\Models\CashierClosingLine;
use App\Domain\Closing\Models\ClosingStatus;
use App\Domain\Closing\Queries\DayPosTotal;
use App\Domain\Payments\Support\BusinessClock;
use App\Domain\Shared\Exceptions\RecordNotFound;
use App\Domain\Shared\Idempotency\IdempotencyGuard;
use App\Domain\Shared\Idempotency\IdempotentResult;
use App\Domain\Shared\Tenancy\CurrentBusiness;
use App\Http\Controllers\Api\V1\Concerns\Paginates;
use App\Http\Controllers\Controller;
use App\Http\Middleware\RequireIdempotencyKey;
use App\Http\Presenters\ClosingPresenter;
use App\Http\Requests\V1\Closing\DeclarationRequest;
use App\Http\Requests\V1\ReasonRequest;
use App\Http\Responses\ApiResponse;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * End of day (SRS §4.16): the person's own closing, the approvers' list and
 * decisions, and the day's POS total across everyone (FR-CASH-011).
 * Submitting and every decision need an Idempotency-Key (§7.7.4).
 */
class ClosingController extends Controller
{
    use Paginates;

    public function mine(Request $request, ClosingPresenter $presenter, BusinessClock $clock, CurrentBusiness $business): JsonResponse
    {
        $filters = $request->validate(['day' => ['nullable', 'date_format:Y-m-d']]);
        $day = $filters['day'] ?? $clock->today($business->require());
        $closing = CashierClosing::query()->where('user_id', $this->user($request)->id)->where('business_day', $day)->first();
        $earlier = CashierClosing::query()->where('user_id', $this->user($request)->id)->where('status', ClosingStatus::Draft)
            ->where('business_day', '<', $day)->orderBy('business_day')->pluck('business_day')->values()->all();

        return ApiResponse::success([
            'business_day' => $day,
            'closing' => $closing === null ? null : $presenter->full($closing),
            'earlier_drafts' => $earlier,
        ]);
    }

    public function index(Request $request, ClosingPresenter $presenter): JsonResponse
    {
        $filters = $request->validate([
            'filter.day' => ['nullable', 'date_format:Y-m-d'],
            'filter.from' => ['nullable', 'date_format:Y-m-d'],
            'filter.to' => ['nullable', 'date_format:Y-m-d'],
            'filter.status' => ['nullable', 'in:draft,submitted,approved'],
            'filter.user_id' => ['nullable', 'integer'],
        ]);
        $filter = $filters['filter'] ?? [];

        $closings = CashierClosing::query()->with(['user', 'approver', 'lines'])
            ->when($filter['day'] ?? null, fn ($query, $day) => $query->where('business_day', $day))
            ->when($filter['from'] ?? null, fn ($query, $from) => $query->where('business_day', '>=', $from))
            ->when($filter['to'] ?? null, fn ($query, $to) => $query->where('business_day', '<=', $to))
            ->when($filter['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filter['user_id'] ?? null, fn ($query, $userId) => $query->where('user_id', $userId))
            ->orderByDesc('business_day')->orderBy('id');
        $page = $this->pageOf($closings, $request);

        return ApiResponse::success(collect($page->items())->map(fn (CashierClosing $closing) => $presenter->brief($closing))->values()->all(), $this->pageMeta($page) + [
            'counts' => $this->counts(),
            'summary' => $this->summary(),
        ]);
    }

    /**
     * How many closings sit in each state, for the tabs; drafts from an
     * earlier day are overdue.
     *
     * @return array{submitted: int, draft: int, overdue: int, approved: int}
     */
    private function counts(): array
    {
        $byStatus = CashierClosing::query()->selectRaw('status, COUNT(*) AS total')->groupBy('status')->pluck('total', 'status');
        $today = app(BusinessClock::class)->today(app(CurrentBusiness::class)->require());

        return [
            'submitted' => (int) ($byStatus[ClosingStatus::Submitted->value] ?? 0),
            'draft' => (int) ($byStatus[ClosingStatus::Draft->value] ?? 0),
            'overdue' => CashierClosing::query()->where('status', ClosingStatus::Draft)->where('business_day', '<', $today)->count(),
            'approved' => (int) ($byStatus[ClosingStatus::Approved->value] ?? 0),
        ];
    }

    /**
     * The figures above the list: the net difference counted over the last
     * seven days (short and over cancel out, so both are given), and how
     * many of this month's approved closings matched on the first count.
     *
     * @return array{net_difference_kobo: int, short: int, over: int, matched_first_time_percent: int|null}
     */
    private function summary(): array
    {
        $businessId = app(CurrentBusiness::class)->require();
        $today = CarbonImmutable::parse(app(BusinessClock::class)->today($businessId));
        $differences = CashierClosingLine::query()
            ->join('cashier_closings as closing', function ($join): void {
                $join->on('closing.id', '=', 'cashier_closing_lines.cashier_closing_id')->whereColumn('closing.submission_no', 'cashier_closing_lines.submission_no');
            })
            ->where('closing.business_id', $businessId)
            ->whereIn('closing.status', [ClosingStatus::Submitted->value, ClosingStatus::Approved->value])
            ->where('closing.business_day', '>=', $today->subDays(6)->toDateString())
            ->groupBy('closing.id')
            ->selectRaw('closing.id, SUM(cashier_closing_lines.discrepancy_kobo) AS difference')
            ->pluck('difference')
            ->map(fn ($difference) => (int) $difference);
        $approved = CashierClosing::query()->where('status', ClosingStatus::Approved)->where('business_day', '>=', $today->startOfMonth()->toDateString())->with('lines')->get();
        $firstTime = $approved->filter(fn (CashierClosing $closing) => $closing->submission_no === 1 && $closing->lines->where('submission_no', 1)->sum('discrepancy_kobo') === 0)->count();

        return [
            'net_difference_kobo' => $differences->sum(),
            'short' => $differences->filter(fn (int $difference) => $difference < 0)->count(),
            'over' => $differences->filter(fn (int $difference) => $difference > 0)->count(),
            'matched_first_time_percent' => $approved->isEmpty() ? null : (int) round($firstTime * 100 / $approved->count()),
        ];
    }

    public function show(Request $request, int $closing, ClosingPresenter $presenter): JsonResponse
    {
        $found = $this->find($closing);
        $actor = $this->user($request);

        if ($found->user_id !== $actor->id && ! $actor->checkPermissionTo('closing.approve')) {
            throw new RecordNotFound;
        }

        return ApiResponse::success($presenter->full($found));
    }

    public function save(DeclarationRequest $request, int $closing, SaveDeclaration $save, ClosingPresenter $presenter): JsonResponse
    {
        $saved = $save($this->user($request), $this->find($closing)->id, $request->version(), $request->declaration());

        return ApiResponse::success($presenter->full($saved->fresh() ?? $saved));
    }

    public function submit(DeclarationRequest $request, int $closing, SubmitClosing $submit, ClosingPresenter $presenter, IdempotencyGuard $guard): JsonResponse
    {
        $found = $this->find($closing);

        return $this->once($request, $guard, ['closing_id' => $found->id, 'action' => 'submit', 'body' => $request->validated()], function () use ($request, $found, $submit, $presenter): IdempotentResult {
            $submit($this->user($request), $found->id, $request->version(), $request->declaration());

            return IdempotentResult::fresh(200, $presenter->full($this->find($found->id)));
        });
    }

    public function approve(Request $request, int $closing, DecideClosing $decide, ClosingPresenter $presenter, IdempotencyGuard $guard): JsonResponse
    {
        $found = $this->find($closing);

        return $this->once($request, $guard, ['closing_id' => $found->id, 'action' => 'approve'], function () use ($request, $found, $decide, $presenter): IdempotentResult {
            $decide->approve($this->user($request), $found->id);

            return IdempotentResult::fresh(200, $presenter->full($this->find($found->id)));
        });
    }

    public function return(ReasonRequest $request, int $closing, DecideClosing $decide, ClosingPresenter $presenter, IdempotencyGuard $guard): JsonResponse
    {
        $found = $this->find($closing);

        return $this->once($request, $guard, ['closing_id' => $found->id, 'action' => 'return', 'reason' => $request->reason()], function () use ($request, $found, $decide, $presenter): IdempotentResult {
            $decide->return($this->user($request), $found->id, $request->reason());

            return IdempotentResult::fresh(200, $presenter->full($this->find($found->id)));
        });
    }

    public function reopen(ReasonRequest $request, int $closing, DecideClosing $decide, ClosingPresenter $presenter, IdempotencyGuard $guard): JsonResponse
    {
        $found = $this->find($closing);

        return $this->once($request, $guard, ['closing_id' => $found->id, 'action' => 'reopen', 'reason' => $request->reason()], function () use ($request, $found, $decide, $presenter): IdempotentResult {
            $decide->reopen($this->user($request), $found->id, $request->reason());

            return IdempotentResult::fresh(200, $presenter->full($this->find($found->id)));
        });
    }

    public function posTotal(Request $request, DayPosTotal $total, BusinessClock $clock, CurrentBusiness $business): JsonResponse
    {
        $filters = $request->validate(['day' => ['nullable', 'date_format:Y-m-d']]);

        return ApiResponse::success($total->for($business->require(), $filters['day'] ?? $clock->today($business->require())));
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  \Closure(): IdempotentResult  $operation
     */
    private function once(Request $request, IdempotencyGuard $guard, array $payload, \Closure $operation): JsonResponse
    {
        return ApiResponse::fromIdempotent($guard->run('user:'.$this->user($request)->id, (string) $request->attributes->get(RequireIdempotencyKey::ATTRIBUTE), $payload, $operation));
    }

    private function find(int $id): CashierClosing
    {
        return CashierClosing::query()->with(['user', 'approver', 'lines', 'events.creator'])->whereKey($id)->first() ?? throw new RecordNotFound;
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
