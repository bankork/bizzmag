<?php

namespace Tests\Feature\Api\V1\Billing;

use App\Domain\Audit\AuditEvent;
use App\Domain\Billing\Calculators\DiscountKind;
use App\Domain\Billing\Models\ApprovalRequest;
use App\Domain\Billing\Models\FinalisationException;
use App\Domain\Billing\Models\Invoice;
use App\Domain\Billing\Models\InvoiceLine;
use App\Domain\Billing\Models\InvoiceRevision;
use App\Domain\Orders\Actions\OverridePrice;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Orders\Models\OrderStatus;
use App\Domain\Orders\Models\ServiceOrder;
use App\Domain\Performance\Models\LedgerEntry;
use App\Domain\Shared\Tenancy\CurrentBusiness;
use Tests\Feature\Api\V1\ApiTestCase;
use Tests\Support\BuildsBills;

/**
 * Finalising a bill (FR-INV-005, FR-INV-014, SRS §6.1, §14.4, §14.5,
 * §14.18, §14.19) and the staff credit written with it (DR-007, §7.6.4).
 */
class FinalisationTest extends ApiTestCase
{
    use BuildsBills;

    public function test_an_unrecorded_service_stops_the_cashier_and_a_supervisor_bills_it_with_an_exception(): void
    {
        $salon = $this->salonWithStaff();
        $order = $this->openVisit($salon['business'], $salon['cashier'], [
            ['catalogue_item_id' => $this->service($salon['business'], 'Knotless braids', 2_000_000)->id],
            ['catalogue_item_id' => $this->service($salon['business'], 'Pedicure', 1_000_000)->id],
            ['catalogue_item_id' => $this->service($salon['business'], 'Wash', 300_000)->id],
        ]);
        [$braids, $pedicure, $wash] = $this->items($order);
        $this->record($salon['ada'], $braids);
        $this->record($salon['bisi'], $pedicure);

        $this->as($salon['cashier'])->getJson("api/v1/orders/{$order->id}/reconciliation")
            ->assertOk()->assertJsonPath('data.0.code', 'R1')->assertJsonPath('data.0.order_item_id', $wash->id)->assertJsonPath('data.0.blocking', true);

        $this->finaliseOverApi($salon['cashier'], $order)
            ->assertStatus(409)->assertJsonPath('code', 'FINALISATION_BLOCKED')->assertJsonPath('data.discrepancies.0.code', 'R1');
        $this->finaliseOverApi($salon['cashier'], $order, extra: ['with_exception' => true, 'reason' => 'Customer in a hurry'])
            ->assertForbidden();
        $this->assertSame(0, Invoice::query()->withoutGlobalScopes()->count());

        $this->finaliseOverApi($salon['supervisor'], $order, extra: ['with_exception' => true, 'reason' => 'Wash done, Chi forgot to record it'])
            ->assertCreated()
            ->assertJsonPath('data.number', 'INV-'.now()->format('Y').'-00001')
            ->assertJsonPath('data.exception.reason', 'Wash done, Chi forgot to record it')
            ->assertJsonPath('data.exception.discrepancies.0.code', 'R1')
            ->assertJsonCount(3, 'data.revisions.0.lines')
            ->assertJsonPath('data.total_kobo', 3_300_000);

        $exception = FinalisationException::query()->withoutGlobalScopes()->sole();
        $this->assertEquals([['code' => 'R1', 'order_item_id' => $wash->id, 'execution_id' => null, 'item_name' => 'Wash']], $exception->discrepancies);
        $this->assertSame(1, AuditEvent::query()->where('action', 'invoice.finalised_with_exception')->count());

        $this->as($salon['owner'])->getJson("api/v1/orders/{$order->id}/reconciliation")->assertOk()->assertJsonFragment(['code' => 'R9']);
        $this->as($salon['owner'])->getJson('api/v1/exceptions')->assertOk()->assertJsonPath('data.0.code', 'R9')->assertJsonPath('data.0.order.id', $order->id);
    }

