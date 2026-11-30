<?php

namespace Tests\Feature\Api\V1\Payments;

use App\Domain\Audit\AuditEvent;
use App\Domain\Documents\Actions\RenderReceiptPdf;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\Models\PaymentMethod;
use App\Domain\Payments\Models\PaymentReversal;
use App\Domain\Payments\Models\Refund;
use App\Domain\Payments\Models\ReversalKind;
use App\Domain\Payments\Models\TransferVerification;
use App\Domain\Shared\Tenancy\CurrentBusiness;
use Tests\Feature\Api\V1\ApiTestCase;
use Tests\Support\BuildsPayments;

/**
 * Reversals, refunds and transfer checks (FR-REF-001 to 009, FR-PAY-013,
 * SRS §6.6, §14.7, §14.17).
 */
class RefundAndReversalTest extends ApiTestCase
{
    use BuildsPayments;

    public function test_a_cashier_can_neither_reverse_nor_refund(): void
    {
        $salon = $this->salonWithStaff();
        [$order] = $this->thirtyThousandVisit($salon);
        $payment = $this->pay($salon['cashier'], $order, 1_000_000);

        $this->as($salon['cashier'])->withHeader('Idempotency-Key', $this->idempotencyKey())
            ->postJson("api/v1/payments/{$payment->id}/reverse", ['reason' => 'Entered twice'])->assertForbidden();
        $this->as($salon['cashier'])->withHeader('Idempotency-Key', $this->idempotencyKey())
            ->postJson("api/v1/orders/{$order->id}/refunds", ['amount_kobo' => 500_000, 'method' => 'cash', 'reason' => 'Unhappy'])->assertForbidden();

        $this->assertSame(0, PaymentReversal::query()->withoutGlobalScopes()->count() + Refund::query()->withoutGlobalScopes()->count());
    }

    public function test_a_supervisor_reverses_a_cash_payment_once_and_the_receipt_shows_it(): void
    {
        $salon = $this->salonWithStaff();
        [$order] = $this->thirtyThousandVisit($salon);
        $this->finalise($salon['cashier'], $order);
        $payment = $this->pay($salon['cashier'], $order, 3_000_000);

        $this->as($salon['supervisor'])->withHeader('Idempotency-Key', $this->idempotencyKey())
            ->postJson("api/v1/payments/{$payment->id}/reverse", ['reason' => 'Entered on the wrong visit'])
            ->assertOk()
            ->assertJsonPath('data.balance_kobo', 3_000_000)
            ->assertJsonPath('data.payments.0.amount_kobo', 3_000_000)
            ->assertJsonPath('data.payments.0.reversal.reason', 'Entered on the wrong visit')
            ->assertJsonPath('data.payments.0.reversal.by', 'Tola Supervisor');

        $this->as($salon['supervisor'])->withHeader('Idempotency-Key', $this->idempotencyKey())
            ->postJson("api/v1/payments/{$payment->id}/reverse", ['reason' => 'Again'])
            ->assertStatus(409)->assertJsonPath('code', 'INVALID_TRANSITION');

        $receipt = app(CurrentBusiness::class)->within($salon['business']->id, fn () => app(RenderReceiptPdf::class)->data($payment->receipt));
        $this->assertTrue($receipt['receipt']['reversed']);
        $this->assertSame(1, PaymentReversal::query()->withoutGlobalScopes()->count());
        $this->assertSame(ReversalKind::Manual, PaymentReversal::query()->withoutGlobalScopes()->sole()->kind);
        $this->assertSame(1, Payment::query()->withoutGlobalScopes()->count(), 'The original payment stays.');
    }

    public function test_nobody_reverses_a_payment_they_took_except_the_owner_who_is_flagged(): void
    {
        $salon = $this->salonWithStaff();
        [$order] = $this->thirtyThousandVisit($salon);
        $own = $this->pay($salon['supervisor'], $order, 1_000_000);
        $owners = $this->pay($salon['owner'], $order, 1_000_000);

        $this->as($salon['supervisor'])->withHeader('Idempotency-Key', $this->idempotencyKey())
            ->postJson("api/v1/payments/{$own->id}/reverse", ['reason' => 'Mistake'])->assertForbidden()->assertJsonPath('code', 'SEGREGATION_OF_DUTIES');

        $this->as($salon['owner'])->withHeader('Idempotency-Key', $this->idempotencyKey())
            ->postJson("api/v1/payments/{$owners->id}/reverse", ['reason' => 'Mistake'])->assertOk();
        $this->assertTrue((bool) AuditEvent::query()->where('action', 'payment.reversed')->sole()->getAttribute('sod_exempt'));
    }

    public function test_a_part_refund_leaves_a_balance_and_more_than_paid_is_refused(): void
    {
        $salon = $this->salonWithStaff();
        [$order] = $this->thirtyThousandVisit($salon);
        $this->finalise($salon['cashier'], $order);
        $this->pay($salon['cashier'], $order, 3_000_000);

        $refund = fn (int $amount) => $this->as($salon['supervisor'])->withHeader('Idempotency-Key', $this->idempotencyKey())
            ->postJson("api/v1/orders/{$order->id}/refunds", ['amount_kobo' => $amount, 'method' => 'transfer', 'reason' => 'Pedicure was rushed']);

        $refund(500_000)->assertCreated()
            ->assertJsonPath('data.paid_kobo', 2_500_000)
            ->assertJsonPath('data.balance_kobo', 500_000)
            ->assertJsonPath('data.refunds.0.method', 'transfer')
            ->assertJsonPath('data.refunds.0.reason', 'Pedicure was rushed');
        $refund(2_500_001)->assertStatus(422)->assertJsonPath('code', 'REFUND_EXCEEDS_NET_PAID')->assertJsonPath('data.net_paid_kobo', 2_500_000);

        $this->assertSame(2_500_000, $this->netPaid($order));
    }

