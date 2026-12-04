<?php

namespace App\Http\Controllers\Api\V1\Execution;

use App\Domain\Business\Models\Business;
use App\Domain\Execution\Actions\CancelExecution;
use App\Domain\Execution\Actions\CorrectExecution;
use App\Domain\Execution\Actions\DismissDispute;
use App\Domain\Execution\Actions\DisputeExecution;
use App\Domain\Execution\Actions\EditContributors;
use App\Domain\Execution\Actions\JoinExecution;
use App\Domain\Execution\Actions\OverrideAllocation;
use App\Domain\Execution\Actions\SubmitExecution;
use App\Domain\Execution\Models\Execution;
use App\Domain\Identity\Models\EmployeeProfile;
use App\Domain\Identity\Support\SalonStaff;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Payments\Support\BusinessClock;
use App\Domain\Reporting\Support\Period;
use App\Domain\Shared\Exceptions\RecordNotFound;
use App\Domain\Shared\Idempotency\IdempotencyGuard;
use App\Domain\Shared\Idempotency\IdempotentResult;
use App\Domain\Shared\Tenancy\CurrentBusiness;
use App\Http\Controllers\Api\V1\Concerns\FindsVisits;
use App\Http\Controllers\Api\V1\Concerns\Paginates;
use App\Http\Controllers\Controller;
use App\Http\Middleware\RequireIdempotencyKey;
use App\Http\Presenters\OrderPresenter;
use App\Http\Requests\V1\Execution\AllocationRequest;
use App\Http\Requests\V1\Execution\ContributorsRequest;
use App\Http\Requests\V1\Execution\CorrectExecutionRequest;
use App\Http\Requests\V1\Execution\SubmitExecutionRequest;
use App\Http\Requests\V1\ReasonRequest;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use LogicException;

/**
 * Recorded work (SRS §4.6, §4.7, §6.3). Submitting needs an
 * Idempotency-Key, so a double tap or a retry on a weak signal records once
 * (§7.7.4). The other commands answer with the whole visit.
 */
class ExecutionController extends Controller
{
    use FindsVisits, Paginates;

    public function store(SubmitExecutionRequest $request, int $orderItem, SubmitExecution $submit, IdempotencyGuard $guard): JsonResponse
    {
        $actor = $this->viewer($request);
        $item = $this->findItem($orderItem);
        $payload = ['order_item_id' => $item->id, 'contributors' => $request->colleagueIds(), 'primary' => $request->primaryEmployeeId()];

        $result = $guard->run('user:'.$actor->id, (string) $request->attributes->get(RequireIdempotencyKey::ATTRIBUTE), $payload, function () use ($actor, $item, $request, $submit): IdempotentResult {
            $execution = $submit($actor, $item, $request->colleagueIds(), $request->primaryEmployeeId());
            $execution->load(['contributors.employee', 'submitter', 'disputer']);

            return IdempotentResult::fresh(201, OrderPresenter::for($actor)->execution($execution) + ['order_id' => $item->service_order_id]);
        });

        return ApiResponse::fromIdempotent($result);
    }

    public function join(Request $request, int $execution, JoinExecution $join): JsonResponse
    {
        return $this->respond($request, $join($this->viewer($request), $this->findExecution($execution)));
    }

    public function contributors(ContributorsRequest $request, int $execution, EditContributors $edit): JsonResponse
    {
        return $this->respond($request, $edit($this->viewer($request), $this->findExecution($execution), $request->employeeIds()));
    }

    public function allocation(AllocationRequest $request, int $execution, OverrideAllocation $override): JsonResponse
    {
        $method = $request->splitMethod() ?? throw new LogicException('The method is validated as required.');

        return $this->respond($request, $override(
            $this->viewer($request), $this->findExecution($execution), $method, $request->reason(),
            $request->primaryEmployeeId(), $request->primaryShareBp(), $request->customShares(),
        ));
    }

    public function dispute(ReasonRequest $request, int $execution, DisputeExecution $dispute): JsonResponse
    {
        return $this->respond($request, $dispute($this->viewer($request), $this->findExecution($execution), $request->reason()));
    }

    public function dismissDispute(ReasonRequest $request, int $execution, DismissDispute $dismiss): JsonResponse
    {
        return $this->respond($request, $dismiss($this->viewer($request), $this->findExecution($execution), $request->reason()));
    }

