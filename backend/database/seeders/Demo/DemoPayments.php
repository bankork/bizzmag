<?php

namespace Database\Seeders\Demo;

use App\Domain\Billing\Actions\AmendInvoice;
use App\Domain\Billing\Actions\FinaliseOrder;
use App\Domain\Billing\Actions\VoidInvoice;
use App\Domain\Billing\Models\Invoice;
use App\Domain\Billing\Support\AmendmentChangeSet;
use App\Domain\Billing\Support\DraftInvoice;
use App\Domain\Catalogue\Models\ItemType;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Orders\Models\OrderStatus;
use App\Domain\Orders\Models\ServiceOrder;
use App\Domain\Payments\Actions\DecideTransfer;
use App\Domain\Payments\Actions\IssueRefund;
use App\Domain\Payments\Actions\RecordPayment;
use App\Domain\Payments\Actions\ReversePayment;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\Models\PaymentMethod;
use App\Domain\Payments\Support\Balances;
use App\Domain\Shared\Payments\RefundIntent;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\Demo\Support\PaymentReferences;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * The money side of the demo history (P5 plan M1), through the real
 * actions: about 60% cash, 30% POS and 10% bank transfer; deposits before
 * the bill on longer braids and installs; transfers confirmed by Adunni,
 * except up to three from the last three days that are still waiting and one
 * that never arrived; one payment reversed, two part refunds, one bill
 * corrected with a refund, and one bill voided and billed again.
 *
 * Deterministic: its own seeded random source, separate from the visits.
 */
final class DemoPayments
{
    private const SEED = 20261130;

    private Randomizer $random;

    private PaymentReferences $references;

    /** @var array<string, User> */
    private array $people = [];

    /** @var array<string, bool> Scenarios already shown once. */
    private array $shown = [];

    /** @var list<int> Days of the transfers kept waiting. */
    private array $waiting = [];

    public function __construct(
        private readonly RecordPayment $record,
        private readonly ReversePayment $reverse,
        private readonly IssueRefund $refund,
        private readonly DecideTransfer $transfers,
        private readonly AmendInvoice $amend,
        private readonly VoidInvoice $void,
        private readonly FinaliseOrder $finalise,
        private readonly DraftInvoice $drafts,
        private readonly Balances $balances,
    ) {
        $this->random = new Randomizer(new Mt19937(self::SEED));
        $this->references = new PaymentReferences($this->random);
    }

    /**
     * @param  array<string, User>  $people  Demo staff by key.
     */
    public function withPeople(array $people): self
    {
        $this->people = $people;

        return $this;
    }

    /**
     * A deposit before the bill on long services (FR-PAY-001, §14.25).
     */
    public function beforeBill(ServiceOrder $order, string $desk, string $category): void
    {
        $depositRoll = $this->random->getInt(1, 100);

        if (! in_array($category, ['Braids', 'Wigs and installs'], true) || $depositRoll > 25) {
            return;
        }

        $draft = $this->drafts->for($order->refresh())->totalKobo();
        $deposit = intdiv($draft * $this->random->getInt(30, 50), 100 * 100_000) * 100_000;

        if ($deposit > 0) {
            $cashShare = $this->random->getInt(1, 100);
            $this->pay($order, $desk, $deposit, $cashShare <= 70 ? PaymentMethod::Cash : PaymentMethod::Transfer, CarbonImmutable::now());
        }
    }

    /**
     * Payment of the balance after the bill, with the scenarios of the day.
     *
     * @param  int  $daysAgo  How many days before today this visit is.
     */
    public function afterBill(ServiceOrder $order, string $desk, int $daysAgo): void
    {
        $now = CarbonImmutable::now();
        $order = $order->refresh();

        if ($daysAgo === 40 && $this->balances->netPaid($order->id) === 0 && $this->once('void')) {
            $this->voidAndBillAgain($order, $desk, $now);
        }

        if ($daysAgo === 33 && $this->once('reversal')) {
            $this->at($now->addMinutes(2));
            $wrong = $this->payBalance($order, $desk, PaymentMethod::Pos);
            $this->at($now->addMinutes(6));
            ($this->reverse)($this->people['ngozi'], $wrong, 'Entered as POS, but the customer paid cash');
            $this->at($now->addMinutes(7));
            $this->payBalance($order, $desk, PaymentMethod::Cash);

            return;
        }

        if ($daysAgo === 20 && $this->once('rejected-transfer')) {
            $this->at($now->addMinutes(3));
            $transfer = $this->payBalance($order, $desk, PaymentMethod::Transfer, confirm: false);
            $this->at($now->addHours(5));
            $this->transfers->reject($this->people['adunni'], $transfer ?? throw new \LogicException('No transfer to reject.'), 'Not in the GTBank account by the evening; customer called and paid cash the next day');
            $this->at($now->addDay()->setTime(11, 15));
            $this->payBalance($order, $desk, PaymentMethod::Cash);

            return;
        }

        $this->at($now->addMinutes($this->random->getInt(1, 6)));

        if ($this->random->getInt(1, 100) <= 2) {
            $half = intdiv($this->balances->of($order)->balanceKobo(), 2 * 100_000) * 100_000;

            if ($half > 0) {
                $this->pay($order, $desk, $half, PaymentMethod::Cash, $now);
            }

            return;
        }

        $this->payBalance($order, $desk, $this->method(), $daysAgo);

        if (in_array($daysAgo, [45, 15], true) && $this->once("refund-{$daysAgo}")) {
            $this->at($now->addMinutes(40));
            ($this->refund)($this->people['ngozi'], $order, 200_000, PaymentMethod::Cash, 'Customer unhappy with the finish; part refund agreed');
        }

        if ($daysAgo === 25 && $this->once('correction')) {
            $this->correctWithRefund($order, $now->addHours(2));
        }
    }