    public function test_a_refund_by_someone_who_took_a_payment_on_the_visit_is_refused(): void
    {
        $salon = $this->salonWithStaff();
        [$order] = $this->thirtyThousandVisit($salon);
        $this->pay($salon['supervisor'], $order, 1_000_000);

        $this->as($salon['supervisor'])->withHeader('Idempotency-Key', $this->idempotencyKey())
            ->postJson("api/v1/orders/{$order->id}/refunds", ['amount_kobo' => 1_000_000, 'method' => 'cash', 'reason' => 'Keeping it'])
            ->assertForbidden()->assertJsonPath('code', 'SEGREGATION_OF_DUTIES');
    }

    public function test_a_payment_cannot_be_reversed_once_its_money_was_refunded(): void
    {
        $salon = $this->salonWithStaff();
        [$order] = $this->thirtyThousandVisit($salon);
        $payment = $this->pay($salon['cashier'], $order, 1_000_000);
        $this->refund($salon['supervisor'], $order, 1_000_000);

        $this->as($salon['supervisor'])->withHeader('Idempotency-Key', $this->idempotencyKey())
            ->postJson("api/v1/payments/{$payment->id}/reverse", ['reason' => 'Mistake'])->assertStatus(409)->assertJsonPath('code', 'INVALID_TRANSITION');
        $this->assertSame(0, $this->netPaid($order));
    }

    public function test_the_owner_rejects_a_transfer_and_the_balance_comes_back(): void
    {
        $salon = $this->salonWithStaff();
        [$order] = $this->thirtyThousandVisit($salon);
        $this->finalise($salon['cashier'], $order);
        $payment = $this->pay($salon['cashier'], $order, 3_000_000, PaymentMethod::Transfer, 'Funke A.');

        $this->as($salon['supervisor'])->withHeader('Idempotency-Key', $this->idempotencyKey())
            ->postJson("api/v1/payments/{$payment->id}/reject-transfer", ['reason' => 'Not in the account'])->assertForbidden();

        $this->as($salon['owner'])->withHeader('Idempotency-Key', $this->idempotencyKey())
            ->postJson("api/v1/payments/{$payment->id}/reject-transfer", ['reason' => 'Not in the GTBank account after 2 days'])
            ->assertOk()->assertJsonPath('data.transfer_status', 'rejected')->assertJsonPath('data.reversal.kind', 'transfer_rejected')
            ->assertJsonPath('data.reversal.reason', 'Transfer not received');

        $this->assertSame(0, $this->netPaid($order));
        $this->as($salon['owner'])->getJson('api/v1/transfers')->assertOk()->assertJsonCount(0, 'data');
        $this->as($salon['owner'])->getJson('api/v1/transfers?filter[status]=rejected')->assertOk()->assertJsonCount(1, 'data');
        $this->as($salon['owner'])->withHeader('Idempotency-Key', $this->idempotencyKey())
            ->postJson("api/v1/payments/{$payment->id}/verify")->assertStatus(409);
    }

    public function test_a_confirmed_transfer_can_still_be_rejected_until_a_refund_follows(): void
    {
        $salon = $this->salonWithStaff();
        [$order] = $this->thirtyThousandVisit($salon);
        $first = $this->pay($salon['cashier'], $order, 1_000_000, PaymentMethod::Transfer);
        $second = $this->pay($salon['cashier'], $order, 1_000_000, PaymentMethod::Transfer);
        $verify = fn (Payment $payment) => $this->as($salon['owner'])->withHeader('Idempotency-Key', $this->idempotencyKey())->postJson("api/v1/payments/{$payment->id}/verify");
        $reject = fn (Payment $payment) => $this->as($salon['owner'])->withHeader('Idempotency-Key', $this->idempotencyKey())
            ->postJson("api/v1/payments/{$payment->id}/reject-transfer", ['reason' => 'The bank reversed it']);

        $verify($first)->assertOk()->assertJsonPath('data.transfer_status', 'verified');
        $verify($first)->assertStatus(409);
        $reject($first)->assertOk();

        $verify($second)->assertOk();
        $this->travel(1)->minutes();
        $this->refund($salon['supervisor'], $order, 500_000);
        $reject($second)->assertStatus(409);

        $this->assertSame(3, TransferVerification::query()->withoutGlobalScopes()->count());
        $this->assertSame(500_000, $this->netPaid($order));
    }

    public function test_cash_and_pos_are_not_transfers(): void
    {
        $salon = $this->salonWithStaff();
        [$order] = $this->thirtyThousandVisit($salon);
        $payment = $this->pay($salon['cashier'], $order, 1_000_000, PaymentMethod::Pos);

        $this->as($salon['owner'])->withHeader('Idempotency-Key', $this->idempotencyKey())
            ->postJson("api/v1/payments/{$payment->id}/verify")->assertStatus(409)->assertJsonPath('code', 'INVALID_TRANSITION');
    }
}
