<?php

namespace App\Http\Requests\V1\Payments;

use App\Domain\Payments\Models\PaymentMethod;
use App\Http\Requests\V1\ReasonRequest;
use Illuminate\Validation\Rule;

/**
 * Give money back on a visit, with the method used and a reason
 * (FR-REF-001, FR-REF-003).
 */
class RefundRequest extends ReasonRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return parent::rules() + [
            'amount_kobo' => ['required', 'integer', 'min:1'],
            'method' => ['required', Rule::enum(PaymentMethod::class)],
        ];
    }

    public function amount(): int
    {
        return (int) $this->validated('amount_kobo');
    }

    public function paymentMethod(): PaymentMethod
    {
        return PaymentMethod::from((string) $this->validated('method'));
    }
}
