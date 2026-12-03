<?php

namespace App\Http\Controllers\Api\V1\Closing;

use App\Domain\Closing\Actions\DecideClosing;
use App\Domain\Closing\Actions\SaveDeclaration;
use App\Domain\Closing\Actions\SubmitClosing;
use App\Domain\Closing\Models\CashierClosing;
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

        return ApiResponse::success(collect($page->items())->map(fn (CashierClosing $closing) => $presenter->brief($closing))->values()->all(), $this->pageMeta($page));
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
