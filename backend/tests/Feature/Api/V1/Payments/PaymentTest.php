<?php

namespace Tests\Feature\Api\V1\Payments;

use App\Domain\Audit\AuditEvent;
use App\Domain\Orders\Actions\RequestAdditional;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\Models\Receipt;
use App\Domain\Shared\Tenancy\CurrentBusiness;
use Tests\Feature\Api\V1\ApiTestCase;
use Tests\Support\BuildsPayments;

/**
 * Recording payments and their receipts (FR-PAY-001 to 012, FR-RCT-001 to
 * 003, SRS §6.6, §14.6, §14.16, §14.25).
 */
class PaymentTest extends ApiTestCase
{
    use BuildsPayments;

    public function test_part_payments_add_up_to_paid_and_a_further_naira_is_refused(): void
    {
        $salon = $this->salonWithStaff();
        [$order] = $this->thirtyThousandVisit($salon);
        $this->finalise($salon['cashier'], $order);

        $this->payOverApi($salon['cashier'], $order, 1_000_000)
            ->assertCreated()
            ->assertJsonPath('data.total_kobo', 3_000_000)
            ->assertJsonPath('data.paid_kobo', 1_000_000)
            ->assertJsonPath('data.balance_kobo', 2_000_000)
            ->assertJsonPath('data.payment_status', 'partially_paid')
            ->assertJsonPath('data.recorded.receipt.number', 'RCT-'.now()->format('Y').'-00001')
            ->assertJsonPath('data.recorded.receipt.part_payment', false);

        $this->payOverApi($salon['cashier'], $order, 2_000_000, 'pos', ['external_reference' => 'POS 004417'])
            ->assertCreated()->assertJsonPath('data.balance_kobo', 0)->assertJsonPath('data.payment_status', 'paid');

        $this->payOverApi($salon['cashier'], $order, 100)
            ->assertStatus(422)->assertJsonPath('code', 'AMOUNT_EXCEEDS_BALANCE')->assertJsonPath('data.balance_kobo', 0);

        $receipts = Receipt::query()->withoutGlobalScopes()->orderBy('id')->get();
        $this->assertSame([2_000_000, 0], $receipts->pluck('balance_kobo')->all());
        $this->assertSame(2, AuditEvent::query()->where('action', 'payment.recorded')->count());
    }

    public function test_the_same_payment_sent_twice_with_one_key_makes_one_payment_and_one_receipt(): void
    {
        $salon = $this->salonWithStaff();
        [$order] = $this->thirtyThousandVisit($salon);
        $this->finalise($salon['cashier'], $order);
        $key = $this->idempotencyKey();

        $this->payOverApi($salon['cashier'], $order, 1_000_000, key: $key)->assertCreated()->assertHeader('Idempotent-Replayed', 'false');
        $this->payOverApi($salon['cashier'], $order, 1_000_000, key: $key)->assertCreated()->assertHeader('Idempotent-Replayed', 'true')
            ->assertJsonPath('data.paid_kobo', 1_000_000);
        $this->payOverApi($salon['cashier'], $order, 2_000_000, key: $key)->assertStatus(422)->assertJsonPath('code', 'IDEMPOTENCY_MISMATCH');

        $this->assertSame(1, Payment::query()->withoutGlobalScopes()->count());
        $this->assertSame(1, Receipt::query()->withoutGlobalScopes()->count());
    }

    public function test_a_payment_needs_an_idempotency_key(): void
    {
        $salon = $this->salonWithStaff();
        [$order] = $this->thirtyThousandVisit($salon);

        $this->as($salon['cashier'])->postJson("api/v1/orders/{$order->id}/payments", ['method' => 'cash', 'amount_kobo' => 100_000])
            ->assertStatus(422)->assertJsonPath('code', 'IDEMPOTENCY_KEY_REQUIRED');
        $this->assertSame(0, Payment::query()->withoutGlobalScopes()->count());
    }

