<?php

namespace App\Http\Requests\V1\Bonus;

use App\Domain\Bonus\Models\PayoutMethod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A bonus payout (FR-BON-012): date (not in the future), cash or transfer,
 * and an optional reference (P7 Q3).
 */
class PayBonusRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'paid_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'method' => ['required', Rule::enum(PayoutMethod::class)],
            'reference' => ['nullable', 'string', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['paid_on.before_or_equal' => 'The payout date cannot be in the future.', 'method.required' => 'Choose cash or transfer.'];
    }

    public function paidOn(): string
    {
        return (string) $this->validated('paid_on');
    }

    public function payoutMethod(): PayoutMethod
    {
        return PayoutMethod::from((string) $this->validated('method'));
    }

    public function reference(): ?string
    {
        $reference = trim((string) $this->validated('reference'));

        return $reference === '' ? null : $reference;
    }
}
