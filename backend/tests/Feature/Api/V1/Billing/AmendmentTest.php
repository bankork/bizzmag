<?php

namespace Tests\Feature\Api\V1\Billing;

use App\Domain\Audit\AuditEvent;
use App\Domain\Billing\Models\Invoice;
use App\Domain\Billing\Models\InvoiceRevision;
use App\Domain\Execution\Models\Execution;
use App\Domain\Execution\Models\ExecutionStatus;
use App\Domain\Orders\Actions\RequestAdditional;
use App\Domain\Orders\Models\ItemStatus;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Orders\Models\OrderStatus;
use App\Domain\Orders\Models\ServiceOrder;
use App\Domain\Payments\Models\Refund;
use App\Domain\Performance\Models\LedgerEntry;
use App\Domain\Shared\Tenancy\CurrentBusiness;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Api\V1\ApiTestCase;
use Tests\Support\BuildsPayments;

/**
 * Correcting a final bill with a new revision, and voiding one
 * (FR-INV-007, FR-INV-013, FR-INV-015, FR-ADD-011, SRS §6.1, §6.5, §14.20).
 */
class AmendmentTest extends ApiTestCase
{
    use BuildsPayments;

    public function test_removing_a_paid_service_needs_a_refund_and_keeps_revision_one(): void
    {
        $salon = $this->salonWithStaff();
        [$order, , $pedicure] = $this->thirtyThousandVisit($salon);
        $invoice = $this->finalise($salon['cashier'], $order);
        $this->pay($salon['cashier'], $order, 3_000_000);
        $change = ['reason' => 'Pedicure was not done after all', 'remove' => [$pedicure->id]];

        $this->as($salon['supervisor'])->postJson("api/v1/orders/{$order->id}/amendments/preview", $change)
            ->assertOk()
            ->assertJsonPath('data.current.total_kobo', 3_000_000)
            ->assertJsonPath('data.proposed.revision_no', 2)
            ->assertJsonPath('data.proposed.total_kobo', 2_000_000)
            ->assertJsonPath('data.refund_required_kobo', 1_000_000);
        $this->assertSame(ItemStatus::Requested, $pedicure->refresh()->status, 'The preview saves nothing.');

        $this->amend($salon['supervisor'], $order, $change, 2_000_000)
            ->assertStatus(409)->assertJsonPath('code', 'REFUND_REQUIRED')->assertJsonPath('data.refund_kobo', 1_000_000);

        $this->amend($salon['supervisor'], $order, $change + ['refund' => ['amount_kobo' => 1_000_000, 'method' => 'cash']], 2_000_000)
            ->assertCreated()
            ->assertJsonPath('data.current_revision_no', 2)
            ->assertJsonPath('data.total_kobo', 2_000_000)
            ->assertJsonPath('data.number_printed', $invoice->number.'-R2')
            ->assertJsonPath('data.paid_kobo', 2_000_000)
            ->assertJsonPath('data.balance_kobo', 0);

        $revisions = InvoiceRevision::query()->withoutGlobalScopes()->orderBy('revision_no')->get();
        $this->assertSame([3_000_000, 2_000_000], $revisions->pluck('total_kobo')->all());
        $this->assertNull($revisions[0]->refund_id);
        $this->assertSame(Refund::query()->withoutGlobalScopes()->sole()->id, $revisions[1]->refund_id);
        $this->assertSame(['remove' => [$pedicure->id]], array_intersect_key($revisions[1]->change_set, ['remove' => true]));
        $this->assertSame(ExecutionStatus::Cancelled, Execution::query()->withoutGlobalScopes()->where('order_item_id', $pedicure->id)->sole()->status);

        $current = LedgerEntry::query()->withoutGlobalScopes()->current()->get();
        $this->assertSame([$revisions[1]->id], $current->pluck('invoice_revision_id')->unique()->values()->all());
        $this->assertSame(2_000_000, (int) $current->sum('allocated_kobo'));
        $this->assertSame(2, LedgerEntry::query()->withoutGlobalScopes()->whereNotNull('superseded_at')->count());
        $this->assertSame(1, AuditEvent::query()->where('action', 'invoice.amended')->count());
    }

