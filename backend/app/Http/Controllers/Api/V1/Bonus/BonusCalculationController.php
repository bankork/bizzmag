<?php

namespace App\Http\Controllers\Api\V1\Bonus;

use App\Domain\Bonus\Actions\DecideBonus;
use App\Domain\Bonus\Actions\PayBonus;
use App\Domain\Bonus\Models\BonusAdjustment;
use App\Domain\Bonus\Models\BonusCalculation;
use App\Domain\Bonus\Models\BonusStatus;
use App\Domain\Identity\Models\EmployeeProfile;
use App\Domain\Shared\Exceptions\RecordNotFound;
use App\Domain\Shared\Idempotency\IdempotencyGuard;
use App\Domain\Shared\Idempotency\IdempotentResult;
use App\Http\Controllers\Api\V1\Concerns\Paginates;
use App\Http\Controllers\Api\V1\Concerns\RunsOnce;
use App\Http\Controllers\Controller;
use App\Http\Presenters\BonusPresenter;
use App\Http\Requests\V1\Bonus\PayBonusRequest;
use App\Http\Requests\V1\ReasonRequest;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * One bonus: detail with the bills it used, approve, void and pay
 * (SRS §6.9); every adjustment (FR-BON-020); and a person's own bonuses,
 * shown once approved or paid (P7 Q2). Decisions need an Idempotency-Key.
 */
class BonusCalculationController extends Controller
{
    use Paginates;
    use RunsOnce;

    public function show(int $calculation, BonusPresenter $presenter): JsonResponse
    {
        return ApiResponse::success($presenter->calculation($this->find($calculation), full: true));
    }

    /**
     * The bills a bonus used, a page at a time, so a busy month does not
     * load thousands of rows at once.
     */
    public function inputs(Request $request, int $calculation, BonusPresenter $presenter): JsonResponse
    {
        $page = $this->pageRequest($request, 25);
        $rows = $presenter->inputsPage($this->find($calculation), $page['page'], $page['per_page']);

        return ApiResponse::success(collect($rows->items())->values()->all(), $this->pageMeta($rows));
    }

    public function approve(Request $request, int $calculation, DecideBonus $decide, BonusPresenter $presenter, IdempotencyGuard $guard): JsonResponse
    {
        $found = $this->find($calculation);

        return $this->once($request, $guard, ['calculation_id' => $found->id, 'action' => 'approve'], function () use ($request, $found, $decide, $presenter): IdempotentResult {
            $decide->approve($this->user($request), $found->id);

            return IdempotentResult::fresh(200, $presenter->calculation($this->find($found->id), full: true));
        });
    }

    public function void(ReasonRequest $request, int $calculation, DecideBonus $decide, BonusPresenter $presenter, IdempotencyGuard $guard): JsonResponse
    {
        $found = $this->find($calculation);

        return $this->once($request, $guard, ['calculation_id' => $found->id, 'action' => 'void', 'reason' => $request->reason()], function () use ($request, $found, $decide, $presenter): IdempotentResult {
            $decide->void($this->user($request), $found->id, $request->reason());

            return IdempotentResult::fresh(200, $presenter->calculation($this->find($found->id), full: true));
        });
    }

    public function pay(PayBonusRequest $request, int $calculation, PayBonus $pay, BonusPresenter $presenter, IdempotencyGuard $guard): JsonResponse
    {
        $found = $this->find($calculation);

        return $this->once($request, $guard, ['calculation_id' => $found->id, 'action' => 'pay', 'body' => $request->validated()], function () use ($request, $found, $pay, $presenter): IdempotentResult {
            $pay($this->user($request), $found->id, $request->paidOn(), $request->payoutMethod(), $request->reference());

            return IdempotentResult::fresh(200, $presenter->calculation($this->find($found->id), full: true));
        });
    }

    public function adjustments(Request $request, BonusPresenter $presenter): JsonResponse
    {
        $filters = $request->validate(['filter.state' => ['nullable', 'in:waiting,included,used']]);
        $state = $filters['filter']['state'] ?? null;

        $adjustments = BonusAdjustment::query()->with(['employee', 'rule', 'linkedCalculation', 'consumedBy'])
            ->when($state === 'waiting', fn ($query) => $query->whereNull('consumed_by_calculation_id')->whereNull('linked_calculation_id'))
            ->when($state === 'included', fn ($query) => $query->whereNull('consumed_by_calculation_id')->whereNotNull('linked_calculation_id'))
            ->when($state === 'used', fn ($query) => $query->whereNotNull('consumed_by_calculation_id'))
            ->orderByDesc('id');
        $page = $this->pageOf($adjustments, $request);

        return ApiResponse::success(collect($page->items())->map(fn (BonusAdjustment $adjustment) => $presenter->adjustment($adjustment))->values()->all(), $this->pageMeta($page));
    }

    public function mine(Request $request, BonusPresenter $presenter): JsonResponse
    {
        $profile = EmployeeProfile::query()->where('user_id', $this->user($request)->id)->first();

        if ($profile === null) {
            return ApiResponse::success([]);
        }

        $bonuses = BonusCalculation::query()->where('employee_id', $profile->id)
            ->whereIn('status', [BonusStatus::Approved, BonusStatus::Paid])
            ->orderByDesc('period_start')->orderByDesc('id');
        $page = $this->pageOf($bonuses, $request);

        return ApiResponse::success(collect($page->items())->map(fn (BonusCalculation $line) => $presenter->calculation($line, full: true))->values()->all(), $this->pageMeta($page));
    }

    private function find(int $id): BonusCalculation
    {
        return BonusCalculation::query()->whereKey($id)->first() ?? throw new RecordNotFound;
    }
}
