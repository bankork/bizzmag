<?php

namespace App\Http\Requests\V1\Billing;

use App\Domain\Billing\Calculators\DiscountKind;
use App\Domain\Billing\Support\AmendmentChangeSet;
use App\Domain\Catalogue\Models\CatalogueItem;
use App\Http\Requests\V1\Concerns\RefundRules;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A bill correction (FR-INV-007): the change set, a reason, an optional
 * refund, and, when saving, the new total the preview showed.
 *
 * Discounts: kind "fixed" (value in kobo), "percent" (value in basis
 * points) or "none" to remove the discount in that place; order_item_id
 * null means the whole bill.
 */
class AmendmentRequest extends FormRequest
{
    use RefundRules;

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:3', 'max:500'],
            'displayed_total_kobo' => [$this->routeIs('*.preview') ? 'nullable' : 'required', 'integer', 'min:0'],
            'remove' => ['sometimes', 'array', 'max:50'],
            'remove.*' => ['integer', 'min:1', 'distinct'],
            'reinstate' => ['sometimes', 'array', 'max:50'],
            'reinstate.*' => ['integer', 'min:1', 'distinct'],
            'approve' => ['sometimes', 'array', 'max:50'],
            'approve.*' => ['integer', 'min:1', 'distinct'],
            'add' => ['sometimes', 'array', 'max:50'],
            'add.*.catalogue_item_id' => ['required', 'integer', 'min:1'],
            'add.*.quantity' => ['sometimes', 'integer', 'min:1', 'max:999'],
            'prices' => ['sometimes', 'array', 'max:50'],
            'prices.*.order_item_id' => ['required', 'integer', 'min:1', 'distinct'],
            'prices.*.price_kobo' => ['required', 'integer', 'min:0', 'max:'.CatalogueItem::MAX_PRICE_KOBO],
            'discounts' => ['sometimes', 'array', 'max:50'],
            'discounts.*.order_item_id' => ['present', 'nullable', 'integer', 'min:1'],
            'discounts.*.kind' => ['required', 'in:fixed,percent,none'],
            'discounts.*.value' => ['required_unless:discounts.*.kind,none', 'nullable', 'integer', 'min:1'],
        ] + $this->refundRules();
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['reason.required' => 'Say why the bill is being corrected.'];
    }

    public function changeSet(): AmendmentChangeSet
    {
        $ints = fn (string $key): array => array_values(array_map('intval', (array) $this->validated($key, [])));

        return new AmendmentChangeSet(
            reason: trim((string) $this->validated('reason')),
            removeItemIds: $ints('remove'),
            reinstateItemIds: $ints('reinstate'),
            addItems: array_values(array_map(fn (array $add) => [
                'catalogue_item_id' => (int) $add['catalogue_item_id'],
                'quantity' => (int) ($add['quantity'] ?? 1),
            ], (array) $this->validated('add', []))),
            approveItemIds: $ints('approve'),
            prices: array_values(array_map(fn (array $price) => [
                'order_item_id' => (int) $price['order_item_id'],
                'price_kobo' => (int) $price['price_kobo'],
            ], (array) $this->validated('prices', []))),
            discounts: array_values(array_map(fn (array $discount) => [
                'order_item_id' => $discount['order_item_id'] === null ? null : (int) $discount['order_item_id'],
                'kind' => $discount['kind'] === 'none' ? null : DiscountKind::from($discount['kind']),
                'value' => (int) ($discount['value'] ?? 0),
            ], (array) $this->validated('discounts', []))),
            refund: $this->refundIntent(),
        );
    }

    public function displayedTotal(): int
    {
        return (int) $this->validated('displayed_total_kobo');
    }
}