    public function test_a_ten_percent_bill_discount_with_exclusive_vat_matches_e3_to_the_kobo(): void
    {
        $salon = $this->salonWithStaff();
        $this->taxOn($salon['business'], 'exclusive', 750);
        [$order, $braids] = $this->braidsAndPedicure($salon);
        $this->discount($salon['owner'], $order, null, DiscountKind::Percent, 1000);

        $this->as($salon['cashier'])->getJson("api/v1/orders/{$order->id}/invoice-preview")
            ->assertOk()
            ->assertJsonPath('data.can_finalise', true)
            ->assertJsonPath('data.breakdown.invoice_discount_kobo', 300_000)
            ->assertJsonPath('data.breakdown.tax_kobo', 202_500)
            ->assertJsonPath('data.breakdown.total_kobo', 2_902_500);

        $this->finaliseOverApi($salon['cashier'], $order, 2_902_500)->assertCreated()->assertJsonPath('data.total_kobo', 2_902_500);

        $line = InvoiceLine::query()->where('order_item_id', $braids->id)->sole();
        $this->assertSame([200_000, 1_800_000, 135_000], [$line->invoice_discount_share_kobo, $line->net_kobo, $line->tax_kobo]);
        $revision = InvoiceRevision::query()->withoutGlobalScopes()->sole();
        $this->assertSame(['VAT', 750, 'exclusive', 2_700_000], [$revision->tax_name, $revision->tax_rate_bp, $revision->tax_mode->value, $revision->net_kobo]);
        $this->assertSame(1_800_000, (int) LedgerEntry::query()->withoutGlobalScopes()->where('invoice_line_id', $line->id)->sum('allocated_kobo'));
    }

    public function test_inclusive_vat_matches_e4(): void
    {
        $salon = $this->salonWithStaff();
        $this->taxOn($salon['business'], 'inclusive', 750);
        $order = $this->openVisit($salon['business'], $salon['cashier'], [['catalogue_item_id' => $this->service($salon['business'], 'Frontal install', 2_150_000)->id]]);
        $this->record($salon['ada'], $this->firstItem($order));

        $this->finaliseOverApi($salon['cashier'], $order, 2_150_000)->assertCreated()
            ->assertJsonPath('data.revisions.0.tax_kobo', 150_000)
            ->assertJsonPath('data.revisions.0.net_kobo', 2_000_000)
            ->assertJsonPath('data.total_kobo', 2_150_000);

        $this->assertSame(2_000_000, (int) LedgerEntry::query()->withoutGlobalScopes()->sum('allocated_kobo'));
    }

    public function test_changing_the_tax_later_leaves_an_issued_invoice_alone(): void
    {
        $salon = $this->salonWithStaff();
        $this->taxOn($salon['business'], 'exclusive', 750);
        [$order] = $this->braidsAndPedicure($salon);
        $invoice = $this->finalise($salon['cashier'], $order);

        $this->taxOn($salon['business'], 'exclusive', 1000);

        $this->as($salon['owner'])->getJson("api/v1/invoices/{$invoice->id}")->assertOk()
            ->assertJsonPath('data.revisions.0.tax.rate_bp', 750)
            ->assertJsonPath('data.total_kobo', 3_225_000);
    }

    public function test_a_stale_total_is_refused_with_the_current_breakdown(): void
    {
        $salon = $this->salonWithStaff();
        [$order] = $this->braidsAndPedicure($salon);

        $this->finaliseOverApi($salon['cashier'], $order, 2_500_000)
            ->assertStatus(409)->assertJsonPath('code', 'TOTAL_CHANGED')->assertJsonPath('data.breakdown.total_kobo', 3_000_000);
        $this->assertSame(OrderStatus::Open, ServiceOrder::query()->withoutGlobalScopes()->findOrFail($order->id)->status);
    }

    public function test_a_retry_with_the_same_key_gives_the_same_invoice_and_a_different_body_is_refused(): void
    {
        $salon = $this->salonWithStaff();
        [$order] = $this->braidsAndPedicure($salon);
        $key = $this->idempotencyKey();

        $first = $this->finaliseOverApi($salon['cashier'], $order, 3_000_000, key: $key)->assertCreated();
        $this->finaliseOverApi($salon['cashier'], $order, 3_000_000, key: $key)
            ->assertCreated()->assertHeader('Idempotent-Replayed', 'true')->assertJsonPath('data.id', $first->json('data.id'));
        $this->finaliseOverApi($salon['cashier'], $order, 2_999_999, key: $key)->assertStatus(422)->assertJsonPath('code', 'IDEMPOTENCY_MISMATCH');
        $this->finaliseOverApi($salon['cashier'], $order, 3_000_000)->assertStatus(409)->assertJsonPath('code', 'ORDER_NOT_OPEN');

        $this->assertSame(1, Invoice::query()->withoutGlobalScopes()->count());
    }

