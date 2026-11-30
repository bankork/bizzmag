<?php

namespace App\Http\Requests\V1\Concerns;

use App\Domain\Payments\Models\PaymentMethod;
use App\Domain\Shared\Payments\RefundIntent;
use Illuminate\Validation\Rule;

/**
 * An optional refund sent with a change that lowers a visit's total below
 * what was paid (FR-PAY-015): {"refund": {"amount_kobo": 400000, "method": "cash"}}.
 */
trait RefundRules
{
    /**
     * @return array<string, list<mixed>>
     */
    protected function refundRules(): array
    {
        return [
            'refund' => ['sometimes', 'nullable', 'array'],
            'refund.amount_kobo' => ['required_with:refund', 'integer', 'min:1'],
            'refund.method' => ['required_with:refund', Rule::enum(PaymentMethod::class)],
        ];
    }

    public function refundIntent(): ?RefundIntent
    {
        $refund = $this->validated('refund');

        if (! is_array($refund) || $refund === []) {
            return null;
        }

        return new RefundIntent((int) $refund['amount_kobo'], (string) $refund['method']);
    }
}