    public function test_a_cashier_cannot_correct_a_bill_and_a_supervisor_cannot_cancel_her_own_work(): void
    {
        $salon = $this->salonWithStaff();
        $order = $this->openVisit($salon['business'], $salon['cashier'], [['catalogue_item_id' => $this->service($salon['business'], 'Wash', 300_000)->id], ['catalogue_item_id' => $this->service($salon['business'], 'Trim', 200_000)->id]]);
        [$wash, $trim] = $this->itemsOf($order);
        $this->record($salon['ada'], $wash);
        $this->record($salon['supervisor'], $trim);
        $this->finalise($salon['cashier'], $order);

        $this->as($salon['cashier'])->postJson("api/v1/orders/{$order->id}/amendments/preview", ['reason' => 'Mistake', 'remove' => [$trim->id]])->assertForbidden();
        $this->amend($salon['supervisor'], $order, ['reason' => 'Mistake', 'remove' => [$trim->id]], 300_000)
            ->assertForbidden()->assertJsonPath('code', 'SEGREGATION_OF_DUTIES');
    }

    public function test_an_extra_service_asked_for_after_the_bill_is_approved_in_a_correction(): void
    {
        $salon = $this->salonWithStaff();
        [$order] = $this->thirtyThousandVisit($salon);
        $this->finalise($salon['cashier'], $order);
        $scrub = $this->service($salon['business'], 'Foot scrub', 500_000);
        $extra = app(CurrentBusiness::class)->within($salon['business']->id, fn () => app(RequestAdditional::class)($salon['bisi'], $order->refresh(), $scrub->id));

        $this->as($salon['supervisor'])->postJson("api/v1/order-items/{$extra->id}/approve")
            ->assertStatus(409)->assertJsonPath('code', 'AMENDMENT_REQUIRED');

        $this->amend($salon['supervisor'], $order, ['reason' => 'Scrub done during the pedicure', 'approve' => [$extra->id]], 3_500_000)
            ->assertCreated()->assertJsonPath('data.total_kobo', 3_500_000)->assertJsonCount(3, 'data.revisions.1.lines');

        $this->assertSame(ItemStatus::Approved, OrderItem::query()->withoutGlobalScopes()->findOrFail($extra->id)->status);
        $this->as($salon['owner'])->getJson("api/v1/orders/{$order->id}/reconciliation")->assertOk()->assertJsonMissing(['code' => 'R7']);
    }

    public function test_adding_an_item_and_a_discount_within_the_cap(): void
    {
        $salon = $this->salonWithStaff();
        [$order, $braids] = $this->thirtyThousandVisit($salon);
        $this->finalise($salon['cashier'], $order);
        $gel = $this->product($salon['business'], 'Edge control', 400_000);

        $this->amend($salon['supervisor'], $order, [
            'reason' => 'Edge control was sold at the desk',
            'add' => [['catalogue_item_id' => $gel->id, 'quantity' => 2]],
            'discounts' => [['order_item_id' => $braids->id, 'kind' => 'percent', 'value' => 1000]],
        ], 3_600_000)->assertCreated()->assertJsonPath('data.total_kobo', 3_600_000);

        $this->amend($salon['supervisor'], $order, ['reason' => 'More off', 'discounts' => [['order_item_id' => null, 'kind' => 'percent', 'value' => 4000]]], 2_160_000)
            ->assertForbidden()->assertJsonPath('code', 'APPROVER_CAP_EXCEEDED');

        $this->amend($salon['supervisor'], $order, ['reason' => 'Discount was a mistake', 'discounts' => [['order_item_id' => $braids->id, 'kind' => 'none', 'value' => null]]], 3_800_000)
            ->assertCreated()->assertJsonPath('data.current_revision_no', 3);
    }

    public function test_a_stale_total_and_an_empty_change_are_refused(): void
    {
        $salon = $this->salonWithStaff();
        [$order, $braids] = $this->thirtyThousandVisit($salon);
        $this->finalise($salon['cashier'], $order);

        $this->amend($salon['supervisor'], $order, ['reason' => 'Price agreed', 'prices' => [['order_item_id' => $braids->id, 'price_kobo' => 1_800_000]]], 3_000_000)
            ->assertStatus(409)->assertJsonPath('code', 'TOTAL_CHANGED');
        $this->amend($salon['supervisor'], $order, ['reason' => 'Nothing'], 3_000_000)->assertStatus(409)->assertJsonPath('code', 'INVALID_TRANSITION');
        $this->assertSame(1, InvoiceRevision::query()->withoutGlobalScopes()->count());
    }

    public function test_an_open_visit_is_changed_directly_not_corrected(): void
    {
        $salon = $this->salonWithStaff();
        [$order, $braids] = $this->thirtyThousandVisit($salon);

        $this->amend($salon['supervisor'], $order, ['reason' => 'x x x', 'remove' => [$braids->id]], 1_000_000)
            ->assertStatus(409)->assertJsonPath('code', 'INVALID_TRANSITION');
    }

