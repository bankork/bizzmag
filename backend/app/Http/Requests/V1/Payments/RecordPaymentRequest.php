<?php

namespace App\Http\Requests\V1\Payments;

use App\Domain\Payments\Models\PaymentMethod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Record a payment (FR-PAY-008, FR-PAY-010). The external reference is the
 * POS slip number or the transfer's sender or bank reference; optional for
 * cash.
 */
class RecordPaymentRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'method' => ['required', Rule::enum(PaymentMethod::class)],
            'amount_kobo' => ['required', 'integer', 'min:1'],
            'external_reference' => ['nullable', 'string', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['amount_kobo.min' => 'Enter an amount above ₦0.'];
    }

    public function paymentMethod(): PaymentMethod
    {
        return PaymentMethod::from((string) $this->validated('method'));
    }

    public function amount(): int
    {
        return (int) $this->validated('amount_kobo');
    }

    public function reference(): ?string
    {
        $reference = trim((string) $this->validated('external_reference'));

        return $reference === '' ? null : $reference;
    }
}
