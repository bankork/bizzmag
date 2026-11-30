<?php

namespace App\Http\Requests\V1\Billing;

use App\Domain\Billing\Models\R4Decision;
use App\Http\Requests\V1\ReasonRequest;
use Illuminate\Validation\Rule;

/**
 * Reinstate a removed service with recorded work, or confirm its
 * cancellation (FR-REC-003), with a reason.
 */
class ReconciliationDecisionRequest extends ReasonRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return parent::rules() + ['decision' => ['required', Rule::enum(R4Decision::class)]];
    }

    public function decision(): R4Decision
    {
        return R4Decision::from((string) $this->validated('decision'));
    }
}