    public function correct(CorrectExecutionRequest $request, int $execution, CorrectExecution $correct): JsonResponse
    {
        return $this->respond($request, $correct(
            $this->viewer($request), $this->findExecution($execution), $request->employeeIds(), $request->primaryEmployeeId(),
            $request->reason(), $request->splitMethod(), $request->primaryShareBp(), $request->customShares(),
        ));
    }

    public function cancel(ReasonRequest $request, int $execution, CancelExecution $cancel): JsonResponse
    {
        return $this->respond($request, $cancel($this->viewer($request), $this->findExecution($execution), $request->reason()));
    }

    /**
     * The person's own recorded work, newest first (UI-010 "submission
     * history"). period=today|week|month narrows it to work recorded in
     * that part of the salon's calendar; kind=solo|shared to work done
     * alone or with others. meta.summary counts the period before the kind
     * filter, so the phone can show both totals at once.
     */
    public function mine(Request $request, SalonStaff $staff, BusinessClock $clock, CurrentBusiness $business): JsonResponse
    {
        $viewer = $this->viewer($request);

        return $this->workOf($request, $staff->profileFor($viewer) ?? $viewer->employeeProfile, $clock, $business);
    }

    /**
     * One staff member's recorded work, for their profile (report.team).
     * The same list and filters as their own My work.
     */
    public function ofEmployee(Request $request, int $employee, BusinessClock $clock, CurrentBusiness $business): JsonResponse
    {
        $profile = EmployeeProfile::query()->whereKey($employee)->first() ?? throw new RecordNotFound;

        return $this->workOf($request, $profile, $clock, $business);
    }

    private function workOf(Request $request, ?EmployeeProfile $own, BusinessClock $clock, CurrentBusiness $business): JsonResponse
    {
        $filters = $request->validate([
            'period' => ['nullable', Rule::in(['today', 'week', 'month'])],
            'kind' => ['nullable', Rule::in(['solo', 'shared'])],
        ]);
        $viewer = $this->viewer($request);

        if ($own === null) {
            return ApiResponse::success([], ['pagination' => ['page' => 1, 'per_page' => self::DEFAULT_PER_PAGE, 'total' => 0, 'last_page' => 1], 'summary' => ['total' => 0, 'solo' => 0, 'shared' => 0]]);
        }

        $businessId = $business->require();
        $period = isset($filters['period'])
            ? Period::preset($filters['period'], $clock->today($businessId), (string) Business::query()->whereKey($businessId)->value('timezone'))
            : null;
        $base = Execution::query()
            ->whereHas('contributors', fn ($contributor) => $contributor->where('employee_id', $own->id))
            ->when($period !== null, fn ($query) => $query->where('submitted_at', '>=', $period?->startsAt())->where('submitted_at', '<', $period?->endsBefore()));
        $summary = [
            'total' => (clone $base)->count(),
            'solo' => (clone $base)->has('contributors', '=', 1)->count(),
            'shared' => (clone $base)->has('contributors', '>', 1)->count(),
        ];
        $executions = $this->pageOf(
            $base->with(['contributors.employee', 'submitter', 'disputer', 'item.order.customer'])
                ->when(($filters['kind'] ?? null) === 'solo', fn ($query) => $query->has('contributors', '=', 1))
                ->when(($filters['kind'] ?? null) === 'shared', fn ($query) => $query->has('contributors', '>', 1))
                ->orderByDesc('submitted_at')->orderByDesc('id'),
            $request,
        );
        $presenter = OrderPresenter::for($viewer);

        return ApiResponse::success(
            collect($executions->items())->map(fn (Execution $execution) => $presenter->execution($execution) + [
                'item_name' => $execution->item->name_snapshot,
                'order' => ['id' => $execution->item->service_order_id, 'reference' => $execution->item->order->reference, 'customer_name' => $execution->item->order->displayName(), 'status' => $execution->item->order->status->value],
                'my_share_bp' => $execution->contributors->firstWhere('employee_id', $own->id)?->share_bp,
            ])->values()->all(),
            $this->pageMeta($executions) + ['summary' => $summary],
        );
    }

    private function respond(Request $request, Execution $execution): JsonResponse
    {
        $orderId = (int) OrderItem::query()->whereKey($execution->order_item_id)->value('service_order_id');

        return $this->orderResponse($request, $orderId);
    }
}