    public function test_finalising_locks_the_visit_and_starts_the_late_window(): void
    {
        $salon = $this->salonWithStaff();
        [$order, $braids] = $this->braidsAndPedicure($salon);
        $this->finalise($salon['cashier'], $order);

        $order = ServiceOrder::query()->withoutGlobalScopes()->findOrFail($order->id);
        $this->assertSame(OrderStatus::Finalised, $order->status);
        $this->assertSame(48 * 3600, (int) $order->finalised_at?->diffInSeconds($order->late_window_ends_at));
        $this->assertNotNull($order->getAttribute('finalised_business_day'));

        $item = $this->service($salon['business'], 'Wash', 300_000);
        $this->as($salon['cashier'])->postJson("api/v1/orders/{$order->id}/items", ['catalogue_item_id' => $item->id])->assertStatus(409)->assertJsonPath('code', 'ORDER_NOT_OPEN');
        $this->as($salon['cashier'])->postJson("api/v1/orders/{$order->id}/discounts", ['order_item_id' => $braids->id, 'kind' => 'percent', 'value' => 500, 'reason' => 'Late ask'])
            ->assertStatus(409)->assertJsonPath('code', 'ORDER_NOT_OPEN');
        $this->as($salon['supervisor'])->postJson("api/v1/order-items/{$braids->id}/price-override", ['price_kobo' => 1_500_000, 'reason' => 'Late ask'])
            ->assertStatus(409);
    }

    public function test_invoice_numbers_follow_each_other_and_lines_keep_the_price_of_the_visit(): void
    {
        $salon = $this->salonWithStaff();
        $braid = $this->service($salon['business'], 'Knotless braids', 2_000_000);
        $first = $this->openVisit($salon['business'], $salon['cashier'], [['catalogue_item_id' => $braid->id]]);
        $this->record($salon['ada'], $this->firstItem($first));

        $this->changePrice($braid, 2_500_000);
        $second = $this->openVisit($salon['business'], $salon['cashier'], [['catalogue_item_id' => $braid->id]]);
        $this->record($salon['ada'], $this->firstItem($second));

        $this->assertSame('INV-'.now()->format('Y').'-00001', $this->finalise($salon['cashier'], $first)->number);
        $this->assertSame('INV-'.now()->format('Y').'-00002', $this->finalise($salon['cashier'], $second)->number);
        $this->assertSame([2_000_000, 2_500_000], InvoiceLine::query()->orderBy('id')->pluck('unit_price_kobo')->map(fn ($price) => (int) $price)->all());
    }

    public function test_a_changed_price_is_billed_with_the_original_kept_and_shows_as_r8(): void
    {
        $salon = $this->salonWithStaff();
        [$order, $braids] = $this->braidsAndPedicure($salon);
        app(CurrentBusiness::class)->within($salon['business']->id, fn () => app(OverridePrice::class)($salon['supervisor'], $braids, 1_800_000, 'Short hair, less work'));

        $this->as($salon['cashier'])->getJson("api/v1/orders/{$order->id}/reconciliation")->assertOk()
            ->assertJsonFragment(['code' => 'R8', 'order_item_id' => $braids->id, 'blocking' => false]);
        $this->finalise($salon['cashier'], $order);

        $line = InvoiceLine::query()->where('order_item_id', $braids->id)->sole();
        $this->assertSame([1_800_000, 2_000_000], [$line->unit_price_kobo, $line->original_price_kobo]);
        $this->as($salon['owner'])->getJson('api/v1/exceptions')->assertOk()->assertJsonFragment(['code' => 'R8', 'new_price_kobo' => 1_800_000]);
    }

