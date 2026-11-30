<?php

namespace Tests\Feature\Api\V1\Billing;

use App\Domain\Audit\AuditEvent;
use App\Domain\Billing\Calculators\DiscountKind;
use App\Domain\Billing\Models\ApprovalRequest;
use App\Domain\Billing\Models\Discount;
use App\Domain\Notifications\Models\InAppNotification;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Orders\Models\ServiceOrder;
use Tests\Feature\Api\V1\ApiTestCase;
use Tests\Support\BuildsBills;

/**
 * Discounts within and above a person's cap (FR-DIS-001 to 008,
 * FR-ADD-008 to 010, SRS §6.4, §14.5 steps 3 to 5, §14.24). Default caps:
 * cashier 10% and ₦5,000 per invoice, supervisor 30%, owner unlimited.
 */
class DiscountTest extends ApiTestCase
{
    use BuildsBills;

    public function test_a_cashier_gives_ten_percent_at_once(): void
    {
        $salon = $this->salonWithStaff();
        [$order, $braids] = $this->visit($salon, 2_000_000);

        $this->as($salon['cashier'])->postJson("api/v1/orders/{$order->id}/discounts", ['order_item_id' => $braids->id, 'kind' => 'percent', 'value' => 1000, 'reason' => 'Loyal customer'])
            ->assertCreated()
            ->assertJsonPath('data.discounts.0.amount_kobo', 200_000)
            ->assertJsonPath('data.breakdown.total_kobo', 1_800_000)
            ->assertJsonPath('data.pending_discounts', []);

        $this->assertSame(1, AuditEvent::query()->where('action', 'discount.applied')->count());
    }

    public function test_twenty_percent_waits_for_a_supervisor_who_approves_it(): void
    {
        $salon = $this->salonWithStaff();
        [$order, $braids] = $this->visit($salon, 2_000_000);

        $this->as($salon['cashier'])->postJson("api/v1/orders/{$order->id}/discounts", ['order_item_id' => $braids->id, 'kind' => 'percent', 'value' => 2000, 'reason' => 'Bridal party'])
            ->assertCreated()
            ->assertJsonPath('data.breakdown.total_kobo', 2_000_000)
            ->assertJsonPath('data.pending_discounts.0.mine', true);
        $request = ApprovalRequest::query()->withoutGlobalScopes()->sole();

        $this->as($salon['cashier'])->postJson("api/v1/approvals/{$request->id}/approve")->assertForbidden();
        $this->as($salon['supervisor'])->getJson('api/v1/approvals')->assertOk()
            ->assertJsonPath('data.0.type', 'discount')
            ->assertJsonPath('data.0.amount_kobo', 400_000)
            ->assertJsonPath('data.0.total_after_kobo', 1_600_000);
        $this->assertSame(1, InAppNotification::query()->withoutGlobalScopes()->where('type', 'discount.pending')->where('user_id', $salon['supervisor']->id)->count());

        $this->as($salon['supervisor'])->postJson("api/v1/approvals/{$request->id}/approve")->assertOk()
            ->assertJsonPath('data.breakdown.total_kobo', 1_600_000)
            ->assertJsonPath('data.discounts.0.approved_by', 'Tola Supervisor');

        $notice = InAppNotification::query()->withoutGlobalScopes()->where('type', 'discount.decided')->sole();
        $this->assertSame($salon['cashier']->id, $notice->user_id);
        $this->assertStringNotContainsString('₦', $notice->title.$notice->body);
    }

    public function test_nobody_approves_their_own_request_and_approvers_stay_within_their_own_cap(): void
    {
        $salon = $this->salonWithStaff();
        [$order, $braids] = $this->visit($salon, 2_000_000);

        $this->discount($salon['supervisor'], $order, $braids->id, DiscountKind::Percent, 3500);
        $own = ApprovalRequest::query()->withoutGlobalScopes()->sole();
        $this->as($salon['supervisor'])->postJson("api/v1/approvals/{$own->id}/approve")->assertForbidden()->assertJsonPath('code', 'SEGREGATION_OF_DUTIES');

        $this->discount($salon['cashier'], $order, null, DiscountKind::Percent, 4000);
        $over = ApprovalRequest::query()->withoutGlobalScopes()->where('requested_by', $salon['cashier']->id)->sole();
        $this->as($salon['supervisor'])->postJson("api/v1/approvals/{$over->id}/approve")->assertForbidden()->assertJsonPath('code', 'APPROVER_CAP_EXCEEDED');

        $this->as($salon['owner'])->postJson("api/v1/approvals/{$over->id}/approve")->assertOk()->assertJsonPath('data.breakdown.invoice_discount_kobo', 800_000);
    }

    public function test_the_naira_cap_counts_what_that_person_gave_on_the_bill(): void
    {
        $salon = $this->salonWithStaff();
        $order = $this->openVisit($salon['business'], $salon['cashier'], [
            ['catalogue_item_id' => $this->service($salon['business'], 'Box braids', 4_000_000)->id],
            ['catalogue_item_id' => $this->service($salon['business'], 'Pedicure', 4_000_000)->id],
            ['catalogue_item_id' => $this->service($salon['business'], 'Lashes', 4_000_000)->id],
        ]);
        [$first, $second, $third] = OrderItem::query()->withoutGlobalScopes()->where('service_order_id', $order->id)->orderBy('id')->get()->all();

        $this->assertSame('active', $this->discount($salon['cashier'], $order, $first->id, DiscountKind::Fixed, 300_000)->status->value);
        $this->assertSame('pending', $this->discount($salon['cashier'], $order, $second->id, DiscountKind::Fixed, 300_000)->status->value);

        $this->discount($salon['supervisor'], $order, $third->id, DiscountKind::Fixed, 1_000_000);
        $this->assertSame('active', $this->discount($salon['cashier'], $order, $second->id, DiscountKind::Fixed, 200_000)->status->value);
    }