    public function test_a_part_payment_before_the_bill_counts_at_finalisation_with_no_action(): void
    {
        $salon = $this->salonWithStaff();
        [$order, $braids] = $this->thirtyThousandVisit($salon);

        $this->payOverApi($salon['cashier'], $order, 1_000_000)
            ->assertCreated()->assertJsonPath('data.balance_kobo', 2_000_000)->assertJsonPath('data.recorded.receipt.part_payment', true);
        $this->payOverApi($salon['cashier'], $order, 2_500_000)
            ->assertStatus(422)->assertJsonPath('code', 'AMOUNT_EXCEEDS_BALANCE')->assertJsonPath('data.balance_kobo', 2_000_000);

        // A ₦5,000 extra service is approved: the draft becomes ₦35,000.
        $scrub = $this->service($salon['business'], 'Foot scrub', 500_000);
        $extra = app(CurrentBusiness::class)->within($salon['business']->id, fn () => app(RequestAdditional::class)($salon['ada'], $order, $scrub->id));
        $this->as($salon['supervisor'])->postJson("api/v1/order-items/{$extra->id}/approve")->assertOk();
        $this->record($salon['ada'], OrderItem::query()->withoutGlobalScopes()->findOrFail($extra->id));

        $this->as($salon['cashier'])->getJson("api/v1/orders/{$order->id}/payments")
            ->assertOk()->assertJsonPath('data.total_kobo', 3_500_000)->assertJsonPath('data.balance_kobo', 2_500_000);

        $this->finaliseOverApi($salon['cashier'], $order)->assertCreated()
            ->assertJsonPath('data.total_kobo', 3_500_000)->assertJsonPath('data.paid_kobo', 1_000_000)->assertJsonPath('data.balance_kobo', 2_500_000);

        $receipt = Receipt::query()->withoutGlobalScopes()->sole();
        $this->assertTrue($receipt->part_payment);
        $this->assertNull($receipt->invoice_number);
        $this->assertSame([3_000_000, 1_000_000, 2_000_000], [$receipt->total_kobo, $receipt->net_paid_kobo, $receipt->balance_kobo]);
    }

    public function test_a_cancelled_visit_takes_no_payment(): void
    {
        $salon = $this->salonWithStaff();
        $order = $this->openVisit($salon['business'], $salon['cashier'], [['catalogue_item_id' => $this->service($salon['business'], 'Wash', 300_000)->id]]);

        $this->as($salon['supervisor'])->postJson("api/v1/orders/{$order->id}/cancel", ['reason' => 'Customer left'])->assertOk();
        $this->payOverApi($salon['cashier'], $order, 100_000)->assertStatus(409)->assertJsonPath('code', 'ORDER_NOT_OPEN');
    }

    public function test_a_transfer_starts_unverified_and_counts_towards_the_balance(): void
    {
        $salon = $this->salonWithStaff();
        [$order] = $this->thirtyThousandVisit($salon);
        $this->finalise($salon['cashier'], $order);

        $this->payOverApi($salon['cashier'], $order, 3_000_000, 'transfer', ['external_reference' => 'Funke Adeyemi, GTBank'])
            ->assertCreated()
            ->assertJsonPath('data.payment_status', 'paid')
            ->assertJsonPath('data.payments.0.transfer_status', 'unverified')
            ->assertJsonPath('data.payments.0.external_reference', 'Funke Adeyemi, GTBank');

        $this->as($salon['owner'])->getJson('api/v1/transfers')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.order.reference', $order->reference)->assertJsonPath('data.0.days_waiting', 0)
            ->assertJsonPath('meta.counts', ['unverified' => 1, 'verified' => 0, 'rejected' => 0])
            ->assertJsonPath('meta.summary.waiting_kobo', 3_000_000)
            ->assertJsonPath('meta.summary.oldest.amount_kobo', 3_000_000)
            ->assertJsonPath('meta.summary.received_week', 0);
    }

    public function test_the_bill_panel_and_visits_board_show_what_was_paid(): void
    {
        $salon = $this->salonWithStaff();
        [$order] = $this->thirtyThousandVisit($salon);
        $this->pay($salon['cashier'], $order, 1_000_000);

        $this->as($salon['cashier'])->getJson("api/v1/orders/{$order->id}/invoice-preview")
            ->assertOk()->assertJsonPath('data.paid_kobo', 1_000_000)->assertJsonPath('data.balance_kobo', 2_000_000);

        $this->finalise($salon['cashier'], $order);

        $this->as($salon['cashier'])->getJson('api/v1/orders?filter[status]=finalised')->assertOk()
            ->assertJsonPath('data.0.payment.paid_kobo', 1_000_000)
            ->assertJsonPath('data.0.payment.balance_kobo', 2_000_000)
            ->assertJsonPath('data.0.payment.status', 'partially_paid');
    }

    public function test_employees_never_see_payments(): void
    {
        $salon = $this->salonWithStaff();
        [$order] = $this->thirtyThousandVisit($salon);
        $this->pay($salon['cashier'], $order, 1_000_000);

        $this->as($salon['ada'])->getJson("api/v1/orders/{$order->id}/payments")->assertForbidden();
        $this->as($salon['ada'])->getJson("api/v1/orders/{$order->id}")->assertOk()->assertJsonMissingPath('data.payment');
    }
}
