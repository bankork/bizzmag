<?php

namespace App\Domain\Billing\Support;

use App\Domain\Billing\Calculators\InvoiceBreakdown;
use App\Domain\Billing\Models\Discount;
use App\Domain\Orders\Models\OrderItem;
use Illuminate\Database\Eloquent\Collection;

/**
 * A visit's bill as it stands, before or at finalisation.
 */
final readonly class Draft
{
    /**
     * @param  Collection<int, OrderItem>  $items  Billable items, in line order.
     * @param  Collection<int, Discount>  $discounts  Active discounts on the visit.
     * @param  list<array{discount_id: ?int, order_item_id: ?int, message: string}>  $problems  Discounts that no longer fit.
     */
    public function __construct(
        public InvoiceBreakdown $breakdown,
        public Collection $items,
        public Collection $discounts,
        public array $problems,
    ) {}

    public function totalKobo(): int
    {
        return $this->breakdown->totalKobo;
    }

    public function isEmpty(): bool
    {
        return $this->items->isEmpty();
    }

    public function invoiceDiscount(): ?Discount
    {
        return $this->discounts->first(fn (Discount $discount) => $discount->isForWholeBill());
    }
}