    public function test_every_revision_prints_with_its_own_number(): void
    {
        $salon = $this->salonWithStaff();
        [$order, $braids] = $this->thirtyThousandVisit($salon);
        $invoice = $this->finalise($salon['cashier'], $order);
        $this->amend($salon['supervisor'], $order, ['reason' => 'Price agreed', 'prices' => [['order_item_id' => $braids->id, 'price_kobo' => 1_800_000]]], 2_800_000)->assertCreated();

        $this->as($salon['cashier'])->get("api/v1/invoices/{$invoice->id}/pdf?revision=1")->assertOk()
            ->assertHeader('Content-Disposition', 'inline; filename="'.$invoice->number.'.pdf"');
        $this->as($salon['cashier'])->get("api/v1/invoices/{$invoice->id}/pdf")->assertOk()
            ->assertHeader('Content-Disposition', 'inline; filename="'.$invoice->number.'-R2.pdf"');
    }

    public function test_a_bill_with_money_paid_cannot_be_voided(): void
    {
        $salon = $this->salonWithStaff();
        [$order] = $this->thirtyThousandVisit($salon);
        $invoice = $this->finalise($salon['cashier'], $order);
        $this->pay($salon['cashier'], $order, 100_000);

        $this->void($salon['supervisor'], $invoice)->assertForbidden();
        $this->void($salon['owner'], $invoice)->assertStatus(409)->assertJsonPath('code', 'ORDER_HAS_PAYMENTS');
    }

    public function test_a_void_reopens_the_visit_and_billing_again_gives_a_new_number(): void
    {
        $salon = $this->salonWithStaff();
        [$order, , $pedicure] = $this->thirtyThousandVisit($salon);
        $invoice = $this->finalise($salon['cashier'], $order);

        $this->void($salon['owner'], $invoice)->assertOk()->assertJsonPath('data.status', 'voided')
            ->assertJsonPath('data.void.reason', 'Billed to the wrong customer')->assertJsonPath('data.balance_kobo', 0);

        $this->assertSame(OrderStatus::Open, $order->refresh()->status);
        $this->assertSame(0, LedgerEntry::query()->withoutGlobalScopes()->current()->count());
        $this->assertFalse((bool) AuditEvent::query()->where('action', 'invoice.voided')->sole()->getAttribute('sod_exempt'), 'The cashier billed it, so voiding it is no exemption for the owner.');

        $this->as($salon['supervisor'])->postJson("api/v1/order-items/{$pedicure->id}/cancel", ['reason' => 'Not done'])->assertOk();
        $second = $this->finalise($salon['cashier'], $order->refresh());

        $this->assertNotSame($invoice->number, $second->number);
        $this->assertSame(2, Invoice::query()->withoutGlobalScopes()->where('service_order_id', $order->id)->count());
        $this->as($salon['cashier'])->getJson("api/v1/orders/{$order->id}")->assertOk()->assertJsonPath('data.invoice.number', $second->number);
        $this->void($salon['owner'], $invoice)->assertStatus(409);
    }

    public function test_the_database_refuses_a_second_live_invoice_for_a_visit(): void
    {
        $salon = $this->salonWithStaff();
        [$order] = $this->thirtyThousandVisit($salon);
        $invoice = $this->finalise($salon['cashier'], $order);

        $this->expectException(UniqueConstraintViolationException::class);
        app(CurrentBusiness::class)->within($salon['business']->id, fn () => Invoice::query()->create([
            'service_order_id' => $order->id, 'number' => 'INV-X', 'current_revision_no' => 1, 'status' => 'finalised',
        ]));
        unset($invoice);
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function amend(User $actor, ServiceOrder $order, array $body, int $displayedTotal): TestResponse
    {
        return $this->as($actor)->withHeader('Idempotency-Key', $this->idempotencyKey())
            ->postJson("api/v1/orders/{$order->id}/amendments", $body + ['displayed_total_kobo' => $displayedTotal]);
    }

    private function void(User $actor, Invoice $invoice): TestResponse
    {
        return $this->as($actor)->withHeader('Idempotency-Key', $this->idempotencyKey())
            ->postJson("api/v1/invoices/{$invoice->id}/void", ['reason' => 'Billed to the wrong customer']);
    }

    /**
     * @return list<OrderItem>
     */
    private function itemsOf(ServiceOrder $order): array
    {
        return OrderItem::query()->withoutGlobalScopes()->where('service_order_id', $order->id)->orderBy('id')->get()->all();
    }
}
