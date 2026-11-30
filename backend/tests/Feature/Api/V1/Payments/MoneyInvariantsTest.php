<?php

namespace Tests\Feature\Api\V1\Payments;

use App\Domain\Billing\Actions\AmendInvoice;
use App\Domain\Billing\Actions\VoidInvoice;
use App\Domain\Billing\Models\Invoice;
use App\Domain\Billing\Models\InvoiceLine;
use App\Domain\Billing\Models\InvoiceRevision;
use App\Domain\Billing\Support\AmendmentChangeSet;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Orders\Models\OrderStatus;
use App\Domain\Orders\Models\ServiceOrder;
use App\Domain\Payments\Actions\ReversePayment;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\Models\PaymentMethod;
use App\Domain\Payments\Models\PaymentReversal;
use App\Domain\Payments\Models\Receipt;
use App\Domain\Payments\Support\Balances;
use App\Domain\Performance\Models\LedgerEntry;
use App\Domain\Shared\Exceptions\DomainError;
use App\Domain\Shared\Exceptions\RecordNotFound;
use App\Domain\Shared\Payments\RefundIntent;
use App\Domain\Shared\Tenancy\CurrentBusiness;
use App\Models\User;
use Tests\Feature\Api\V1\ApiTestCase;
use Tests\Support\BuildsPayments;

/**
 * The money invariants (SRS §7.5, §7.6.5, I-6) on rows really saved by the
 * actions, over random visits: payments before and after the bill,
 * reversals, refunds, corrections with and without refunds, and voids.
 */
class MoneyInvariantsTest extends ApiTestCase
{
    use BuildsPayments;

    private const VISITS = 30;

    public function test_saved_money_obeys_every_invariant(): void
    {
        mt_srand(20261130);
        $salon = $this->salonWithStaff();
        $services = array_map(fn (int $i) => $this->service($salon['business'], "Service {$i}", mt_rand(2, 40) * 50_000), range(1, 4));
        $methods = PaymentMethod::cases();

        for ($visit = 0; $visit < self::VISITS; $visit++) {
            $order = $this->openVisit($salon['business'], $salon['cashier'], array_map(fn () => ['catalogue_item_id' => $services[array_rand($services)]->id], range(1, mt_rand(2, 3))));

            foreach ($this->items($order) as $item) {
                $this->record([$salon['ada'], $salon['bisi'], $salon['chi']][mt_rand(0, 2)], $item);
            }

            if (mt_rand(0, 2) === 0) {
                $this->pay($salon['cashier'], $order, max(1, intdiv($this->draftTotal($order), mt_rand(2, 4))), $methods[array_rand($methods)]);
            }

            $invoice = $this->finalise($salon['cashier'], $order->refresh());
            if (mt_rand(0, 2) > 0) {
                $this->attempt(fn () => $this->pay($salon['cashier'], $order, max(1, $this->balanceOf($order) - mt_rand(0, 1) * 100), $methods[array_rand($methods)]));
            }

            match (mt_rand(0, 4)) {
                0 => $this->attempt(fn () => app(CurrentBusiness::class)->within($salon['business']->id, fn () => app(ReversePayment::class)(
                    $salon['supervisor'], Payment::query()->where('service_order_id', $order->id)->latest('id')->first() ?? throw new RecordNotFound, 'Entered twice'))),
                1 => $this->attempt(fn () => $this->refund($salon['owner'], $order, mt_rand(1, 500_000))),
                2 => $this->attempt(fn () => $this->correct($salon['owner'], $order, mt_rand(0, 1) === 1)),
                3 => $this->attempt(fn () => app(CurrentBusiness::class)->within($salon['business']->id, fn () => app(VoidInvoice::class)($salon['owner'], $invoice, 'Wrong customer'))),
                default => null,
            };
        }

        app(CurrentBusiness::class)->within($salon['business']->id, function (): void {
            foreach (ServiceOrder::query()->get() as $order) {
                $balance = app(Balances::class)->of($order);
                $this->assertGreaterThanOrEqual(0, $balance->netPaidKobo, "Visit {$order->reference} gave back more than it took.");
                $this->assertLessThanOrEqual($balance->totalKobo, $balance->netPaidKobo, "Visit {$order->reference} has more paid than its bill (I-6).");
                $this->assertLessThanOrEqual(1, Invoice::query()->live()->where('service_order_id', $order->id)->count());

                if ($order->status === OrderStatus::Finalised) {
                    $invoice = Invoice::query()->live()->where('service_order_id', $order->id)->sole();
                    $current = InvoiceRevision::query()->where('invoice_id', $invoice->id)->where('revision_no', $invoice->current_revision_no)->sole();
                    $serviceNet = (int) InvoiceLine::query()->where('invoice_revision_id', $current->id)->where('type', 'service')->sum('net_kobo');
                    $credit = (int) LedgerEntry::query()->current()->whereIn('invoice_line_id', InvoiceLine::query()->where('invoice_revision_id', $current->id)->select('id'))->sum('allocated_kobo');
                    $this->assertSame($serviceNet, $credit, "Credit on {$invoice->number} does not add up to the billed services.");
                    $this->assertSame(0, LedgerEntry::query()->current()->whereIn('invoice_revision_id', InvoiceRevision::query()->where('invoice_id', $invoice->id)->where('id', '!=', $current->id)->select('id'))->count());
                }
            }

            $this->assertSame(Payment::query()->count(), Receipt::query()->count(), 'Every payment has exactly one receipt.');
            $this->assertSame(PaymentReversal::query()->count(), PaymentReversal::query()->distinct()->count('payment_id'));
            $voided = Invoice::query()->where('status', 'voided')->pluck('id');
            $this->assertSame(0, LedgerEntry::query()->current()->whereIn('invoice_revision_id', InvoiceRevision::query()->whereIn('invoice_id', $voided)->select('id'))->count());
        });

        $this->assertGreaterThan(0, Invoice::query()->withoutGlobalScopes()->where('status', 'voided')->count(), 'The run covered voids.');
        $this->assertGreaterThan(0, InvoiceRevision::query()->withoutGlobalScopes()->where('revision_no', '>', 1)->count(), 'The run covered corrections.');
    }

