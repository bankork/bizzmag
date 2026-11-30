<?php

namespace Tests\Concurrency;

use App\Domain\Identity\Permissions\SystemRole;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\Models\PaymentReversal;
use App\Domain\Payments\Models\Receipt;
use App\Domain\Payments\Support\Balances;
use App\Domain\Shared\Tenancy\CurrentBusiness;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\BuildsPayments;
use Tests\Support\BuildsSalon;

/**
 * Money actions on one visit from separate PHP processes, each with its
 * own database connection (SRS §7.7.2, roadmap P5: "a payment racing an
 * amendment").
 */
#[Group('concurrency')]
class PaymentConcurrencyTest extends ConcurrencyTestCase
{
    use BuildsPayments;
    use BuildsSalon;

    public function test_two_desks_taking_the_whole_balance_at_once_take_it_once(): void
    {
        $salon = $this->salonWithStaff();
        $second = $this->staffMember($salon['business'], SystemRole::Cashier, withProfile: false);
        [$order] = $this->thirtyThousandVisit($salon);
        $this->finalise($salon['cashier'], $order);

        $outputs = $this->runWorkersTogether('money.php', [
            [(string) $salon['business']->id, (string) $order->id, (string) $salon['cashier']->id, 'pay', '3000000'],
            [(string) $salon['business']->id, (string) $order->id, (string) $second->id, 'pay', '3000000'],
        ]);

        sort($outputs);
        $this->assertSame(['done:pay', 'refused:AMOUNT_EXCEEDS_BALANCE'], $outputs);
        $this->assertSame(1, Payment::query()->withoutGlobalScopes()->count());
        $this->assertSame(1, Receipt::query()->withoutGlobalScopes()->count());
        $this->assertSame(2, (int) DB::table('number_sequences')->where('sequence_key', 'receipt')->value('next_value'));
    }

    public function test_two_people_reversing_one_payment_at_once_reverse_it_once(): void
    {
        $salon = $this->salonWithStaff();
        $otherSupervisor = $this->staffMember($salon['business'], SystemRole::Supervisor);
        [$order] = $this->thirtyThousandVisit($salon);
        $payment = $this->pay($salon['cashier'], $order, 1_000_000);

        $outputs = $this->runWorkersTogether('money.php', [
            [(string) $salon['business']->id, (string) $order->id, (string) $salon['supervisor']->id, 'reverse', (string) $payment->id],
            [(string) $salon['business']->id, (string) $order->id, (string) $otherSupervisor->id, 'reverse', (string) $payment->id],
        ]);

        sort($outputs);
        $this->assertSame(['done:reverse', 'refused:INVALID_TRANSITION'], $outputs);
        $this->assertSame(1, PaymentReversal::query()->withoutGlobalScopes()->count());
    }

    public function test_a_payment_racing_a_correction_never_leaves_more_paid_than_the_bill(): void
    {
        $salon = $this->salonWithStaff();
        [$order, , $pedicure] = $this->thirtyThousandVisit($salon);
        $this->finalise($salon['cashier'], $order);
        $this->pay($salon['cashier'], $order, 2_000_000);

        $outputs = $this->runWorkersTogether('money.php', [
            [(string) $salon['business']->id, (string) $order->id, (string) $salon['cashier']->id, 'pay', '1000000'],
            [(string) $salon['business']->id, (string) $order->id, (string) $salon['owner']->id, 'amend', (string) $pedicure->id, '2000000'],
        ]);

        sort($outputs);
        $this->assertContains($outputs, [
            ['done:amend', 'refused:AMOUNT_EXCEEDS_BALANCE'],
            ['done:pay', 'refused:REFUND_REQUIRED'],
        ]);

        $balance = app(CurrentBusiness::class)->within($salon['business']->id, fn () => app(Balances::class)->of($order->refresh()));
        $this->assertLessThanOrEqual($balance->totalKobo, $balance->netPaidKobo);
        $this->assertSame(2_000_000 + ($outputs[0] === 'done:pay' ? 1_000_000 : 0), $balance->netPaidKobo);
    }
}
