<?php

namespace App\Http\Requests\V1\Billing;

use App\Domain\Billing\Calculators\DiscountKind;
use App\Domain\Catalogue\Models\CatalogueItem;
use App\Http\Requests\V1\Concerns\RefundRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A discount on one line (order_item_id) or the whole bill, as a fixed
 * amount in kobo or a percentage in basis points, with a reason (FR-DIS-005).
 */
class DiscountRequest extends FormRequest
{
    use RefundRules;

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $kind = DiscountKind::tryFrom((string) $this->input('kind'));

        return [
            'order_item_id' => ['nullable', 'integer', 'min:1'],
            'kind' => ['required', Rule::enum(DiscountKind::class)],
            'value' => ['required', 'integer', 'min:1', 'max:'.($kind === DiscountKind::Percent ? 10_000 : CatalogueItem::MAX_PRICE_KOBO * 1000)],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ] + $this->refundRules();
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reason.required' => 'Give a reason for the discount.',
            'value.max' => 'A percentage discount cannot be more than 100%.',
        ];
    }

    public function orderItemId(): ?int
    {
        $id = $this->validated('order_item_id');

        return $id === null ? null : (int) $id;
    }

    public function kind(): DiscountKind
    {
        return DiscountKind::from((string) $this->validated('kind'));
    }

    public function value(): int
    {
        return (int) $this->validated('value');
    }

    public function reason(): string
    {
        return trim((string) $this->validated('reason'));
    }
}
