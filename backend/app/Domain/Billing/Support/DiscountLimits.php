<?php

namespace App\Domain\Billing\Support;

use App\Domain\Billing\Calculators\DiscountKind;
use App\Domain\Billing\Models\Discount;
use App\Domain\Identity\Support\DiscountCap;
use App\Models\User;

/**
 * Whether a discount is within a person's cap (FR-DIS-004, P1 role caps).
 *
 * The percentage cap is measured against what the discount applies to: the
 * line's value, or the bill after line discounts. A fixed amount counts as
 * the percentage it is of that base. The naira cap per invoice counts the
 * discounts this person gave on the bill: ones they applied within their
 * own cap, and ones they approved (P4 Q1).
 */
final class DiscountLimits
{
    /**
     * @param  Draft  $draft  The bill priced with the candidate discount in place.
     * @param  Discount  $candidate  The discount being applied or approved.
     */
    public function allows(User $user, Draft $draft, Discount $candidate): bool
    {
        $caps = DiscountCap::for($user);

        if ($caps['percent_bp'] !== null && ! $this->withinPercent($caps['percent_bp'], $draft, $candidate)) {
            return false;
        }

        if ($caps['per_invoice_kobo'] !== null && $this->countedFor($user, $draft, $candidate) > $caps['per_invoice_kobo']) {
            return false;
        }

        return true;
    }

    /**
     * The naira value of a discount on this bill.
     */
    public function amountOf(Draft $draft, Discount $discount): int
    {
        if ($discount->isForWholeBill()) {
            return $draft->breakdown->invoiceDiscountKobo;
        }

        return $draft->breakdown->line((int) $discount->order_item_id)->lineDiscountKobo ?? 0;
    }

    private function withinPercent(int $capBp, Draft $draft, Discount $candidate): bool
    {
        if ($candidate->kind === DiscountKind::Percent) {
            return (int) $candidate->value_bp <= $capBp;
        }

        $base = $this->baseOf($draft, $candidate);

        return $this->amountOf($draft, $candidate) * 10_000 <= $capBp * $base;
    }

    private function baseOf(Draft $draft, Discount $discount): int
    {
        if ($discount->isForWholeBill()) {
            return $draft->breakdown->subtotalKobo - $draft->breakdown->lineDiscountTotalKobo;
        }

        return $draft->breakdown->line((int) $discount->order_item_id)->lineValueKobo ?? 0;
    }

    private function countedFor(User $user, Draft $draft, Discount $candidate): int
    {
        $total = 0;

        foreach ($draft->discounts as $discount) {
            $mine = $discount === $candidate
                || ($discount->approved_by === $user->id)
                || ($discount->approval_request_id === null && $discount->applied_by === $user->id);

            if ($mine) {
                $total += $this->amountOf($draft, $discount);
            }
        }

        return $total;
    }
}