    public function test_an_extra_service_waiting_for_approval_blocks_and_is_left_off_by_an_exception(): void
    {
        $salon = $this->salonWithStaff();
        [$order] = $this->braidsAndPedicure($salon);
        $this->as($salon['ada'])->postJson("api/v1/orders/{$order->id}/additional-requests", ['catalogue_item_id' => $this->service($salon['business'], 'Wash', 300_000)->id])->assertCreated();

        $this->finaliseOverApi($salon['cashier'], $order)->assertStatus(409)->assertJsonPath('data.discrepancies.0.code', 'R3');
        $this->finaliseOverApi($salon['supervisor'], $order, 3_000_000, ['with_exception' => true, 'reason' => 'Customer declined the wash'])
            ->assertCreated()->assertJsonCount(2, 'data.revisions.0.lines');
    }

    public function test_a_visit_with_nothing_billable_cannot_be_finalised(): void
    {
        $salon = $this->salonWithStaff();
        $order = $this->openVisit($salon['business'], $salon['cashier'], [['catalogue_item_id' => $this->service($salon['business'], 'Wash', 300_000)->id]]);
        $this->as($salon['cashier'])->postJson("api/v1/order-items/{$this->firstItem($order)->id}/cancel", ['reason' => 'Changed her mind'])->assertOk();

        $this->finaliseOverApi($salon['cashier'], $order, 0)->assertStatus(422)->assertJsonPath('code', 'NOTHING_TO_BILL');
    }

    public function test_three_way_credit_matches_e1_and_products_earn_none(): void
    {
        $salon = $this->salonWithStaff();
        $order = $this->openVisit($salon['business'], $salon['cashier'], [
            ['catalogue_item_id' => $this->service($salon['business'], 'Knotless braids', 2_000_000)->id],
            ['catalogue_item_id' => $this->product($salon['business'], 'Edge control', 350_000)->id],
        ]);
        $this->record($salon['ada'], $this->firstItem($order), [$salon['bisi'], $salon['chi']]);
        $this->finalise($salon['cashier'], $order);

        $rows = LedgerEntry::query()->withoutGlobalScopes()->orderBy('id')->get();
        $this->assertSame([666_666, 666_667, 666_667], $rows->pluck('allocated_kobo')->all());
        $this->assertSame([3334, 3333, 3333], $rows->pluck('share_bp')->all());
        $this->assertSame([true, false, false], $rows->pluck('is_primary')->all());
        $this->assertSame([2_000_000], $rows->pluck('participated_kobo')->unique()->values()->all());
    }

    public function test_pending_discount_requests_lapse_when_the_visit_is_billed(): void
    {
        $salon = $this->salonWithStaff();
        [$order, $braids] = $this->braidsAndPedicure($salon);
        $this->discount($salon['cashier'], $order, $braids->id, DiscountKind::Percent, 2000);

        $this->finalise($salon['cashier'], $order);

        $this->assertSame('withdrawn', ApprovalRequest::query()->withoutGlobalScopes()->sole()->status->value);
        $this->assertSame(0, (int) InvoiceRevision::query()->withoutGlobalScopes()->sole()->line_discount_kobo);
    }

    /**
     * E3's visit: braids ₦20,000 by Ada and a pedicure ₦10,000 by Bisi, both recorded.
     *
     * @param  array<string, mixed>  $salon
     * @return array{0: ServiceOrder, 1: OrderItem, 2: OrderItem}
     */
    private function braidsAndPedicure(array $salon): array
    {
        $order = $this->openVisit($salon['business'], $salon['cashier'], [
            ['catalogue_item_id' => $this->service($salon['business'], 'Knotless braids', 2_000_000)->id],
            ['catalogue_item_id' => $this->service($salon['business'], 'Pedicure', 1_000_000)->id],
        ]);
        [$braids, $pedicure] = $this->items($order);
        $this->record($salon['ada'], $braids);
        $this->record($salon['bisi'], $pedicure);

        return [$order, $braids, $pedicure];
    }

    /**
     * @return list<OrderItem>
     */
    private function items(ServiceOrder $order): array
    {
        return OrderItem::query()->withoutGlobalScopes()->where('service_order_id', $order->id)->orderBy('id')->get()->all();
    }
}
