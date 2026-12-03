<?php

namespace App\Http\Controllers\Api\V1\Bonus;

use App\Domain\Bonus\Actions\DecideBonus;
use App\Domain\Bonus\Models\BonusRun;
use App\Domain\Shared\Exceptions\RecordNotFound;
use App\Domain\Shared\Idempotency\IdempotencyGuard;
use App\Domain\Shared\Idempotency\IdempotentResult;
use App\Http\Controllers\Api\V1\Concerns\Paginates;
use App\Http\Controllers\Api\V1\Concerns\RunsOnce;
use App\Http\Controllers\Controller;
use App\Http\Presenters\BonusPresenter;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Calculation runs: the latest run of each rule and period, newest period
 * first, and one run with every live bonus of its period. Approving a run
 * approves all its Calculated bonuses together, or none.
 */
class BonusRunController extends Controller
{
    use Paginates;
    use RunsOnce;

    public function index(Request $request, BonusPresenter $presenter): JsonResponse
    {
        $filters = $request->validate(['filter.rule_id' => ['nullable', 'integer']]);
        $ruleId = $filters['filter']['rule_id'] ?? null;

        $runs = BonusRun::query()->whereNull('replaced_at')
            ->when($ruleId !== null, fn ($query) => $query->where('bonus_rule_id', $ruleId))
            ->orderByDesc('period_start')->orderByDesc('id');
        $page = $this->pageOf($runs, $request);

        return ApiResponse::success(collect($page->items())->map(fn (BonusRun $run) => $presenter->runBrief($run))->values()->all(), $this->pageMeta($page));
    }

    public function show(int $run, BonusPresenter $presenter): JsonResponse
    {
        return ApiResponse::success($presenter->run($this->find($run)));
    }

    public function approve(Request $request, int $run, DecideBonus $decide, BonusPresenter $presenter, IdempotencyGuard $guard): JsonResponse
    {
        $found = $this->find($run);

        return $this->once($request, $guard, ['run_id' => $found->id, 'action' => 'approve'], function () use ($request, $found, $decide, $presenter): IdempotentResult {
            $decide->approvePeriod($this->user($request), $found->bonus_rule_id, $found->period_start);

            return IdempotentResult::fresh(200, $presenter->run($this->find($found->id)));
        });
    }

    private function find(int $id): BonusRun
    {
        return BonusRun::query()->whereKey($id)->first() ?? throw new RecordNotFound;
    }
}
