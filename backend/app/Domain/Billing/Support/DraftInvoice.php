<?php

namespace App\Domain\Billing\Support;

use App\Domain\Billing\Calculators\DiscountInput;
use App\Domain\Billing\Calculators\DiscountKind;
use App\Domain\Billing\Calculators\InvoiceCalculator;
use App\Domain\Billing\Calculators\InvoiceInput;
use App\Domain\Billing\Calculators\LineInput;
use App\Domain\Billing\Calculators\LineType;
use App\Domain\Billing\Calculators\TaxRule;
use App\Domain\Billing\Models\Discount;
use App\Domain\Billing\Models\DiscountStatus;
use App\Domain\Business\Models\TaxSetting;
use App\Domain\Orders\Models\ItemStatus;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Orders\Models\ServiceOrder;
use App\Domain\Shared\Money\Rounding;
use App\Domain\Shared\Tax\TaxMode;
use Illuminate\Database\Eloquent\Collection;

/**
 * Turns a visit into the input of the P0 invoice calculator (SRS §7.6.3)
 * and runs it. The draft preview, finalisation and (from P5) amendments use
 * this one path, so they always agree.
 *
 * Billable means Requested or Approved: unrecorded and disputed services are
 * included, extra services waiting for approval are not (FR-ADD-004,
 * FR-INV-014). A discount on a line that is no longer billable is ignored.
 * A fixed discount that has become larger than what it applies to is left
 * out and reported, so the screen can say what to fix.
 */
final class DraftInvoice
{
    public function __construct(private readonly InvoiceCalculator $calculator) {}

    /**
     * @param  array{replace?: Discount}  $options  Price a discount that is not saved yet, in place of the active one in its scope.
     */
    public function for(ServiceOrder $order, array $options = []): Draft
    {
        $items = OrderItem::query()->where('service_order_id', $order->id)
            ->whereIn('status', [ItemStatus::Requested, ItemStatus::Approved])
            ->orderBy('id')->get();
        $discounts = $this->discounts($order, $options['replace'] ?? null);
        $problems = [];
        $lines = [];

        foreach ($items as $item) {
            $discount = $discounts->first(fn (Discount $candidate) => $candidate->order_item_id === $item->id);
            $input = $discount?->input();

            if ($discount !== null && $discount->kind === DiscountKind::Fixed && (int) $discount->value_kobo > $item->lineValueKobo()) {
                $problems[] = ['discount_id' => $discount->id, 'order_item_id' => $item->id, 'message' => "The discount on {$item->name_snapshot} is larger than its price."];
                $input = null;
            }

            $lines[] = new LineInput(
                key: $item->id,
                type: $item->isService() ? LineType::Service : LineType::Product,
                unitPriceKobo: $item->override_price_kobo ?? $item->unit_price_kobo,
                quantity: $item->quantity,
                taxable: $item->taxable_snapshot,
                discount: $input,
                description: $item->name_snapshot,
            );
        }

        $invoiceDiscount = $discounts->first(fn (Discount $discount) => $discount->isForWholeBill());
        $invoiceInput = $invoiceDiscount?->input();

        if ($invoiceDiscount !== null && $invoiceDiscount->kind === DiscountKind::Fixed) {
            $remaining = $this->valueAfterLineDiscounts($lines);

            if ((int) $invoiceDiscount->value_kobo > $remaining) {
                $problems[] = ['discount_id' => $invoiceDiscount->id, 'order_item_id' => null, 'message' => 'The discount on the whole bill is larger than the bill.'];
                $invoiceInput = null;
            }
        }

        $breakdown = $this->calculator->calculate(new InvoiceInput($lines, $this->tax($order), $invoiceInput));

        return new Draft($breakdown, $items, $discounts, $problems);
    }

    /**
     * The tax that applies to bills finalised now (FR-TAX-001).
     */
    public function tax(ServiceOrder $order): TaxRule
    {
        $setting = TaxSetting::query()->withoutGlobalScopes()->where('business_id', $order->business_id)->first();

        if ($setting === null || ! $setting->enabled) {
            return TaxRule::disabled();
        }

        return $setting->mode === TaxMode::Inclusive
            ? TaxRule::inclusive($setting->rate_bp, $setting->name)
            : TaxRule::exclusive($setting->rate_bp, $setting->name);
    }

    /**
     * @return Collection<int, Discount>
     */
    private function discounts(ServiceOrder $order, ?Discount $replacement): Collection
    {
        $active = Discount::query()->where('service_order_id', $order->id)->where('status', DiscountStatus::Active)->orderBy('id')->get();

        if ($replacement === null) {
            return $active;
        }

        $kept = $active->reject(fn (Discount $discount) => $discount->order_item_id === $replacement->order_item_id)->values();
        $kept->push($replacement);

        return $kept;
    }

    /**
     * @param  list<LineInput>  $lines
     */
    private function valueAfterLineDiscounts(array $lines): int
    {
        $total = 0;

        foreach ($lines as $line) {
            $value = Rounding::multiply($line->unitPriceKobo, $line->quantity);
            $total += $value - self::amount($line->discount, $value);
        }

        return $total;
    }

    /**
     * The naira amount of a discount on a base, rounded as the calculator rounds it.
     */
    public static function amount(?DiscountInput $discount, int $baseKobo): int
    {
        if ($discount === null) {
            return 0;
        }

        return $discount->kind === DiscountKind::Fixed
            ? $discount->value
            : Rounding::roundDiv(Rounding::multiply($baseKobo, $discount->value), 10_000);
    }
}