    /**
     * For a database that already has the P4 history but no payments: pay
     * each live bill at its billing time, confirm older transfers.
     *
     * @return int Payments recorded.
     */
    public function backfill(): int
    {
        $count = 0;

        try {
            ServiceOrder::query()->where('status', OrderStatus::Finalised)->orderBy('finalised_at')->orderBy('id')
                ->chunkById(200, function ($orders) use (&$count): void {
                    DB::transaction(function () use ($orders, &$count): void {
                        foreach ($orders as $order) {
                            /** @var ServiceOrder $order */
                            $at = CarbonImmutable::parse($order->finalised_at)->addMinutes($this->random->getInt(1, 6));
                            $this->at($at);
                            $daysAgo = (int) $at->startOfDay()->diffInDays(CarbonImmutable::now()->startOfDay(), true);

                            if ($this->payBalance($order, $this->random->getInt(1, 100) <= 20 ? 'emeka' : 'kemi', $this->method(), $daysAgo) !== null) {
                                $count++;
                            }
                        }
                    });
                });
        } finally {
            Carbon::setTestNow();
            CarbonImmutable::setTestNow();
        }

        return $count;
    }

    private function voidAndBillAgain(ServiceOrder $order, string $desk, CarbonImmutable $now): void
    {
        $invoice = Invoice::query()->live()->where('service_order_id', $order->id)->firstOrFail();
        $this->at($now->addMinutes(4));
        ($this->void)($this->people['adunni'], $invoice, 'Billed under the wrong customer; billing again');
        $this->at($now->addMinutes(9));
        ($this->finalise)($this->people[$desk], $order->refresh(), $this->drafts->for($order)->totalKobo());
    }

    private function correctWithRefund(ServiceOrder $order, CarbonImmutable $at): void
    {
        $product = OrderItem::query()->where('service_order_id', $order->id)->where('type', ItemType::Product)
            ->whereIn('status', ['requested', 'approved'])->orderBy('id')->first();
        $billable = OrderItem::query()->where('service_order_id', $order->id)->whereIn('status', ['requested', 'approved'])->count();

        if ($product === null || $billable < 2) {
            unset($this->shown['correction']);

            return;
        }

        $this->at($at);
        $changes = new AmendmentChangeSet('Product was returned unopened', removeItemIds: [$product->id]);
        $preview = $this->amend->preview($this->people['adunni'], $order, $changes);
        $refund = (int) $preview['refund_required_kobo'];

        ($this->amend)($this->people['adunni'], $order, new AmendmentChangeSet(
            'Product was returned unopened',
            removeItemIds: [$product->id],
            refund: $refund > 0 ? new RefundIntent($refund, PaymentMethod::Cash->value) : null,
        ), (int) $preview['proposed']['total_kobo']);
    }

    private function payBalance(ServiceOrder $order, string $desk, PaymentMethod $method, int $daysAgo = 99, bool $confirm = true): ?Payment
    {
        $balance = $this->balances->of($order->refresh())->balanceKobo();

        if ($balance <= 0) {
            return null;
        }

        return $this->pay($order, $desk, $balance, $method, CarbonImmutable::now(), $daysAgo, $confirm);
    }

    private function pay(ServiceOrder $order, string $desk, int $amountKobo, PaymentMethod $method, CarbonImmutable $at, int $daysAgo = 99, bool $confirm = true): Payment
    {
        $order->loadMissing('customer');
        $reference = match ($method) {
            PaymentMethod::Cash => null,
            PaymentMethod::Pos => $this->references->pos()['reference'],
            PaymentMethod::Transfer => $this->references->transfer($order->displayName())['reference'],
        };
        $payment = ($this->record)($this->people[$desk], $order, $method, $amountKobo, $reference);

        if ($confirm && $method === PaymentMethod::Transfer && ! ($daysAgo <= 3 && $this->waitOn($daysAgo))) {
            $this->at($at->addHours($this->random->getInt(2, 6)));
            $this->transfers->verify($this->people['adunni'], $payment);
            $this->at($at);
        }

        return $payment;
    }

    private function method(): PaymentMethod
    {
        $roll = $this->random->getInt(1, 100);

        return $roll <= 60 ? PaymentMethod::Cash : ($roll <= 90 ? PaymentMethod::Pos : PaymentMethod::Transfer);
    }

    /**
     * Keep up to three transfers from the last three days unverified, for
     * the Transfers page to show.
     */
    private function waitOn(int $daysAgo): bool
    {
        if (count($this->waiting) >= 3) {
            return false;
        }

        $this->waiting[] = $daysAgo;

        return true;
    }

    private function once(string $scenario): bool
    {
        if (isset($this->shown[$scenario])) {
            return false;
        }

        return $this->shown[$scenario] = true;
    }

    private function at(CarbonImmutable $time): void
    {
        $utc = $time->utc();
        Carbon::setTestNow($utc);
        CarbonImmutable::setTestNow($utc);
    }
}