    public function test_a_new_discount_replaces_the_old_one_which_stays_on_record(): void
    {
        $salon = $this->salonWithStaff();
        [$order, $braids] = $this->visit($salon, 2_000_000);

        $first = $this->discount($salon['cashier'], $order, $braids->id, DiscountKind::Percent, 500);
        $this->discount($salon['cashier'], $order, $braids->id, DiscountKind::Fixed, 100_000);

        $this->assertSame('removed', Discount::query()->withoutGlobalScopes()->findOrFail($first->id)->status->value);
        $this->assertSame(1_900_000, $this->draftTotal($order));
    }

    public function test_a_discount_larger_than_its_line_is_refused(): void
    {
        $salon = $this->salonWithStaff();
        [$order, $braids] = $this->visit($salon, 2_000_000);

        $this->as($salon['owner'])->postJson("api/v1/orders/{$order->id}/discounts", ['order_item_id' => $braids->id, 'kind' => 'fixed', 'value' => 2_000_001, 'reason' => 'Oops'])
            ->assertStatus(422)->assertJsonPath('code', 'DISCOUNT_TOO_LARGE');
        $this->as($salon['owner'])->postJson("api/v1/orders/{$order->id}/discounts", ['kind' => 'percent', 'value' => 10_001, 'reason' => 'Oops'])
            ->assertStatus(422);
        $this->assertSame(0, Discount::query()->withoutGlobalScopes()->count());
    }

    public function test_a_fixed_discount_left_larger_than_the_bill_stops_finalisation_until_changed(): void
    {
        $salon = $this->salonWithStaff();
        $order = $this->openVisit($salon['business'], $salon['cashier'], [
            ['catalogue_item_id' => $this->service($salon['business'], 'Knotless braids', 2_000_000)->id],
            ['catalogue_item_id' => $this->service($salon['business'], 'Wash', 300_000)->id],
        ]);
        [$braids, $wash] = OrderItem::query()->withoutGlobalScopes()->where('service_order_id', $order->id)->orderBy('id')->get()->all();
        $this->record($salon['ada'], $wash);
        $discount = $this->discount($salon['owner'], $order, null, DiscountKind::Fixed, 1_000_000);
        $this->as($salon['cashier'])->postJson("api/v1/order-items/{$braids->id}/cancel", ['reason' => 'No time today'])->assertOk();

        $this->as($salon['cashier'])->getJson("api/v1/orders/{$order->id}/invoice-preview")->assertOk()
            ->assertJsonPath('data.can_finalise', false)
            ->assertJsonPath('data.problems.0.discount_id', $discount->id);
        $this->finaliseOverApi($salon['cashier'], $order, 300_000)->assertStatus(422)->assertJsonPath('code', 'DISCOUNT_TOO_LARGE');

        $this->as($salon['cashier'])->postJson("api/v1/discounts/{$discount->id}/remove", ['reason' => 'Braids were not done'])->assertOk()
            ->assertJsonPath('data.can_finalise', true);
    }

    public function test_only_the_requester_withdraws_a_request_and_a_cancelled_visit_withdraws_the_rest(): void
    {
        $salon = $this->salonWithStaff();
        [$order, $braids] = $this->visit($salon, 2_000_000);
        $this->discount($salon['cashier'], $order, $braids->id, DiscountKind::Percent, 2000);
        $request = ApprovalRequest::query()->withoutGlobalScopes()->sole();

        $this->as($salon['supervisor'])->postJson("api/v1/approvals/{$request->id}/withdraw")->assertForbidden();
        $this->as($salon['cashier'])->postJson("api/v1/approvals/{$request->id}/withdraw")->assertOk()->assertJsonPath('data.pending_discounts', []);

        $this->discount($salon['cashier'], $order, null, DiscountKind::Percent, 2500);
        $this->as($salon['supervisor'])->postJson("api/v1/orders/{$order->id}/cancel", ['reason' => 'Customer left'])->assertOk();

        $this->assertSame(['withdrawn', 'withdrawn'], ApprovalRequest::query()->withoutGlobalScopes()->orderBy('id')->get()->map(fn (ApprovalRequest $r) => $r->status->value)->all());
    }

    public function test_a_rejection_needs_a_reason_and_leaves_the_bill_as_it_was(): void
    {
        $salon = $this->salonWithStaff();
        [$order, $braids] = $this->visit($salon, 2_000_000);
        $this->discount($salon['cashier'], $order, $braids->id, DiscountKind::Percent, 2000);
        $request = ApprovalRequest::query()->withoutGlobalScopes()->sole();

        $this->as($salon['supervisor'])->postJson("api/v1/approvals/{$request->id}/reject")->assertStatus(422);
        $this->as($salon['supervisor'])->postJson("api/v1/approvals/{$request->id}/reject", ['reason' => 'Not a regular'])->assertOk()
            ->assertJsonPath('data.breakdown.total_kobo', 2_000_000);
        $this->as($salon['supervisor'])->postJson("api/v1/approvals/{$request->id}/approve")->assertStatus(409)->assertJsonPath('code', 'ALREADY_DECIDED');
    }

    /**
     * @param  array<string, mixed>  $salon
     * @return array{0: ServiceOrder, 1: OrderItem}
     */
    private function visit(array $salon, int $priceKobo): array
    {
        $order = $this->openVisit($salon['business'], $salon['cashier'], [['catalogue_item_id' => $this->service($salon['business'], 'Knotless braids', $priceKobo)->id]]);
        $item = $this->firstItem($order);
        $this->record($salon['ada'], $item);

        return [$order, $item];
    }
}
