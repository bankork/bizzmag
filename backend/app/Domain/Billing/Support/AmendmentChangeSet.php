<?php

namespace App\Domain\Billing\Support;

use App\Domain\Billing\Calculators\DiscountKind;
use App\Domain\Shared\Payments\RefundIntent;

/**
 * Everything one bill correction changes, validated and saved as a whole
 * (FR-INV-007 rev v1.2). Changes are applied in a fixed order: removals,
 * reinstatements, additions, approvals of extra services, prices, then
 * discounts, so a discount on the whole bill sees the final lines.
 */
final readonly class AmendmentChangeSet
{
    /**
     * @param  list<int>  $removeItemIds
     * @param  list<int>  $reinstateItemIds
     * @param  list<array{catalogue_item_id: int, quantity: int}>  $addItems
     * @param  list<int>  $approveItemIds  Extra services waiting for approval (FR-ADD-011).
     * @param  list<array{order_item_id: int, price_kobo: int}>  $prices
     * @param  list<array{order_item_id: ?int, kind: ?DiscountKind, value: int}>  $discounts  A null kind removes the discount in that place.
     */
    public function __construct(
        public string $reason,
        public array $removeItemIds = [],
        public array $reinstateItemIds = [],
        public array $addItems = [],
        public array $approveItemIds = [],
        public array $prices = [],
        public array $discounts = [],
        public ?RefundIntent $refund = null,
    ) {}

    public function isEmpty(): bool
    {
        return $this->removeItemIds === [] && $this->reinstateItemIds === [] && $this->addItems === []
            && $this->approveItemIds === [] && $this->prices === [] && $this->discounts === [];
    }

    /**
     * What is stored on the revision and compared on an idempotent replay.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'remove' => $this->removeItemIds,
            'reinstate' => $this->reinstateItemIds,
            'add' => $this->addItems,
            'approve' => $this->approveItemIds,
            'prices' => $this->prices,
            'discounts' => array_map(fn (array $discount) => [
                'order_item_id' => $discount['order_item_id'],
                'kind' => $discount['kind']?->value,
                'value' => $discount['value'],
            ], $this->discounts),
            'refund' => $this->refund === null ? null : ['amount_kobo' => $this->refund->amountKobo, 'method' => $this->refund->method],
        ];
    }
}