    /**
     * Removes the cheapest billed item, refunding the difference if needed.
     */
    private function correct(User $owner, ServiceOrder $order, bool $withRefund): void
    {
        app(CurrentBusiness::class)->within($order->business_id, function () use ($owner, $order, $withRefund): void {
            $item = OrderItem::query()->where('service_order_id', $order->id)->whereIn('status', ['requested', 'approved'])->orderBy('unit_price_kobo')->first();
            $remaining = OrderItem::query()->where('service_order_id', $order->id)->whereIn('status', ['requested', 'approved'])->count();

            if ($item === null || $remaining < 2) {
                return;
            }

            $newTotal = (int) app(AmendInvoice::class)->preview($owner, $order, new AmendmentChangeSet('Preview', removeItemIds: [$item->id]))['proposed']['total_kobo'];
            $shortfall = app(Balances::class)->netPaid($order->id) - $newTotal;
            $refund = $withRefund && $shortfall > 0 ? new RefundIntent($shortfall, 'cash') : null;

            app(AmendInvoice::class)($owner, $order->refresh(), new AmendmentChangeSet('Not done', removeItemIds: [$item->id], refund: $refund), $newTotal);
        });
    }

    private function balanceOf(ServiceOrder $order): int
    {
        return app(CurrentBusiness::class)->within($order->business_id, fn () => app(Balances::class)->of($order->refresh())->balanceKobo());
    }

    /**
     * Runs an action that the rules may refuse; a refusal is a valid outcome.
     */
    private function attempt(callable $action): void
    {
        try {
            $action();
        } catch (DomainError) {
            // Refused by a rule, which is what the rules are for.
        }
    }

    /**
     * @return list<OrderItem>
     */
    private function items(ServiceOrder $order): array
    {
        return OrderItem::query()->withoutGlobalScopes()->where('service_order_id', $order->id)->orderBy('id')->get()->all();
    }
}
