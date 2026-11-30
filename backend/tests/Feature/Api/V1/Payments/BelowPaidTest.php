<?php

namespace Tests\Feature\Api\V1\Payments;

use App\Domain\Billing\Calculators\DiscountKind;
use App\Domain\Billing\Models\ApprovalRequest;
use App\Domain\Orders\Models\ItemStatus;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Payments\Models\Refund;
use Tests\Feature\Api\V1\ApiTestCase;
use Tests\Support\BuildsPayments;

/**
 * On an open visit the total may never fall below what was paid: a change
 * that would do so needs a refund of the difference in the same step
 * (FR-PAY-015, §14.25 steps 5 and 6), and a visit with money paid cannot
 * be cancelled.
 */
class BelowPaidTest extends ApiTestCase
{
    use BuildsPayments;

    public function test_removing_an_item_below_what_was_paid_needs_a_refund_of_the_difference(): void
    {
        $salon = $this->salonWithStaff();
        $order = $this->openVisit($salon['business'], $salon['cashier'], [
            ['catalogue_item_id' => $this->service($salon['business'], 'Cornrows', 600_000)->id],
            ['catalogue_item_id' => $this->product($salon['business'], 'Edge control', 400_000)->id],
        ]);
        $product = OrderItem::query()->withoutGlobalScopes()->where('service_order_id', $order->id)->where('type', 'product')->sole();
        $this->pay($salon['cashier'], $order, 1_000_000);
        $cancel = fn (array $body, ?string $key = null) => $this->as($salon['supervisor'])->withHeader('Idempotency-Key', $key ?? $this->idempotencyKey())
            ->postJson("api/v1/order-items/{$product->id}/cancel", ['reason' => 'Out of stock'] + $body);

        $this->as($salon['cashier'])->postJson("api/v1/order-items/{$product->id}/cancel", ['reason' => 'Out of stock'])
            ->assertStatus(409)->assertJsonPath('code', 'REFUND_REQUIRED')->assertJsonPath('data.refund_kobo', 400_000);
        $this->as($salon['cashier'])->withHeader('Idempotency-Key', $this->idempotencyKey())
            ->postJson("api/v1/order-items/{$product->id}/cancel", ['reason' => 'Out of stock', 'refund' => ['amount_kobo' => 400_000, 'method' => 'cash']])
            ->assertForbidden();
        $cancel(['refund' => ['amount_kobo' => 300_000, 'method' => 'cash']])->assertStatus(409)->assertJsonPath('code', 'REFUND_REQUIRED');
        $this->as($salon['supervisor'])->withoutHeader('Idempotency-Key')
            ->postJson("api/v1/order-items/{$product->id}/cancel", ['reason' => 'Out of stock', 'refund' => ['amount_kobo' => 400_000, 'method' => 'cash']])
            ->assertStatus(422)->assertJsonPath('code', 'IDEMPOTENCY_KEY_REQUIRED');
        $this->assertSame(ItemStatus::Requested, $product->refresh()->status, 'Nothing changed while the refund was missing.');

        $key = $this->idempotencyKey();
        $cancel(['refund' => ['amount_kobo' => 400_000, 'method' => 'cash']], $key)->assertOk();
        $cancel(['refund' => ['amount_kobo' => 400_000, 'method' => 'cash']], $key)->assertOk()->assertHeader('Idempotent-Replayed', 'true');

        $this->assertSame(ItemStatus::Cancelled, $product->refresh()->status);
        $this->assertSame(600_000, $this->netPaid($order));
        $this->assertSame(1, Refund::query()->withoutGlobalScopes()->count());
    }

    public function test_a_refund_with_a_change_that_does_not_need_one_is_refused(): void
    {
        $salon = $this->salonWithStaff();
        [$order, $braids] = $this->thirtyThousandVisit($salon);
        $this->pay($salon['cashier'], $order, 500_000);

        $this->as($salon['supervisor'])->withHeader('Idempotency-Key', $this->idempotencyKey())
            ->postJson("api/v1/order-items/{$braids->id}/price-override", ['price_kobo' => 1_800_000, 'reason' => 'Shorter length', 'refund' => ['amount_kobo' => 100_000, 'method' => 'cash']])
            ->assertStatus(422)->assertJsonPath('code', 'REFUND_NOT_NEEDED');
        $this->assertNull($braids->refresh()->override_price_kobo);
    }

    public function test_a_discount_or_a_lower_price_below_what_was_paid_needs_a_refund(): void
    {
        $salon = $this->salonWithStaff();
        [$order, $braids] = $this->thirtyThousandVisit($salon);
        $this->pay($salon['cashier'], $order, 3_000_000);

        $this->as($salon['owner'])->postJson("api/v1/orders/{$order->id}/discounts", ['kind' => 'percent', 'value' => 1000, 'reason' => 'Birthday'])
            ->assertStatus(409)->assertJsonPath('code', 'REFUND_REQUIRED')->assertJsonPath('data.refund_kobo', 300_000);
        $this->as($salon['owner'])->withHeader('Idempotency-Key', $this->idempotencyKey())
            ->postJson("api/v1/orders/{$order->id}/discounts", ['kind' => 'percent', 'value' => 1000, 'reason' => 'Birthday', 'refund' => ['amount_kobo' => 300_000, 'method' => 'pos']])
            ->assertCreated()->assertJsonPath('data.breakdown.total_kobo', 2_700_000)->assertJsonPath('data.paid_kobo', 2_700_000);

        $this->as($salon['supervisor'])->postJson("api/v1/order-items/{$braids->id}/price-override", ['price_kobo' => 1_500_000, 'reason' => 'Shorter length'])
            ->assertStatus(409)->assertJsonPath('code', 'REFUND_REQUIRED');
    }

    public function test_approving_an_over_limit_discount_below_what_was_paid_needs_a_refund(): void
    {
        $salon = $this->salonWithStaff();
        [$order] = $this->thirtyThousandVisit($salon);
        $this->discount($salon['cashier'], $order, null, DiscountKind::Percent, 2000);
        $this->pay($salon['cashier'], $order, 3_000_000);
        $request = ApprovalRequest::query()->withoutGlobalScopes()->sole();

        $this->as($salon['supervisor'])->postJson("api/v1/approvals/{$request->id}/approve")
            ->assertStatus(409)->assertJsonPath('code', 'REFUND_REQUIRED')->assertJsonPath('data.refund_kobo', 600_000);
        $this->as($salon['supervisor'])->withHeader('Idempotency-Key', $this->idempotencyKey())
            ->postJson("api/v1/approvals/{$request->id}/approve", ['refund' => ['amount_kobo' => 600_000, 'method' => 'transfer']])
            ->assertOk()->assertJsonPath('data.breakdown.total_kobo', 2_400_000);
    }

    public function test_a_visit_with_money_paid_cannot_be_cancelled_until_it_is_refunded(): void
    {
        $salon = $this->salonWithStaff();
        [$order] = $this->thirtyThousandVisit($salon);
        $this->pay($salon['cashier'], $order, 1_000_000);

        $this->as($salon['supervisor'])->postJson("api/v1/orders/{$order->id}/cancel", ['reason' => 'Customer left'])
            ->assertStatus(409)->assertJsonPath('code', 'ORDER_HAS_PAYMENTS');

        $this->refund($salon['owner'], $order, 1_000_000);
        $this->as($salon['supervisor'])->postJson("api/v1/orders/{$order->id}/cancel", ['reason' => 'Customer left'])->assertOk();
    }
}
