<?php

namespace App\Http\Controllers\Api\V1\Bonus;

use App\Domain\Bonus\Actions\CalculateBonusPeriod;
use App\Domain\Bonus\Actions\SaveBonusRule;
use App\Domain\Bonus\Engine\BasisFigures;
use App\Domain\Bonus\Engine\BonusEngine;
use App\Domain\Bonus\Models\BonusRule;
use App\Domain\Bonus\Models\BonusRun;
use App\Domain\Shared\Exceptions\RecordNotFound;
use App\Domain\Shared\Idempotency\IdempotencyGuard;
use App\Domain\Shared\Idempotency\IdempotentResult;
use App\Http\Controllers\Api\V1\Concerns\RunsOnce;
use App\Http\Controllers\Controller;
use App\Http\Presenters\BonusPresenter;
use App\Http\Requests\V1\Bonus\BonusRuleRequest;
use App\Http\Requests\V1\Bonus\CalculateRequest;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Bonus rules (FR-BON-001 to 007, 015) and calculating a finished period
 * (FR-BON-019). Editing saves a new version. "Try it" runs the engine on a
 * sample figure without saving anything.
 */
class BonusRuleController extends Controller
{
    use RunsOnce;

    public function index(BonusPresenter $presenter): JsonResponse
    {
        return ApiResponse::success(BonusRule::query()->with('currentVersion')->orderByDesc('is_active')->orderBy('name')->get()
            ->map(fn (BonusRule $rule) => $presenter->rule($rule))->values()->all());
    }

    public function show(int $rule, BonusPresenter $presenter): JsonResponse
    {
        return ApiResponse::success($presenter->rule($this->find($rule), withVersions: true));
    }

    public function store(BonusRuleRequest $request, SaveBonusRule $save, BonusPresenter $presenter): JsonResponse
    {
        $rule = $save->create($this->user($request), $request->name(), $request->definition());

        return ApiResponse::success($presenter->rule($rule->fresh() ?? $rule, withVersions: true), status: 201);
    }

    public function update(BonusRuleRequest $request, int $rule, SaveBonusRule $save, BonusPresenter $presenter): JsonResponse
    {
        $saved = $save->update($this->user($request), $this->find($rule)->id, $request->name(), $request->definition());

        return ApiResponse::success($presenter->rule($saved->fresh() ?? $saved, withVersions: true));
    }

    public function activate(Request $request, int $rule, SaveBonusRule $save, BonusPresenter $presenter): JsonResponse
    {
        return ApiResponse::success($presenter->rule($save->setActive($this->user($request), $this->find($rule)->id, true)));
    }

    public function deactivate(Request $request, int $rule, SaveBonusRule $save, BonusPresenter $presenter): JsonResponse
    {
        return ApiResponse::success($presenter->rule($save->setActive($this->user($request), $this->find($rule)->id, false)));
    }

    /**
     * Try it: allocated, collected or services as the sample figure.
     */
    public function preview(BonusRuleRequest $request, BonusEngine $engine): JsonResponse
    {
        $sample = $request->validate(['sample' => ['required', 'integer', 'min:0', 'max:100000000000']]);
        $value = (int) $sample['sample'];
        $definition = $request->definition();
        $figures = new BasisFigures($value, $value, $definition->usesMoneyBasis() ? 0 : $value);

        if ($definition->usesMoneyBasis() && $definition->minimumServices !== null) {
            $figures = new BasisFigures($value, $value, $definition->minimumServices);
        }

        return ApiResponse::success($engine->calculate($definition, $figures)->toArray());
    }

    public function calculate(CalculateRequest $request, int $rule, CalculateBonusPeriod $calculate, BonusPresenter $presenter, IdempotencyGuard $guard): JsonResponse
    {
        $found = $this->find($rule);

        return $this->once($request, $guard, ['rule_id' => $found->id, 'action' => 'calculate', 'period_start' => $request->periodStart()],
            function () use ($request, $found, $calculate, $presenter): IdempotentResult {
                try {
                    $run = $calculate($this->user($request), $found->id, $request->periodStart());
                } catch (InvalidArgumentException $error) {
                    throw ValidationException::withMessages(['period_start' => $error->getMessage()]);
                }

                return IdempotentResult::fresh(201, $presenter->run(BonusRun::query()->findOrFail($run->id)));
            });
    }

    private function find(int $id): BonusRule
    {
        return BonusRule::query()->with('currentVersion')->whereKey($id)->first() ?? throw new RecordNotFound;
    }
}
